<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$pageTitle = 'Pesan travel';
$activeMenu = 'layanan';

$ruteId = (int) ($_GET['rute'] ?? 0);
$q = $pdo->prepare('SELECT * FROM rute_travel WHERE id = ? AND is_aktif = 1');
$q->execute([$ruteId]);
$rute = $q->fetch();
if (!$rute) {
    http_response_code(404);
    exit('Rute travel tidak ditemukan.');
}

$q = $pdo->prepare('SELECT id, jam_berangkat FROM jadwal_travel WHERE rute_id = ? AND is_aktif = 1 ORDER BY jam_berangkat');
$q->execute([$ruteId]);
$jadwal = $q->fetchAll();

$q = $pdo->prepare('SELECT nama, telepon FROM users WHERE id = ?');
$q->execute([$_SESSION['user']['id']]);
$profil = $q->fetch() ?: ['nama' => '', 'telepon' => ''];

// Isi awal: dari draf (jika kembali dari ringkasan) atau dari profil
$d = $_SESSION['draft'] ?? [];
$pakaiDraf = ($d['jenis'] ?? '') === 'travel' && (int) ($d['rute_id'] ?? 0) === $ruteId;
$v = [
    'tanggal'  => $pakaiDraf ? $d['tgl_mulai'] : '',
    'jadwal_id' => $pakaiDraf ? (int) $d['jadwal_id'] : 0,
    'jumlah'   => $pakaiDraf ? (int) $d['jumlah_penumpang'] : 1,
    'nama'     => $pakaiDraf ? $d['nama_pemesan'] : $profil['nama'],
    'telepon'  => $pakaiDraf ? $d['telepon'] : $profil['telepon'],
    'catatan'  => $pakaiDraf ? (string) $d['catatan'] : '',
];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $v['tanggal']   = trim($_POST['tanggal'] ?? '');
    $v['jadwal_id'] = (int) ($_POST['jadwal_id'] ?? 0);
    $v['jumlah']    = (int) ($_POST['jumlah_penumpang'] ?? 0);
    $v['nama']      = trim($_POST['nama_pemesan'] ?? '');
    $v['telepon']   = trim($_POST['telepon'] ?? '');
    $v['catatan']   = trim($_POST['catatan'] ?? '');

    // Nama & telepon
    if ($v['nama'] === '' || mb_strlen($v['nama']) > 100) {
        $err['nama'] = 'Nama pemesan wajib diisi (maksimal 100 karakter).';
    }
    $telBersih = preg_replace('/[\s-]/', '', $v['telepon']);
    if (!preg_match('/^\+?[0-9]{8,15}$/', $telBersih)) {
        $err['telepon'] = 'Nomor telepon harus 8-15 digit angka.';
    }
    if (mb_strlen($v['catatan']) > 500) {
        $err['catatan'] = 'Catatan maksimal 500 karakter.';
    }

    // Tanggal
    $tgl = DateTime::createFromFormat('Y-m-d', $v['tanggal']);
    if (!$tgl || $tgl->format('Y-m-d') !== $v['tanggal']) {
        $err['tanggal'] = 'Tanggal wajib diisi dengan benar.';
    } elseif ($v['tanggal'] < date('Y-m-d')) {
        $err['tanggal'] = 'Tanggal tidak boleh sudah lewat.';
    }

    // Jadwal harus milik rute ini dan aktif
    $jamPilih = null;
    foreach ($jadwal as $j) {
        if ((int) $j['id'] === $v['jadwal_id']) {
            $jamPilih = $j['jam_berangkat'];
        }
    }
    if ($jamPilih === null) {
        $err['jadwal_id'] = 'Pilih jadwal keberangkatan.';
    } elseif (!isset($err['tanggal']) && strtotime($v['tanggal'] . ' ' . $jamPilih) <= time()) {
        $err['jadwal_id'] = 'Jam keberangkatan pada tanggal ini sudah lewat.';
    }

    // Penumpang
    if ($v['jumlah'] < 1) {
        $err['jumlah'] = 'Jumlah penumpang minimal 1.';
    } elseif (!isset($err['tanggal'], $err['jadwal_id'])) {
        if (!isset($err['tanggal']) && $jamPilih !== null) {
            $sisa = sisa_kursi($pdo, $v['jadwal_id'], $v['tanggal']);
            if ($v['jumlah'] > $sisa) {
                $err['jumlah'] = 'Sisa kursi pada jadwal ini: ' . max(0, $sisa) . '.';
            }
        }
    }

    if (!$err) {
        $_SESSION['draft'] = [
            'jenis'            => 'travel',
            'rute_id'          => $ruteId,
            'jadwal_id'        => $v['jadwal_id'],
            'tgl_mulai'        => $v['tanggal'],
            'tgl_selesai'      => $v['tanggal'],
            'jumlah_penumpang' => $v['jumlah'],
            'nama_pemesan'     => $v['nama'],
            'telepon'          => $telBersih,
            'catatan'          => $v['catatan'],
        ];
        redirect('/pelanggan/ringkasan.php');
    }
}

$inv = fn(string $f): string => isset($err[$f]) ? ' is-invalid' : '';
require __DIR__ . '/../includes/header.php';
?>

<div class="container">
  <div class="form-narrow">
    <nav class="small mb-3" aria-label="Navigasi halaman">
      <a href="<?= BASE_URL ?>/travel-detail.php?id=<?= (int) $ruteId ?>">&larr; Kembali ke detail rute</a>
    </nav>

    <h1 class="h3 mb-3">Pesan travel</h1>

    <?php if ($err): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert">
        Pemesanan belum dapat dikirim. Periksa kembali data yang wajib diisi.
      </div>
    <?php endif; ?>

    <?php if (empty($jadwal)): ?>
      <div class="card-neo">Rute ini belum memiliki jadwal aktif, sehingga belum dapat dipesan.</div>
    <?php else: ?>
    <form method="post" class="card-neo" novalidate
          data-tarif="<?= (int) $rute['tarif'] ?>" id="formTravel">
      <?= csrf_field() ?>

      <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
        <div>
          <div class="fw-bold"><?= e($rute['nama']) ?></div>
          <div class="small text-secondary"><?= e($rute['titik_berangkat']) ?> &rarr; <?= e($rute['tujuan']) ?></div>
        </div>
        <div class="text-end fw-bold angka"><?= rupiah($rute['tarif']) ?><div class="small fw-normal text-secondary">/orang</div></div>
      </div>

      <div class="mb-3">
        <label for="tanggal" class="form-label">Tanggal berangkat *</label>
        <input type="date" id="tanggal" name="tanggal" class="form-control<?= $inv('tanggal') ?>"
               min="<?= date('Y-m-d') ?>" value="<?= e($v['tanggal']) ?>" required>
        <?php if (isset($err['tanggal'])): ?><div class="invalid-feedback"><?= e($err['tanggal']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="jadwal_id" class="form-label">Jadwal *</label>
        <select id="jadwal_id" name="jadwal_id" class="form-select<?= $inv('jadwal_id') ?>" required>
          <option value="">Pilih jam keberangkatan</option>
          <?php foreach ($jadwal as $j): ?>
            <option value="<?= (int) $j['id'] ?>" <?= $v['jadwal_id'] === (int) $j['id'] ? 'selected' : '' ?>>
              <?= e(str_replace(':', '.', substr($j['jam_berangkat'], 0, 5))) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($err['jadwal_id'])): ?><div class="invalid-feedback"><?= e($err['jadwal_id']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="jumlah_penumpang" class="form-label">Jumlah penumpang *</label>
        <input type="number" id="jumlah_penumpang" name="jumlah_penumpang" class="form-control<?= $inv('jumlah') ?>"
               min="1" max="<?= (int) $rute['kapasitas'] ?>" value="<?= (int) $v['jumlah'] ?>" required>
        <?php if (isset($err['jumlah'])): ?><div class="invalid-feedback"><?= e($err['jumlah']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="nama_pemesan" class="form-label">Nama pemesan *</label>
        <input type="text" id="nama_pemesan" name="nama_pemesan" class="form-control<?= $inv('nama') ?>"
               maxlength="100" value="<?= e($v['nama']) ?>" required>
        <?php if (isset($err['nama'])): ?><div class="invalid-feedback"><?= e($err['nama']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="telepon" class="form-label">Nomor telepon *</label>
        <input type="tel" id="telepon" name="telepon" class="form-control<?= $inv('telepon') ?>"
               maxlength="20" value="<?= e($v['telepon']) ?>" required>
        <?php if (isset($err['telepon'])): ?><div class="invalid-feedback"><?= e($err['telepon']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="catatan" class="form-label">Catatan</label>
        <textarea id="catatan" name="catatan" rows="3" maxlength="500"
                  class="form-control<?= $inv('catatan') ?>"><?= e($v['catatan']) ?></textarea>
        <?php if (isset($err['catatan'])): ?><div class="invalid-feedback"><?= e($err['catatan']) ?></div><?php endif; ?>
      </div>

      <div class="d-flex justify-content-between align-items-center pt-3 border-top">
        <div>
          <div class="small text-secondary">Estimasi biaya</div>
          <div class="fw-bold fs-5 angka" id="estimasi"><?= rupiah($rute['tarif']) ?></div>
        </div>
        <button type="submit" class="btn btn-primary">Lanjutkan ke ringkasan</button>
      </div>
    </form>

    <script>
      (function () {
        var form = document.getElementById('formTravel');
        var jml = document.getElementById('jumlah_penumpang');
        var out = document.getElementById('estimasi');
        function hitung() {
          var n = Math.max(1, parseInt(jml.value, 10) || 1);
          out.textContent = 'Rp ' + (n * parseInt(form.dataset.tarif, 10)).toLocaleString('id-ID');
        }
        jml.addEventListener('input', hitung);
        hitung();
      })();
    </script>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>