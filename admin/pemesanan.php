<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$cari   = trim((string) ($_GET['q'] ?? ''));
$jenis  = (string) ($_GET['jenis'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$bayar  = (string) ($_GET['bayar'] ?? '');

$jenisValid  = ['travel', 'rental'];
$statusValid = ['menunggu_konfirmasi', 'dikonfirmasi', 'selesai', 'dibatalkan'];
$bayarValid  = ['belum_dibayar', 'menunggu_verifikasi', 'terverifikasi', 'ditolak'];

if (!in_array($jenis, $jenisValid, true)) {
    $jenis = '';
}
if (!in_array($status, $statusValid, true)) {
    $status = '';
}
if (!in_array($bayar, $bayarValid, true)) {
    $bayar = '';
}

$sql = 'SELECT p.*, u.nama AS nama_akun, u.email AS email_akun
          FROM pemesanan p
          JOIN users u ON u.id = p.user_id
         WHERE 1=1';
$params = [];

if ($cari !== '') {
    $sql .= ' AND (p.kode LIKE ? OR p.nama_pemesan LIKE ? OR u.nama LIKE ? OR p.telepon LIKE ?)';
    $like = '%' . $cari . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($jenis !== '') {
    $sql .= ' AND p.jenis = ?';
    $params[] = $jenis;
}
if ($status !== '') {
    $sql .= ' AND p.status_pemesanan = ?';
    $params[] = $status;
}
if ($bayar !== '') {
    $sql .= ' AND p.status_pembayaran = ?';
    $params[] = $bayar;
}

$sql .= ' ORDER BY p.created_at DESC, p.id DESC';

$q = $pdo->prepare($sql);
$q->execute($params);
$daftar = $q->fetchAll();

$adaFilter = ($cari !== '' || $jenis !== '' || $status !== '' || $bayar !== '');

render_admin_header('Pemesanan', 'pemesanan');
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h3 mb-1">Pemesanan</h1>
    <p class="text-secondary mb-0">Kelola konfirmasi pesanan masuk, verifikasi pembayaran, dan penyelesaian layanan.</p>
  </div>
</div>

<form method="get" class="card-neo mb-4">
  <div class="row g-2 align-items-end">
    <div class="col-md-4">
      <label for="q" class="form-label">Cari kode atau nama</label>
      <input type="search" id="q" name="q" class="form-control" value="<?= e($cari) ?>"
             placeholder="Kode pesanan, nama pemesan, telepon">
    </div>
    <div class="col-md-2">
      <label for="jenis" class="form-label">Jenis</label>
      <select id="jenis" name="jenis" class="form-select">
        <option value="">Semua</option>
        <option value="travel" <?= $jenis === 'travel' ? 'selected' : '' ?>>Travel</option>
        <option value="rental" <?= $jenis === 'rental' ? 'selected' : '' ?>>Rental</option>
      </select>
    </div>
    <div class="col-md-3">
      <label for="status" class="form-label">Status pesanan</label>
      <select id="status" name="status" class="form-select">
        <option value="">Semua</option>
        <?php foreach ($statusValid as $st): ?>
          <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>>
            <?= e(label_pemesanan($st)) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label for="bayar" class="form-label">Status bayar</label>
      <select id="bayar" name="bayar" class="form-select">
        <option value="">Semua</option>
        <option value="belum_dibayar" <?= $bayar === 'belum_dibayar' ? 'selected' : '' ?>>Belum dibayar / Menunggu bayar</option>
        <option value="menunggu_verifikasi" <?= $bayar === 'menunggu_verifikasi' ? 'selected' : '' ?>>Menunggu verifikasi</option>
        <option value="terverifikasi" <?= $bayar === 'terverifikasi' ? 'selected' : '' ?>>Pembayaran terverifikasi</option>
        <option value="ditolak" <?= $bayar === 'ditolak' ? 'selected' : '' ?>>Pembayaran ditolak</option>
      </select>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary btn-sm">Terapkan filter</button>
    <?php if ($adaFilter): ?>
      <a href="<?= BASE_URL ?>/admin/pemesanan.php" class="btn btn-secondary btn-sm">Reset</a>
    <?php endif; ?>
  </div>
</form>

<?php if (empty($daftar)): ?>
  <div class="card-neo text-secondary">
    <?= $adaFilter ? 'Tidak ada pemesanan yang sesuai dengan filter.' : 'Belum ada data pemesanan.' ?>
  </div>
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
        <?php foreach ($daftar as $row): ?>
          <?php
            $kode = $row['kode'] ?: sprintf('%s-%04d', $row['jenis'] === 'travel' ? 'TRV' : 'RNT', $row['id']);
            $tanggal = format_tanggal($row['tgl_mulai'])
                . ($row['tgl_mulai'] !== $row['tgl_selesai'] ? ' s.d. ' . format_tanggal($row['tgl_selesai']) : '');
          ?>
          <tr>
            <td class="fw-semibold angka"><?= e($kode) ?></td>
            <td>
              <div class="fw-semibold"><?= e($row['nama_pemesan']) ?></div>
              <div class="small text-secondary angka"><?= e($row['telepon']) ?></div>
            </td>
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
