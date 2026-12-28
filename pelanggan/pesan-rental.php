<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$pageTitle = 'Sewa kendaraan';
$activeMenu = 'layanan';

$kId = (int) ($_GET['kendaraan'] ?? 0);
$q = $pdo->prepare('SELECT * FROM kendaraan WHERE id = ? AND is_aktif = 1');
$q->execute([$kId]);
$k = $q->fetch();
if (!$k) {
    http_response_code(404);
    exit('Kendaraan tidak ditemukan.');
}
$tersedia = $k['status'] === 'tersedia';

$q = $pdo->prepare('SELECT nama, telepon FROM users WHERE id = ?');
$q->execute([$_SESSION['user']['id']]);
$profil = $q->fetch() ?: ['nama' => '', 'telepon' => ''];

$d = $_SESSION['draft'] ?? [];
$pakaiDraf = ($d['jenis'] ?? '') === 'rental' && (int) ($d['kendaraan_id'] ?? 0) === $kId;
$v = [
    'mulai'     => $pakaiDraf ? $d['tgl_mulai'] : '',
    'selesai'   => $pakaiDraf ? $d['tgl_selesai'] : '',
    'keperluan' => $pakaiDraf ? (string) $d['keperluan'] : '',
    'nama'      => $pakaiDraf ? $d['nama_pemesan'] : $profil['nama'],
    'telepon'   => $pakaiDraf ? $d['telepon'] : $profil['telepon'],
    'catatan'   => $pakaiDraf ? (string) $d['catatan'] : '',
];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $v['mulai']     = trim($_POST['tgl_mulai'] ?? '');
    $v['selesai']   = trim($_POST['tgl_selesai'] ?? '');
    $v['keperluan'] = trim($_POST['keperluan'] ?? '');
    $v['nama']      = trim($_POST['nama_pemesan'] ?? '');
    $v['telepon']   = trim($_POST['telepon'] ?? '');
    $v['catatan']   = trim($_POST['catatan'] ?? '');

    if (!$tersedia) {
        $err['umum'] = 'Kendaraan ini sedang tidak tersedia.';
    }
    if ($v['nama'] === '' || mb_strlen($v['nama']) > 100) {
        $err['nama'] = 'Nama pemesan wajib diisi (maksimal 100 karakter).';
    }
    $telBersih = preg_replace('/[\s-]/', '', $v['telepon']);
    if (!preg_match('/^\+?[0-9]{8,15}$/', $telBersih)) {
        $err['telepon'] = 'Nomor telepon harus 8-15 digit angka.';
    }
    if ($v['keperluan'] === '' || mb_strlen($v['keperluan']) > 255) {
        $err['keperluan'] = 'Keperluan wajib diisi (maksimal 255 karakter).';
    }
    if (mb_strlen($v['catatan']) > 500) {
        $err['catatan'] = 'Catatan maksimal 500 karakter.';
    }

    // Tanggal
    $dm = DateTime::createFromFormat('Y-m-d', $v['mulai']);
    $ds = DateTime::createFromFormat('Y-m-d', $v['selesai']);
    $mulaiOk = $dm && $dm->format('Y-m-d') === $v['mulai'];
    $selesaiOk = $ds && $ds->format('Y-m-d') === $v['selesai'];

    if (!$mulaiOk) {
        $err['mulai'] = 'Tanggal mulai wajib diisi dengan benar.';
    } elseif ($v['mulai'] < date('Y-m-d')) {
        $err['mulai'] = 'Tanggal mulai tidak boleh sudah lewat.';
    }
    if (!$selesaiOk) {
        $err['selesai'] = 'Tanggal kembali wajib diisi dengan benar.';
    } elseif ($mulaiOk && $v['selesai'] < $v['mulai']) {
        $err['selesai'] = 'Tanggal kembali tidak boleh sebelum tanggal mulai.';
    }

    // Bentrok dengan pesanan yang sudah dikonfirmasi
    if (!isset($err['mulai']) && !isset($err['selesai']) && !isset($err['umum'])
        && rental_bentrok($pdo, $kId, $v['mulai'], $v['selesai'])) {
        $err['umum'] = 'Kendaraan sudah dipesan pada tanggal tersebut. Pilih tanggal lain.';
    }

    if (!$err) {
        $_SESSION['draft'] = [
            'jenis'        => 'rental',
            'kendaraan_id' => $kId,
            'tgl_mulai'    => $v['mulai'],
            'tgl_selesai'  => $v['selesai'],
            'keperluan'    => $v['keperluan'],
            'nama_pemesan' => $v['nama'],
            'telepon'      => $telBersih,
            'catatan'      => $v['catatan'],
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
      <a href="<?= BASE_URL ?>/rental-detail.php?id=<?= (int) $kId ?>">&larr; Kembali ke detail kendaraan</a>
    </nav>

    <h1 class="h3 mb-3">Sewa kendaraan</h1>

    <?php if ($err): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert">
        <?= isset($err['umum']) ? e($err['umum']) : 'Pemesanan belum dapat dikirim. Periksa kembali data yang wajib diisi.' ?>
      </div>
    <?php endif; ?>

    <form method="post" class="card-neo" novalidate id="formRental"
          data-tarif="<?= (int) $k['tarif_per_hari'] ?>">
      <?= csrf_field() ?>

      <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
        <div>
          <div class="fw-bold"><?= e($k['nama']) ?></div>
          <div class="small text-secondary"><?= e($k['jenis']) ?> &middot; <?= (int) $k['kapasitas'] ?> penumpang</div>
        </div>
        <div class="text-end fw-bold angka"><?= rupiah($k['tarif_per_hari']) ?><div class="small fw-normal text-secondary">/hari</div></div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-sm-6">
          <label for="tgl_mulai" class="form-label">Tanggal mulai *</label>
          <input type="date" id="tgl_mulai" name="tgl_mulai" class="form-control<?= $inv('mulai') ?>"
                 min="<?= date('Y-m-d') ?>" value="<?= e($v['mulai']) ?>" required>
          <?php if (isset($err['mulai'])): ?><div class="invalid-feedback"><?= e($err['mulai']) ?></div><?php endif; ?>
        </div>
        <div class="col-sm-6">
          <label for="tgl_selesai" class="form-label">Tanggal kembali *</label>
          <input type="date" id="tgl_selesai" name="tgl_selesai" class="form-control<?= $inv('selesai') ?>"
                 min="<?= date('Y-m-d') ?>" value="<?= e($v['selesai']) ?>" required>
          <?php if (isset($err['selesai'])): ?><div class="invalid-feedback"><?= e($err['selesai']) ?></div><?php endif; ?>
        </div>
      </div>

      <div class="mb-3">
        <label for="keperluan" class="form-label">Keperluan *</label>
        <input type="text" id="keperluan" name="keperluan" class="form-control<?= $inv('keperluan') ?>"
               maxlength="255" value="<?= e($v['keperluan']) ?>" required>
        <?php if (isset($err['keperluan'])): ?><div class="invalid-feedback"><?= e($err['keperluan']) ?></div><?php endif; ?>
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

      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pt-3 border-top">
        <div>
          <div class="small text-secondary">Estimasi biaya (<span id="durasi">1</span> hari)</div>
          <div class="fw-bold fs-5 angka" id="estimasi"><?= rupiah($k['tarif_per_hari']) ?></div>
        </div>
        <button type="submit" class="btn btn-primary" <?= $tersedia ? '' : 'disabled' ?>>Lanjutkan ke ringkasan</button>
      </div>
    </form>

    <script>
      (function () {
        var form = document.getElementById('formRental');
        var a = document.getElementById('tgl_mulai');
        var b = document.getElementById('tgl_selesai');
        var out = document.getElementById('estimasi');
        var dur = document.getElementById('durasi');
        function hitung() {
          var hari = 1;
          if (a.value && b.value) {
            var selisih = (Date.parse(b.value) - Date.parse(a.value)) / 86400000;
            if (selisih >= 0) { hari = selisih + 1; }
          }
          dur.textContent = hari;
          out.textContent = 'Rp ' + (hari * parseInt(form.dataset.tarif, 10)).toLocaleString('id-ID');
        }
        a.addEventListener('change', function () { b.min = a.value || b.min; hitung(); });
        b.addEventListener('change', hitung);
        hitung();
      })();
    </script>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>