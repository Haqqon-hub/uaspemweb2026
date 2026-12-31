<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$ringkasPesanan = $pdo->query(
    "SELECT COUNT(*) AS total_pesanan,
            SUM(CASE WHEN status_pemesanan = 'menunggu_konfirmasi' THEN 1 ELSE 0 END) AS menunggu_konfirmasi,
            SUM(CASE WHEN status_pembayaran = 'menunggu_verifikasi' THEN 1 ELSE 0 END) AS menunggu_verifikasi,
            COALESCE(SUM(CASE WHEN status_pembayaran = 'terverifikasi' THEN total_biaya ELSE 0 END), 0) AS total_transaksi
       FROM pemesanan"
)->fetch();

$armadaTersedia = (int) $pdo->query(
    "SELECT COUNT(*) FROM kendaraan WHERE is_aktif = 1 AND status = 'tersedia'"
)->fetchColumn();

$jumlahPelanggan = (int) $pdo->query(
    "SELECT COUNT(*) FROM users WHERE role = 'pelanggan'"
)->fetchColumn();

$terbaru = $pdo->query(
    'SELECT p.*, u.nama AS nama_akun
       FROM pemesanan p
       JOIN users u ON u.id = p.user_id
      ORDER BY p.created_at DESC, p.id DESC
      LIMIT 8'
)->fetchAll();

render_admin_header('Dashboard', 'dashboard');
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h3 mb-1">Dashboard</h1>
    <p class="text-secondary mb-0">Ringkasan operasional pemesanan, pembayaran, dan armada UNIDA Transport.</p>
  </div>
  <a href="<?= BASE_URL ?>/admin/pemesanan.php" class="btn btn-primary">Lihat semua pemesanan</a>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="card-neo h-100">
      <div class="small text-secondary mb-1">Total pemesanan</div>
      <div class="fs-2 fw-bold angka"><?= (int) ($ringkasPesanan['total_pesanan'] ?? 0) ?></div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card-neo h-100">
      <div class="small text-secondary mb-1">Menunggu konfirmasi</div>
      <div class="fs-2 fw-bold angka"><?= (int) ($ringkasPesanan['menunggu_konfirmasi'] ?? 0) ?></div>
      <a href="<?= BASE_URL ?>/admin/pemesanan.php?status=menunggu_konfirmasi" class="small">Periksa pesanan</a>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card-neo h-100">
      <div class="small text-secondary mb-1">Menunggu verifikasi</div>
      <div class="fs-2 fw-bold angka"><?= (int) ($ringkasPesanan['menunggu_verifikasi'] ?? 0) ?></div>
      <a href="<?= BASE_URL ?>/admin/pemesanan.php?bayar=menunggu_verifikasi" class="small">Periksa pembayaran</a>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card-neo h-100">
      <div class="small text-secondary mb-1">Armada tersedia</div>
      <div class="fs-2 fw-bold angka"><?= $armadaTersedia ?></div>
      <a href="<?= BASE_URL ?>/admin/layanan.php?tab=rental" class="small">Kelola armada</a>
    </div>
  </div>
</div>

<div class="card-neo mb-4 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
  <div>
    <span class="fw-bold angka"><?= $jumlahPelanggan ?></span> pelanggan terdaftar
    <span class="mx-2 text-secondary">|</span>
    Transaksi terverifikasi: <span class="fw-bold angka"><?= rupiah($ringkasPesanan['total_transaksi'] ?? 0) ?></span>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= BASE_URL ?>/admin/pelanggan.php" class="btn btn-secondary btn-sm">Data pelanggan</a>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="btn btn-secondary btn-sm">Laporan</a>
  </div>
</div>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h2 class="h5 mb-0">Pemesanan terbaru</h2>
  <a href="<?= BASE_URL ?>/admin/pemesanan.php" class="small fw-semibold">Lihat semua &rarr;</a>
</div>

<?php if (empty($terbaru)): ?>
  <div class="card-neo text-secondary">Belum ada data pemesanan masuk.</div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Pelanggan</th>
          <th>Jenis</th>
          <th>Tanggal</th>
          <th class="text-end">Total</th>
          <th>Status</th>
          <th>Bayar</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($terbaru as $row): ?>
          <?php
            $kode = $row['kode'] ?: sprintf('%s-%04d', $row['jenis'] === 'travel' ? 'TRV' : 'RNT', $row['id']);
            $tanggal = format_tanggal($row['tgl_mulai'])
                . ($row['tgl_mulai'] !== $row['tgl_selesai'] ? ' s.d. ' . format_tanggal($row['tgl_selesai']) : '');
          ?>
          <tr>
            <td class="fw-semibold angka"><?= e($kode) ?></td>
            <td><?= e($row['nama_pemesan']) ?></td>
            <td><?= $row['jenis'] === 'travel' ? 'Travel' : 'Rental' ?></td>
            <td><?= e($tanggal) ?></td>
            <td class="text-end fw-semibold angka"><?= rupiah($row['total_biaya']) ?></td>
            <td>
              <span class="badge-status <?= e(badge_pemesanan($row['status_pemesanan'])) ?>">
                <?= e(label_pemesanan($row['status_pemesanan'])) ?>
              </span>
            </td>
            <td>
              <span class="badge-status <?= e(badge_pembayaran($row['status_pembayaran'])) ?>">
                <?= e(label_pembayaran($row['status_pembayaran'], $row['status_pemesanan'])) ?>
              </span>
            </td>
            <td>
              <a href="<?= BASE_URL ?>/admin/pemesanan-detail.php?id=<?= (int) $row['id'] ?>"
                 class="btn btn-secondary btn-sm">Detail</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
