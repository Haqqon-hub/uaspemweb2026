<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$lama = null;
$totalPesanan = 0;

if ($id > 0) {
    $q = $pdo->prepare('SELECT * FROM kendaraan WHERE id = ?');
    $q->execute([$id]);
    $lama = $q->fetch();
    if (!$lama) {
        http_response_code(404);
        render_admin_header('Kendaraan tidak ditemukan', 'layanan');
        echo '<div class="card-neo">Data kendaraan tidak ditemukan. '
           . '<a href="' . BASE_URL . '/admin/layanan.php?tab=rental">Kembali ke Layanan &amp; Armada</a></div>';
        render_admin_footer();
        exit;
    }
    $cek = $pdo->prepare('SELECT COUNT(*) FROM pemesanan WHERE kendaraan_id = ?');
    $cek->execute([$id]);
    $totalPesanan = (int) $cek->fetchColumn();
}

$v = [
    'nama'           => $lama['nama'] ?? '',
    'jenis'          => $lama['jenis'] ?? '',
    'kapasitas'      => isset($lama['kapasitas']) ? (string) $lama['kapasitas'] : '',
    'tarif_per_hari' => isset($lama['tarif_per_hari']) ? (string) $lama['tarif_per_hari'] : '',
    'status'         => $lama['status'] ?? 'tersedia',
    'is_aktif'       => isset($lama['is_aktif']) ? (int) $lama['is_aktif'] : 1,
    'info_durasi'    => $lama['info_durasi'] ?? '',
    'fasilitas'      => $lama['fasilitas'] ?? '',
];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? 'simpan';

    if ($aksi === 'hapus' && $lama) {
        if ($totalPesanan > 0) {
            $u = $pdo->prepare("UPDATE kendaraan SET is_aktif = 0, status = 'tidak_tersedia' WHERE id = ?");
            $u->execute([$id]);
            flash_set('sukses', 'Kendaraan sudah memiliki riwayat pemesanan, sehingga dinonaktifkan agar histori tetap terjaga.');
        } else {
            $d = $pdo->prepare('DELETE FROM kendaraan WHERE id = ?');
            $d->execute([$id]);
            if (!empty($lama['foto'])) {
                $fileFoto = __DIR__ . '/../uploads/kendaraan/' . basename($lama['foto']);
                if (is_file($fileFoto)) {
                    @unlink($fileFoto);
                }
            }
            flash_set('sukses', 'Data kendaraan berhasil dihapus.');
        }
        redirect('/admin/layanan.php?tab=rental');
    }

    $v['nama']           = trim($_POST['nama'] ?? '');
    $v['jenis']          = trim($_POST['jenis'] ?? '');
    $v['kapasitas']      = trim($_POST['kapasitas'] ?? '');
    $v['tarif_per_hari'] = trim($_POST['tarif_per_hari'] ?? '');
    $v['status']         = ($_POST['status'] ?? 'tersedia') === 'tidak_tersedia' ? 'tidak_tersedia' : 'tersedia';
    $v['is_aktif']       = (int) (($_POST['is_aktif'] ?? '1') === '1');
    $v['info_durasi']    = trim($_POST['info_durasi'] ?? '');
    $v['fasilitas']      = trim($_POST['fasilitas'] ?? '');
    $hapusFoto           = !empty($_POST['hapus_foto']);

    if ($v['nama'] === '') {
        $err['nama'] = 'Nama kendaraan wajib diisi.';
    } elseif (mb_strlen($v['nama']) > 100) {
        $err['nama'] = 'Nama kendaraan maksimal 100 karakter.';
    }

    if ($v['jenis'] === '') {
        $err['jenis'] = 'Jenis kendaraan wajib diisi (misalnya MPV, Minibus, Microbus).';
    } elseif (mb_strlen($v['jenis']) > 50) {
        $err['jenis'] = 'Jenis kendaraan maksimal 50 karakter.';
    }

    if ($v['kapasitas'] === '' || !ctype_digit($v['kapasitas']) || (int) $v['kapasitas'] < 1 || (int) $v['kapasitas'] > 255) {
        $err['kapasitas'] = 'Kapasitas penumpang harus berupa angka 1-255.';
    }

    if ($v['tarif_per_hari'] === '' || !ctype_digit($v['tarif_per_hari']) || (int) $v['tarif_per_hari'] < 1) {
        $err['tarif_per_hari'] = 'Tarif sewa per hari harus lebih dari Rp 0.';
    }

    if (mb_strlen($v['info_durasi']) > 150) {
        $err['info_durasi'] = 'Informasi durasi maksimal 150 karakter.';
    }

    if (mb_strlen($v['fasilitas']) > 1000) {
        $err['fasilitas'] = 'Deskripsi fasilitas maksimal 1000 karakter.';
    }

    $adaUnggahan = isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($adaUnggahan) {
        $f = $_FILES['foto'];
        $errCode = $f['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE || ($f['size'] ?? 0) > 2 * 1024 * 1024) {
            $err['foto'] = 'Ukuran foto maksimal 2 MB.';
        } elseif ($errCode !== UPLOAD_ERR_OK) {
            $err['foto'] = 'Unggah foto gagal.';
        } else {
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $err['foto'] = 'Foto harus berformat JPG, PNG, atau WEBP.';
            }
        }
    }

    if (!$err) {
        $fotoBaru = $lama['foto'] ?? null;
        $fotoLamaDihapus = false;

        if ($adaUnggahan) {
            try {
                $fotoBaru = simpan_foto($_FILES['foto']);
                $fotoLamaDihapus = !empty($lama['foto']);
            } catch (RuntimeException $ex) {
                $err['foto'] = $ex->getMessage();
            }
        } elseif ($hapusFoto && !empty($lama['foto'])) {
            $fotoBaru = null;
            $fotoLamaDihapus = true;
        }

        if (!$err) {
            $infoDurasiDb = $v['info_durasi'] !== '' ? $v['info_durasi'] : null;
            $fasilitasDb  = $v['fasilitas'] !== '' ? $v['fasilitas'] : null;

            if ($lama) {
                $stmt = $pdo->prepare(
                    'UPDATE kendaraan
                        SET nama = ?, jenis = ?, kapasitas = ?, fasilitas = ?,
                            tarif_per_hari = ?, info_durasi = ?, foto = ?, status = ?, is_aktif = ?
                      WHERE id = ?'
                );
                $stmt->execute([
                    $v['nama'],
                    $v['jenis'],
                    (int) $v['kapasitas'],
                    $fasilitasDb,
                    (int) $v['tarif_per_hari'],
                    $infoDurasiDb,
                    $fotoBaru,
                    $v['status'],
                    $v['is_aktif'],
                    $id,
                ]);
                flash_set('sukses', 'Perubahan data kendaraan berhasil disimpan.');
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO kendaraan
                       (nama, jenis, kapasitas, fasilitas, tarif_per_hari, info_durasi, foto, status, is_aktif)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $v['nama'],
                    $v['jenis'],
                    (int) $v['kapasitas'],
                    $fasilitasDb,
                    (int) $v['tarif_per_hari'],
                    $infoDurasiDb,
                    $fotoBaru,
                    $v['status'],
                    $v['is_aktif'],
                ]);
                flash_set('sukses', 'Kendaraan baru berhasil ditambahkan.');
            }

            if ($fotoLamaDihapus && !empty($lama['foto'])) {
                $fileLama = __DIR__ . '/../uploads/kendaraan/' . basename($lama['foto']);
                if (is_file($fileLama)) {
                    @unlink($fileLama);
                }
            }

            redirect('/admin/layanan.php?tab=rental');
        }
    }
}

$inv = fn(string $f): string => isset($err[$f]) ? ' is-invalid' : '';
$pageTitle = $lama ? 'Edit kendaraan' : 'Tambah kendaraan';
$adaFotoLama = $lama && !empty($lama['foto']) && is_file(__DIR__ . '/../uploads/kendaraan/' . basename($lama['foto']));

render_admin_header($pageTitle, 'layanan');
?>

<div class="form-narrow">
  <nav class="small mb-3" aria-label="Navigasi halaman">
    <a href="<?= BASE_URL ?>/admin/layanan.php?tab=rental">&larr; Kembali ke Layanan &amp; Armada</a>
  </nav>

  <h1 class="h3 mb-3"><?= e($pageTitle) ?></h1>

  <?php if ($err): ?>
    <div class="alert alert-danger border-2 border-dark" role="alert">
      Data kendaraan belum dapat disimpan. Periksa kembali kolom yang ditandai.
    </div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="card-neo" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="aksi" value="simpan">
    <?php if ($lama): ?>
      <input type="hidden" name="id" value="<?= (int) $id ?>">
    <?php endif; ?>

    <div class="mb-3">
      <label for="nama" class="form-label">Nama kendaraan *</label>
      <input type="text" id="nama" name="nama" class="form-control<?= $inv('nama') ?>"
             maxlength="100" value="<?= e($v['nama']) ?>" placeholder="Contoh: Toyota HiAce Commuter" required>
      <?php if (isset($err['nama'])): ?><div class="invalid-feedback"><?= e($err['nama']) ?></div><?php endif; ?>
    </div>

    <div class="row mb-3">
      <div class="col-md-6 mb-3 mb-md-0">
        <label for="jenis" class="form-label">Jenis kendaraan *</label>
        <input type="text" id="jenis" name="jenis" class="form-control<?= $inv('jenis') ?>"
               maxlength="50" value="<?= e($v['jenis']) ?>" placeholder="Contoh: MPV, Minibus, Microbus" required>
        <?php if (isset($err['jenis'])): ?><div class="invalid-feedback"><?= e($err['jenis']) ?></div><?php endif; ?>
      </div>

      <div class="col-md-6">
        <label for="kapasitas" class="form-label">Kapasitas penumpang *</label>
        <input type="number" id="kapasitas" name="kapasitas" class="form-control angka<?= $inv('kapasitas') ?>"
               min="1" max="255" value="<?= e($v['kapasitas']) ?>" required>
        <?php if (isset($err['kapasitas'])): ?><div class="invalid-feedback"><?= e($err['kapasitas']) ?></div><?php endif; ?>
      </div>
    </div>

    <div class="row mb-3">
      <div class="col-md-6 mb-3 mb-md-0">
        <label for="tarif_per_hari" class="form-label">Tarif sewa per hari (Rp) *</label>
        <input type="number" id="tarif_per_hari" name="tarif_per_hari" class="form-control angka<?= $inv('tarif_per_hari') ?>"
               min="1" step="1000" value="<?= e($v['tarif_per_hari']) ?>" placeholder="Contoh: 600000" required>
        <?php if (isset($err['tarif_per_hari'])): ?><div class="invalid-feedback"><?= e($err['tarif_per_hari']) ?></div><?php endif; ?>
      </div>

      <div class="col-md-6">
        <label for="status" class="form-label">Status ketersediaan *</label>
        <select id="status" name="status" class="form-select">
          <option value="tersedia" <?= $v['status'] === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
          <option value="tidak_tersedia" <?= $v['status'] === 'tidak_tersedia' ? 'selected' : '' ?>>Tidak tersedia</option>
        </select>
      </div>
    </div>

    <div class="mb-3">
      <label for="info_durasi" class="form-label">Info durasi / ketentuan sewa</label>
      <input type="text" id="info_durasi" name="info_durasi" class="form-control<?= $inv('info_durasi') ?>"
             maxlength="150" value="<?= e($v['info_durasi']) ?>"
             placeholder="Contoh: Hitungan per hari kalender (inklusif)">
      <?php if (isset($err['info_durasi'])): ?><div class="invalid-feedback"><?= e($err['info_durasi']) ?></div><?php endif; ?>
    </div>

    <div class="mb-3">
      <label for="fasilitas" class="form-label">Fasilitas</label>
      <textarea id="fasilitas" name="fasilitas" rows="3" maxlength="1000"
                class="form-control<?= $inv('fasilitas') ?>"
                placeholder="Contoh: AC double blower, audio, kotak P3K"><?= e($v['fasilitas']) ?></textarea>
      <?php if (isset($err['fasilitas'])): ?><div class="invalid-feedback"><?= e($err['fasilitas']) ?></div><?php endif; ?>
    </div>

    <div class="mb-3">
      <label for="foto" class="form-label">Foto kendaraan</label>
      <?php if ($adaFotoLama): ?>
        <div class="mb-2 p-2 border border-2 border-dark rounded-1 bg-light d-flex align-items-center gap-3 flex-wrap">
          <img src="<?= BASE_URL ?>/uploads/kendaraan/<?= e($lama['foto']) ?>"
               alt="<?= e($lama['nama']) ?>"
               style="width:120px;height:80px;object-fit:cover;border:1.5px solid #171717;border-radius:4px;">
          <label class="small mb-0">
            <input type="checkbox" name="hapus_foto" value="1">
            Hapus foto saat ini (jika tidak mengunggah foto pengganti)
          </label>
        </div>
      <?php endif; ?>
      <input type="file" id="foto" name="foto" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
             class="form-control<?= $inv('foto') ?>">
      <div class="form-text">Format JPG, PNG, atau WEBP, ukuran maksimal 2 MB.</div>
      <?php if (isset($err['foto'])): ?><div class="invalid-feedback"><?= e($err['foto']) ?></div><?php endif; ?>
    </div>

    <div class="mb-4">
      <label for="is_aktif" class="form-label">Status tampilan layanan</label>
      <select id="is_aktif" name="is_aktif" class="form-select">
        <option value="1" <?= (int) $v['is_aktif'] === 1 ? 'selected' : '' ?>>Aktif (tampil di halaman publik)</option>
        <option value="0" <?= (int) $v['is_aktif'] === 0 ? 'selected' : '' ?>>Nonaktif (disembunyikan)</option>
      </select>
    </div>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top">
      <a href="<?= BASE_URL ?>/admin/layanan.php?tab=rental" class="btn btn-secondary">Batal</a>
      <button type="submit" class="btn btn-primary">Simpan kendaraan</button>
    </div>
  </form>

  <?php if ($lama): ?>
    <div class="card-neo mt-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
          <div class="fw-bold"><?= $totalPesanan > 0 ? 'Nonaktifkan kendaraan' : 'Hapus kendaraan' ?></div>
          <div class="small text-secondary">
            <?= $totalPesanan > 0
                ? 'Kendaraan ini sudah pernah dipesan (' . $totalPesanan . ' pesanan), sehingga hanya akan dinonaktifkan.'
                : 'Kendaraan belum pernah dipesan dan dapat dihapus permanen.' ?>
          </div>
        </div>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= (int) $id ?>">
          <input type="hidden" name="aksi" value="hapus">
          <button type="submit" class="btn btn-danger btn-sm"
                  data-confirm="<?= $totalPesanan > 0
                      ? 'Nonaktifkan kendaraan ini?'
                      : 'Hapus data kendaraan ini secara permanen?' ?>">
            <?= $totalPesanan > 0 ? 'Nonaktifkan' : 'Hapus kendaraan' ?>
          </button>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php render_admin_footer(); ?>
