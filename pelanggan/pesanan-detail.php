<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$id = (int) ($_GET['id'] ?? 0);
$userId = (int) $_SESSION['user']['id'];

$q = $pdo->prepare(
    'SELECT p.*,
            r.nama AS nama_rute, r.titik_berangkat, r.tujuan, j.jam_berangkat,
            k.nama AS nama_kendaraan, k.jenis AS jenis_kendaraan, k.kapasitas AS kapasitas_kendaraan
       FROM pemesanan p
       LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
       LEFT JOIN rute_travel r ON r.id = j.rute_id
       LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
      WHERE p.id = ? AND p.user_id = ?'
);
$q->execute([$id, $userId]);
$p = $q->fetch();

if (!$p) {
    http_response_code(404);
    render_page_header('Pesanan tidak ditemukan', 'pesanan');
    echo '<div class="container"><div class="card-neo">'
       . '<h1 class="h4 mb-2">Pesanan tidak ditemukan</h1>'
       . '<p class="text-secondary mb-3">Pesanan tidak tersedia atau bukan milik akun Anda.</p>'
       . '<a href="' . BASE_URL . '/pelanggan/pesanan.php" class="btn btn-secondary">Kembali ke Pesanan Saya</a>'
       . '</div></div>';
    render_page_footer();
    exit;
}

$errors = [];
$nilai = [
    'metode'        => 'transfer',
    'nama_pengirim' => $p['nama_pemesan'],
    'jumlah'        => (string) (int) $p['total_biaya'],
    'tgl_bayar'     => date('Y-m-d'),
    'catatan'       => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $nilai['metode']        = (string) ($_POST['metode'] ?? 'transfer');
    $nilai['nama_pengirim'] = trim((string) ($_POST['nama_pengirim'] ?? ''));
    $nilai['jumlah']        = trim((string) ($_POST['jumlah'] ?? ''));
    $nilai['tgl_bayar']     = trim((string) ($_POST['tgl_bayar'] ?? ''));
    $nilai['catatan']       = trim((string) ($_POST['catatan'] ?? ''));

    if (!in_array($nilai['metode'], ['transfer', 'tunai'], true)) {
        $errors['metode'] = 'Pilih metode pembayaran yang valid.';
    }
    if ($nilai['nama_pengirim'] === '' || mb_strlen($nilai['nama_pengirim']) > 100) {
        $errors['nama_pengirim'] = 'Nama pengirim wajib diisi (maksimal 100 karakter).';
    }
    $jumlahBayar = filter_var($nilai['jumlah'], FILTER_VALIDATE_INT);
    if ($jumlahBayar === false || $jumlahBayar <= 0) {
        $errors['jumlah'] = 'Nominal pembayaran harus lebih dari 0.';
    }
    $tglObj = DateTime::createFromFormat('Y-m-d', $nilai['tgl_bayar']);
    if (!$tglObj || $tglObj->format('Y-m-d') !== $nilai['tgl_bayar']) {
        $errors['tgl_bayar'] = 'Tanggal pembayaran tidak valid.';
    } elseif ($nilai['tgl_bayar'] > date('Y-m-d')) {
        $errors['tgl_bayar'] = 'Tanggal pembayaran tidak boleh melebihi hari ini.';
    }
    if (mb_strlen($nilai['catatan']) > 255) {
        $errors['catatan'] = 'Catatan maksimal 255 karakter.';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $cek = $pdo->prepare('SELECT status_pemesanan, status_pembayaran FROM pemesanan WHERE id = ? AND user_id = ? FOR UPDATE');
            $cek->execute([$id, $userId]);
            $terkini = $cek->fetch();

            if (!$terkini || $terkini['status_pemesanan'] !== 'dikonfirmasi') {
                throw new RuntimeException('Konfirmasi pembayaran hanya dapat dilakukan untuk pesanan yang sudah dikonfirmasi Admin.');
            }
            if (!in_array($terkini['status_pembayaran'], ['belum_dibayar', 'ditolak'], true)) {
                throw new RuntimeException('Status pembayaran pesanan ini sudah dikirim atau telah terverifikasi.');
            }

            $ins = $pdo->prepare(
                'INSERT INTO pembayaran (pemesanan_id, metode, nama_pengirim, jumlah, tgl_bayar, catatan)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $id,
                $nilai['metode'],
                $nilai['nama_pengirim'],
                (int) $jumlahBayar,
                $nilai['tgl_bayar'],
                $nilai['catatan'] !== '' ? $nilai['catatan'] : null,
            ]);

            $upd = $pdo->prepare("UPDATE pemesanan SET status_pembayaran = 'menunggu_verifikasi' WHERE id = ?");
            $upd->execute([$id]);

            $pdo->commit();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors['umum'] = $ex instanceof RuntimeException
                ? $ex->getMessage()
                : 'Konfirmasi pembayaran gagal disimpan. Silakan coba lagi.';
        }

        if (empty($errors)) {
            flash_set('sukses', 'Konfirmasi pembayaran berhasil dikirim. Admin akan memeriksa pembayaran Anda.');
            redirect('/pelanggan/pesanan-detail.php?id=' . $id);
        }
    }
}

$qBayar = $pdo->prepare('SELECT * FROM pembayaran WHERE pemesanan_id = ? ORDER BY created_at DESC, id DESC');
$qBayar->execute([$id]);
$riwayatBayar = $qBayar->fetchAll();

$flash = flash_get();
if (!$flash && !empty($_SESSION['flash_sukses'])) {
    $flash = ['tipe' => 'sukses', 'pesan' => (string) $_SESSION['flash_sukses']];
    unset($_SESSION['flash_sukses']);
}

$kode = $p['kode'] ?: sprintf('%s-%04d', $p['jenis'] === 'travel' ? 'TRV' : 'RNT', $p['id']);
$bisaBayar = $p['status_pemesanan'] === 'dikonfirmasi'
    && in_array($p['status_pembayaran'], ['belum_dibayar', 'ditolak'], true);
$bisaInvoice = in_array($p['status_pemesanan'], ['dikonfirmasi', 'selesai'], true);

render_page_header('Detail pesanan ' . $kode, 'pesanan');
?>

<div class="container">
  <nav class="small mb-3" aria-label="Navigasi halaman">
    <a href="<?= BASE_URL ?>/pelanggan/pesanan.php">&larr; Kembali ke Pesanan Saya</a>
  </nav>

  <?php if ($flash): ?>
    <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
      <?= e($flash['pesan']) ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($errors['umum'])): ?>
    <div class="alert alert-danger border-2 border-dark" role="alert">
      <?= e($errors['umum']) ?>
    </div>
  <?php endif; ?>

  <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div>
      <div class="small text-secondary">Kode pesanan</div>
      <h1 class="h3 mb-1 angka"><?= e($kode) ?></h1>
      <div class="small text-secondary">Dibuat pada <?= e(format_tanggal($p['created_at'])) ?></div>
    </div>
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <span class="badge-status <?= e(badge_pemesanan($p['status_pemesanan'])) ?>">
        <?= e(label_pemesanan($p['status_pemesanan'])) ?>
      </span>
      <span class="badge-status <?= e(badge_pembayaran($p['status_pembayaran'])) ?>">
        <?= e(label_pembayaran($p['status_pembayaran'], $p['status_pemesanan'])) ?>
      </span>
      <?php if ($bisaInvoice): ?>
        <a href="<?= BASE_URL ?>/invoice.php?id=<?= (int) $p['id'] ?>" class="btn btn-secondary btn-sm">Lihat invoice</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="row g-3 mb-4">
    <div class="col-md-7">
      <div class="card-neo h-100">
        <h2 class="h5 mb-3">Detail layanan</h2>
        <dl class="row mb-0">
          <dt class="col-sm-4">Jenis layanan</dt>
          <dd class="col-sm-8"><?= $p['jenis'] === 'travel' ? 'Travel' : 'Rental kendaraan' ?></dd>

          <?php if ($p['jenis'] === 'travel'): ?>
            <dt class="col-sm-4">Rute</dt>
            <dd class="col-sm-8">
              <div class="fw-semibold"><?= e($p['nama_rute'] ?? '-') ?></div>
              <div class="small text-secondary"><?= e($p['titik_berangkat'] ?? '-') ?> &rarr; <?= e($p['tujuan'] ?? '-') ?></div>
            </dd>
            <dt class="col-sm-4">Tanggal berangkat</dt>
            <dd class="col-sm-8"><?= e(format_tanggal($p['tgl_mulai'])) ?></dd>
            <dt class="col-sm-4">Jam berangkat</dt>
            <dd class="col-sm-8 angka"><?= e(str_replace(':', '.', substr((string) ($p['jam_berangkat'] ?? ''), 0, 5))) ?></dd>
            <dt class="col-sm-4">Penumpang</dt>
            <dd class="col-sm-8"><?= (int) $p['jumlah_penumpang'] ?> orang</dd>
          <?php else: ?>
            <dt class="col-sm-4">Kendaraan</dt>
            <dd class="col-sm-8">
              <div class="fw-semibold"><?= e($p['nama_kendaraan'] ?? '-') ?></div>
              <div class="small text-secondary"><?= e($p['jenis_kendaraan'] ?? '-') ?> &middot; <?= (int) $p['kapasitas_kendaraan'] ?> penumpang</div>
            </dd>
            <dt class="col-sm-4">Tanggal sewa</dt>
            <dd class="col-sm-8">
              <?= e(format_tanggal($p['tgl_mulai'])) ?>
              <?= $p['tgl_mulai'] !== $p['tgl_selesai'] ? ' s.d. ' . e(format_tanggal($p['tgl_selesai'])) : '' ?>
              (<?= (int) $p['jumlah_satuan'] ?> hari)
            </dd>
            <dt class="col-sm-4">Keperluan</dt>
            <dd class="col-sm-8"><?= e($p['keperluan'] ?: '-') ?></dd>
          <?php endif; ?>

          <dt class="col-sm-4">Nama pemesan</dt>
          <dd class="col-sm-8"><?= e($p['nama_pemesan']) ?></dd>
          <dt class="col-sm-4">Telepon</dt>
          <dd class="col-sm-8 angka"><?= e($p['telepon']) ?></dd>
          <?php if (!empty($p['catatan'])): ?>
            <dt class="col-sm-4">Catatan</dt>
            <dd class="col-sm-8"><?= e($p['catatan']) ?></dd>
          <?php endif; ?>
        </dl>
      </div>
    </div>

    <div class="col-md-5">
      <div class="card-neo h-100 d-flex flex-column justify-content-between">
        <div>
          <h2 class="h5 mb-3">Rincian biaya</h2>
          <div class="d-flex justify-content-between mb-2">
            <span class="text-secondary">Tarif satuan</span>
            <span class="angka"><?= rupiah($p['tarif_satuan']) ?></span>
          </div>
          <div class="d-flex justify-content-between mb-3">
            <span class="text-secondary">Jumlah</span>
            <span class="angka">
              <?= (int) $p['jumlah_satuan'] ?> <?= $p['jenis'] === 'travel' ? 'penumpang' : 'hari' ?>
            </span>
          </div>
        </div>
        <div class="pt-3 border-top d-flex justify-content-between align-items-center">
          <span class="fw-bold">Total biaya</span>
          <span class="fs-4 fw-bold angka"><?= rupiah($p['total_biaya']) ?></span>
        </div>
      </div>
    </div>
  </div>

  <?php if ($p['status_pemesanan'] === 'menunggu_konfirmasi'): ?>
    <div class="card-neo mb-4">
      <h2 class="h5 mb-2">Menunggu konfirmasi Admin</h2>
      <p class="text-secondary mb-0">
        Pesanan Anda sedang diperiksa oleh pengelola. Instruksi pembayaran dan invoice akan tersedia setelah pesanan dikonfirmasi.
      </p>
    </div>
  <?php elseif ($p['status_pemesanan'] === 'dibatalkan'): ?>
    <div class="card-neo mb-4">
      <h2 class="h5 mb-2">Pesanan dibatalkan</h2>
      <p class="text-secondary mb-0">
        Pesanan ini telah dibatalkan. Silakan buat pemesanan baru melalui halaman layanan jika masih membutuhkan perjalanan.
      </p>
    </div>
  <?php elseif ($bisaBayar): ?>
    <div class="card-neo mb-4">
      <h2 class="h5 mb-2">Instruksi &amp; konfirmasi pembayaran</h2>

      <?php if ($p['status_pembayaran'] === 'ditolak'): ?>
        <div class="alert alert-danger border-2 border-dark" role="alert">
          Konfirmasi pembayaran sebelumnya ditolak oleh Admin. Periksa kembali nominal serta data pengirim, lalu kirim ulang konfirmasi pembayaran.
        </div>
      <?php endif; ?>

      <div class="p-3 mb-3 rounded-1 border border-2 border-dark" style="background:var(--u-bg);">
        <div class="small text-secondary mb-1">Instruksi pembayaran manual</div>
        <div class="mb-2"><?= e(INSTRUKSI_BAYAR) ?></div>
        <div class="fw-bold">Nominal yang harus dibayar: <span class="angka"><?= rupiah($p['total_biaya']) ?></span></div>
      </div>

      <form method="post" novalidate>
        <?= csrf_field() ?>
        <div class="row g-3">
          <div class="col-md-6">
            <label for="metode" class="form-label">Metode pembayaran *</label>
            <select id="metode" name="metode" class="form-select <?= isset($errors['metode']) ? 'is-invalid' : '' ?>" required>
              <option value="transfer" <?= $nilai['metode'] === 'transfer' ? 'selected' : '' ?>>Transfer</option>
              <option value="tunai" <?= $nilai['metode'] === 'tunai' ? 'selected' : '' ?>>Tunai (di loket)</option>
            </select>
            <?php if (isset($errors['metode'])): ?>
              <div class="invalid-feedback"><?= e($errors['metode']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label for="nama_pengirim" class="form-label">Nama pengirim / penyetor *</label>
            <input type="text" id="nama_pengirim" name="nama_pengirim"
                   class="form-control <?= isset($errors['nama_pengirim']) ? 'is-invalid' : '' ?>"
                   value="<?= e($nilai['nama_pengirim']) ?>" maxlength="100" required>
            <?php if (isset($errors['nama_pengirim'])): ?>
              <div class="invalid-feedback"><?= e($errors['nama_pengirim']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label for="jumlah" class="form-label">Nominal dibayar (Rp) *</label>
            <input type="number" id="jumlah" name="jumlah" min="1"
                   class="form-control angka <?= isset($errors['jumlah']) ? 'is-invalid' : '' ?>"
                   value="<?= e($nilai['jumlah']) ?>" required>
            <?php if (isset($errors['jumlah'])): ?>
              <div class="invalid-feedback"><?= e($errors['jumlah']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label for="tgl_bayar" class="form-label">Tanggal bayar *</label>
            <input type="date" id="tgl_bayar" name="tgl_bayar" max="<?= e(date('Y-m-d')) ?>"
                   class="form-control <?= isset($errors['tgl_bayar']) ? 'is-invalid' : '' ?>"
                   value="<?= e($nilai['tgl_bayar']) ?>" required>
            <?php if (isset($errors['tgl_bayar'])): ?>
              <div class="invalid-feedback"><?= e($errors['tgl_bayar']) ?></div>
            <?php endif; ?>
          </div>

          <div class="col-12">
            <label for="catatan_bayar" class="form-label">Catatan pembayaran (opsional)</label>
            <input type="text" id="catatan_bayar" name="catatan"
                   class="form-control <?= isset($errors['catatan']) ? 'is-invalid' : '' ?>"
                   value="<?= e($nilai['catatan']) ?>" maxlength="255"
                   placeholder="Contoh: Transfer BNI a.n. Nabil / nomor referensi">
            <?php if (isset($errors['catatan'])): ?>
              <div class="invalid-feedback"><?= e($errors['catatan']) ?></div>
            <?php endif; ?>
          </div>
        </div>

        <div class="mt-3">
          <button type="submit" class="btn btn-primary">Konfirmasi pembayaran</button>
        </div>
      </form>
    </div>
  <?php elseif ($p['status_pembayaran'] === 'menunggu_verifikasi'): ?>
    <div class="card-neo mb-4">
      <h2 class="h5 mb-2">Menunggu verifikasi pembayaran</h2>
      <p class="text-secondary mb-0">
        Konfirmasi pembayaran Anda sudah kami terima dan sedang diperiksa oleh Admin.
      </p>
    </div>
  <?php elseif ($p['status_pembayaran'] === 'terverifikasi'): ?>
    <div class="card-neo mb-4">
      <h2 class="h5 mb-2">Pembayaran terverifikasi</h2>
      <p class="text-secondary mb-3">
        Pembayaran Anda telah diverifikasi. Anda dapat melihat atau mencetak invoice untuk keperluan perjalanan.
      </p>
      <a href="<?= BASE_URL ?>/invoice.php?id=<?= (int) $p['id'] ?>" class="btn btn-primary">Lihat invoice</a>
    </div>
  <?php endif; ?>

  <?php if (!empty($riwayatBayar)): ?>
    <h2 class="h5 mb-3">Riwayat konfirmasi pembayaran</h2>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Tanggal bayar</th>
            <th>Metode</th>
            <th>Pengirim</th>
            <th class="text-end">Nominal</th>
            <th>Catatan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($riwayatBayar as $b): ?>
            <tr>
              <td><?= e(format_tanggal($b['tgl_bayar'])) ?></td>
              <td><?= $b['metode'] === 'tunai' ? 'Tunai' : 'Transfer' ?></td>
              <td><?= e($b['nama_pengirim']) ?></td>
              <td class="text-end angka"><?= rupiah($b['jumlah']) ?></td>
              <td><?= e($b['catatan'] ?: '-') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_page_footer(); ?>
