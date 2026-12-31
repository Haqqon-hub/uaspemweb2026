<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$lama = null;
$jadwalAwal = [];
$totalPesanan = 0;

if ($id > 0) {
    $q = $pdo->prepare('SELECT * FROM rute_travel WHERE id = ?');
    $q->execute([$id]);
    $lama = $q->fetch();
    if (!$lama) {
        http_response_code(404);
        render_admin_header('Rute tidak ditemukan', 'layanan');
        echo '<div class="card-neo">Data rute travel tidak ditemukan. '
           . '<a href="' . BASE_URL . '/admin/layanan.php?tab=travel">Kembali ke Layanan &amp; Armada</a></div>';
        render_admin_footer();
        exit;
    }

    $qj = $pdo->prepare('SELECT jam_berangkat FROM jadwal_travel WHERE rute_id = ? AND is_aktif = 1 ORDER BY jam_berangkat');
    $qj->execute([$id]);
    foreach ($qj->fetchAll() as $row) {
        $jadwalAwal[] = substr($row['jam_berangkat'], 0, 5);
    }

    $cek = $pdo->prepare(
        'SELECT COUNT(*) FROM pemesanan p
           JOIN jadwal_travel j ON j.id = p.jadwal_id
          WHERE j.rute_id = ?'
    );
    $cek->execute([$id]);
    $totalPesanan = (int) $cek->fetchColumn();
}

$v = [
    'nama'            => $lama['nama'] ?? '',
    'titik_berangkat' => $lama['titik_berangkat'] ?? '',
    'tujuan'          => $lama['tujuan'] ?? '',
    'tarif'           => isset($lama['tarif']) ? (string) $lama['tarif'] : '',
    'kapasitas'       => isset($lama['kapasitas']) ? (string) $lama['kapasitas'] : '',
    'keterangan'      => $lama['keterangan'] ?? '',
    'is_aktif'        => isset($lama['is_aktif']) ? (int) $lama['is_aktif'] : 1,
    'jam'             => !empty($jadwalAwal) ? $jadwalAwal : ['', '', ''],
];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'simpan';

    if ($aksi === 'hapus' && $lama) {
        if ($totalPesanan > 0) {
            $u = $pdo->prepare('UPDATE rute_travel SET is_aktif = 0 WHERE id = ?');
            $u->execute([$id]);
            flash_set('sukses', 'Rute sudah memiliki riwayat pemesanan, sehingga dinonaktifkan agar histori tetap terjaga.');
        } else {
            $d = $pdo->prepare('DELETE FROM rute_travel WHERE id = ?');
            $d->execute([$id]);
            flash_set('sukses', 'Rute travel beserta jadwalnya berhasil dihapus.');
        }
        redirect('/admin/layanan.php?tab=travel');
    }

    $v['nama']            = trim($_POST['nama'] ?? '');
    $v['titik_berangkat'] = trim($_POST['titik_berangkat'] ?? '');
    $v['tujuan']          = trim($_POST['tujuan'] ?? '');
    $v['tarif']           = trim($_POST['tarif'] ?? '');
    $v['kapasitas']       = trim($_POST['kapasitas'] ?? '');
    $v['keterangan']      = trim($_POST['keterangan'] ?? '');
    $v['is_aktif']        = (int) (($_POST['is_aktif'] ?? '1') === '1');

    $jamInput = isset($_POST['jam']) && is_array($_POST['jam']) ? $_POST['jam'] : [];
    $jamBersih = [];
    $formatJamSalah = false;

    foreach ($jamInput as $mentah) {
        $j = str_replace('.', ':', trim((string) $mentah));
        if ($j === '') {
            continue;
        }
        if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(:[0-5][0-9])?$/', $j, $m)) {
            $jamBersih[] = $m[1] . ':' . $m[2];
        } else {
            $formatJamSalah = true;
            $jamBersih[] = $j;
        }
    }

    $jamUnik = array_values(array_unique($jamBersih));
    if (!$formatJamSalah) {
        sort($jamUnik);
    }
    $v['jam'] = !empty($jamUnik) ? $jamUnik : [''];

    if ($v['nama'] === '') {
        $err['nama'] = 'Nama rute wajib diisi.';
    } elseif (mb_strlen($v['nama']) > 100) {
        $err['nama'] = 'Nama rute maksimal 100 karakter.';
    }

    if ($v['titik_berangkat'] === '') {
        $err['titik_berangkat'] = 'Titik berangkat wajib diisi.';
    } elseif (mb_strlen($v['titik_berangkat']) > 150) {
        $err['titik_berangkat'] = 'Titik berangkat maksimal 150 karakter.';
    }

    if ($v['tujuan'] === '') {
        $err['tujuan'] = 'Tujuan wajib diisi.';
    } elseif (mb_strlen($v['tujuan']) > 150) {
        $err['tujuan'] = 'Tujuan maksimal 150 karakter.';
    }

    if ($v['tarif'] === '' || !ctype_digit($v['tarif']) || (int) $v['tarif'] < 1) {
        $err['tarif'] = 'Tarif per orang harus lebih dari Rp 0.';
    }

    if ($v['kapasitas'] === '' || !ctype_digit($v['kapasitas']) || (int) $v['kapasitas'] < 1 || (int) $v['kapasitas'] > 255) {
        $err['kapasitas'] = 'Kapasitas kursi harus berupa angka 1-255.';
    }

    if (mb_strlen($v['keterangan']) > 1000) {
        $err['keterangan'] = 'Keterangan maksimal 1000 karakter.';
    }

    if ($formatJamSalah) {
        $err['jam'] = 'Format jam keberangkatan harus HH:MM (contoh 07:30).';
    } elseif (empty($jamUnik)) {
        $err['jam'] = 'Tambahkan minimal satu jam keberangkatan.';
    }

    if (!$err) {
        $keteranganDb = $v['keterangan'] !== '' ? $v['keterangan'] : null;

        $pdo->beginTransaction();
        try {
            if ($lama) {
                $stmt = $pdo->prepare(
                    'UPDATE rute_travel
                        SET nama = ?, titik_berangkat = ?, tujuan = ?, tarif = ?,
                            kapasitas = ?, keterangan = ?, is_aktif = ?
                      WHERE id = ?'
                );
                $stmt->execute([
                    $v['nama'],
                    $v['titik_berangkat'],
                    $v['tujuan'],
                    (int) $v['tarif'],
                    (int) $v['kapasitas'],
                    $keteranganDb,
                    $v['is_aktif'],
                    $id,
                ]);
                $ruteId = $id;
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO rute_travel (nama, titik_berangkat, tujuan, tarif, kapasitas, keterangan, is_aktif)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $v['nama'],
                    $v['titik_berangkat'],
                    $v['tujuan'],
                    (int) $v['tarif'],
                    (int) $v['kapasitas'],
                    $keteranganDb,
                    $v['is_aktif'],
                ]);
                $ruteId = (int) $pdo->lastInsertId();
            }

            // Sinkronisasi jadwal tanpa merusak foreign key pemesanan yang sudah ada
            $qAda = $pdo->prepare('SELECT id, jam_berangkat, is_aktif FROM jadwal_travel WHERE rute_id = ?');
            $qAda->execute([$ruteId]);
            $mapAda = [];
            foreach ($qAda->fetchAll() as $row) {
                $mapAda[substr($row['jam_berangkat'], 0, 5)] = $row;
            }

            $insJadwal = $pdo->prepare('INSERT INTO jadwal_travel (rute_id, jam_berangkat, is_aktif) VALUES (?, ?, 1)');
            $aktJadwal = $pdo->prepare('UPDATE jadwal_travel SET is_aktif = 1 WHERE id = ?');

            foreach ($jamUnik as $jam) {
                if (isset($mapAda[$jam])) {
                    if ((int) $mapAda[$jam]['is_aktif'] === 0) {
                        $aktJadwal->execute([$mapAda[$jam]['id']]);
                    }
                } else {
                    $insJadwal->execute([$ruteId, $jam . ':00']);
                }
            }

            $cekPakai  = $pdo->prepare('SELECT COUNT(*) FROM pemesanan WHERE jadwal_id = ?');
            $nonJadwal = $pdo->prepare('UPDATE jadwal_travel SET is_aktif = 0 WHERE id = ?');
            $delJadwal = $pdo->prepare('DELETE FROM jadwal_travel WHERE id = ?');

            foreach ($mapAda as $jamLama => $row) {
                if (!in_array($jamLama, $jamUnik, true)) {
                    $cekPakai->execute([$row['id']]);
                    if ((int) $cekPakai->fetchColumn() > 0) {
                        $nonJadwal->execute([$row['id']]);
                    } else {
                        $delJadwal->execute([$row['id']]);
                    }
                }
            }

            $pdo->commit();
            flash_set('sukses', $lama ? 'Perubahan rute dan jadwal berhasil disimpan.' : 'Rute travel baru berhasil ditambahkan.');
            redirect('/admin/layanan.php?tab=travel');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $ex;
        }
    }
}

$inv = fn(string $f): string => isset($err[$f]) ? ' is-invalid' : '';
$pageTitle = $lama ? 'Edit rute travel' : 'Tambah rute travel';

render_admin_header($pageTitle, 'layanan');
?>

<div class="form-narrow">
  <nav class="small mb-3" aria-label="Navigasi halaman">
    <a href="<?= BASE_URL ?>/admin/layanan.php?tab=travel">&larr; Kembali ke Layanan &amp; Armada</a>
  </nav>

  <h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>

  <?php if ($err): ?>
    <div class="alert alert-danger border-2 border-dark" role="alert">
      Data rute belum dapat disimpan. Periksa kembali kolom yang ditandai.
    </div>
  <?php endif; ?>

  <form method="post" class="card-neo" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="simpan">
    <?php if ($lama): ?>
      <input type="hidden" name="id" value="<?= (int) $id ?>">
    <?php endif; ?>

    <div class="mb-3">
      <label for="nama" class="form-label">Nama rute *</label>
      <input type="text" id="nama" name="nama" class="form-control<?= $inv('nama') ?>"
             maxlength="100" value="<?= e($v['nama']) ?>" placeholder="Contoh: Siman - Bandara Solo" required>
      <?php if (isset($err['nama'])): ?><div class="invalid-feedback"><?= e($err['nama']) ?></div><?php endif; ?>
    </div>

    <div class="row mb-3">
      <div class="col-md-6 mb-3 mb-md-0">
        <label for="titik_berangkat" class="form-label">Titik berangkat *</label>
        <input type="text" id="titik_berangkat" name="titik_berangkat"
               class="form-control<?= $inv('titik_berangkat') ?>"
               maxlength="150" value="<?= e($v['titik_berangkat']) ?>" placeholder="Contoh: Kampus Siman" required>
        <?php if (isset($err['titik_berangkat'])): ?><div class="invalid-feedback"><?= e($err['titik_berangkat']) ?></div><?php endif; ?>
      </div>

      <div class="col-md-6">
        <label for="tujuan" class="form-label">Tujuan *</label>
        <input type="text" id="tujuan" name="tujuan" class="form-control<?= $inv('tujuan') ?>"
               maxlength="150" value="<?= e($v['tujuan']) ?>" placeholder="Contoh: Bandara Adi Soemarmo" required>
        <?php if (isset($err['tujuan'])): ?><div class="invalid-feedback"><?= e($err['tujuan']) ?></div><?php endif; ?>
      </div>
    </div>

    <div class="row mb-3">
      <div class="col-md-6 mb-3 mb-md-0">
        <label for="tarif" class="form-label">Tarif per orang (Rp) *</label>
        <input type="number" id="tarif" name="tarif" class="form-control angka<?= $inv('tarif') ?>"
               min="1" step="1000" value="<?= e($v['tarif']) ?>" placeholder="Contoh: 45000" required>
        <?php if (isset($err['tarif'])): ?><div class="invalid-feedback"><?= e($err['tarif']) ?></div><?php endif; ?>
      </div>

      <div class="col-md-6">
        <label for="kapasitas" class="form-label">Kapasitas kursi per jadwal *</label>
        <input type="number" id="kapasitas" name="kapasitas" class="form-control angka<?= $inv('kapasitas') ?>"
               min="1" max="255" value="<?= e($v['kapasitas']) ?>" placeholder="Contoh: 14" required>
        <?php if (isset($err['kapasitas'])): ?><div class="invalid-feedback"><?= e($err['kapasitas']) ?></div><?php endif; ?>
      </div>
    </div>

    <div class="mb-3">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <label class="form-label mb-0">Jadwal keberangkatan *</label>
        <button type="button" id="btnTambahJam" class="btn btn-secondary btn-sm">+ Tambah jam</button>
      </div>

      <div id="daftarJam" class="d-flex flex-column gap-2">
        <?php foreach ($v['jam'] as $idx => $nilaiJam): ?>
          <div class="d-flex align-items-center gap-2 baris-jam">
            <input type="time" name="jam[]" value="<?= e($nilaiJam) ?>"
                   aria-label="Jam keberangkatan <?= (int) ($idx + 1) ?>"
                   class="form-control angka<?= $inv('jam') ?>">
            <button type="button" class="btn btn-secondary btn-sm btn-hapus-jam" title="Hapus baris jam">Hapus</button>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="form-text">Isi minimal satu jam keberangkatan. Baris kosong akan diabaikan otomatis.</div>
      <?php if (isset($err['jam'])): ?><div class="invalid-feedback"><?= e($err['jam']) ?></div><?php endif; ?>
    </div>

    <div class="mb-3">
      <label for="keterangan" class="form-label">Keterangan</label>
      <textarea id="keterangan" name="keterangan" rows="3" maxlength="1000"
                class="form-control<?= $inv('keterangan') ?>"
                placeholder="Informasi titik kumpul atau catatan perjalanan (opsional)"><?= e($v['keterangan']) ?></textarea>
      <?php if (isset($err['keterangan'])): ?><div class="invalid-feedback"><?= e($err['keterangan']) ?></div><?php endif; ?>
    </div>

    <div class="mb-4">
      <label for="is_aktif" class="form-label">Status rute</label>
      <select id="is_aktif" name="is_aktif" class="form-select">
        <option value="1" <?= (int) $v['is_aktif'] === 1 ? 'selected' : '' ?>>Aktif (tampil di halaman publik)</option>
        <option value="0" <?= (int) $v['is_aktif'] === 0 ? 'selected' : '' ?>>Nonaktif (disembunyikan)</option>
      </select>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
      <a href="<?= BASE_URL ?>/admin/layanan.php?tab=travel" class="btn btn-secondary">Batal</a>
      <button type="submit" class="btn btn-primary">Simpan rute</button>
    </div>
  </form>

  <?php if ($lama): ?>
    <div class="card-neo mt-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <div class="fw-bold"><?= $totalPesanan > 0 ? 'Nonaktifkan rute' : 'Hapus rute' ?></div>
          <div class="small text-secondary">
            <?= $totalPesanan > 0
                ? 'Rute ini sudah pernah dipesan (' . $totalPesanan . ' pesanan), sehingga hanya akan dinonaktifkan.'
                : 'Rute belum pernah dipesan dan dapat dihapus permanen beserta jadwalnya.' ?>
          </div>
        </div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $id ?>">
          <input type="hidden" name="aksi" value="hapus">
          <button type="submit" class="btn btn-danger btn-sm"
                  data-confirm="<?= $totalPesanan > 0
                      ? 'Nonaktifkan rute travel ini?'
                      : 'Hapus rute travel beserta jadwalnya secara permanen?' ?>">
            <?= $totalPesanan > 0 ? 'Nonaktifkan' : 'Hapus rute' ?>
          </button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var wadah = document.getElementById('daftarJam');
  var btnTambah = document.getElementById('btnTambahJam');
  if (!wadah || !btnTambah) return;

  btnTambah.addEventListener('click', function () {
    var baris = document.createElement('div');
    baris.className = 'd-flex align-items-center gap-2 baris-jam';
    baris.innerHTML = '<input type="time" name="jam[]" class="form-control angka" aria-label="Jam keberangkatan">'
                    + '<button type="button" class="btn btn-secondary btn-sm btn-hapus-jam">Hapus</button>';
    wadah.appendChild(baris);
    var inp = baris.querySelector('input');
    if (inp) inp.focus();
  });

  wadah.addEventListener('click', function (ev) {
    if (!ev.target.classList.contains('btn-hapus-jam')) return;
    var semua = wadah.querySelectorAll('.baris-jam');
    var baris = ev.target.closest('.baris-jam');
    if (!baris) return;
    if (semua.length <= 1) {
      var inp = baris.querySelector('input');
      if (inp) inp.value = '';
    } else {
      baris.remove();
    }
  });
});
</script>

<?php render_admin_footer(); ?>
