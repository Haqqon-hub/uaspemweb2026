<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$cari = trim($_GET['q'] ?? '');
$sql = "SELECT u.id, u.nama, u.email, u.telepon, u.created_at,
               COUNT(p.id) AS jumlah_pesanan,
               COALESCE(SUM(CASE WHEN p.status_pembayaran = 'terverifikasi' THEN p.total_biaya END), 0) AS total_transaksi
          FROM users u
          LEFT JOIN pemesanan p ON p.user_id = u.id
         WHERE u.role = 'pelanggan'";
$params = [];
if ($cari !== '') {
    $sql .= ' AND (u.nama LIKE ? OR u.email LIKE ? OR u.telepon LIKE ?)';
    $like = '%' . $cari . '%';
    $params = [$like, $like, $like];
}
$sql .= ' GROUP BY u.id ORDER BY u.created_at DESC, u.id DESC';
$q = $pdo->prepare($sql);
$q->execute($params);
$daftar = $q->fetchAll();

render_admin_header('Pelanggan', 'pelanggan');
?>

<div class="mb-4">
  <h1 class="h3 mb-1">Data pelanggan</h1>
  <p class="text-secondary mb-0">Daftar akun pelanggan beserta jumlah pesanan dan total transaksinya.</p>
</div>

<form method="get" class="d-flex flex-wrap gap-2 mb-3">
  <input type="search" name="q" class="form-control" style="max-width:360px" value="<?= e($cari) ?>"
         placeholder="Cari nama, email, atau telepon" aria-label="Cari pelanggan">
  <button type="submit" class="btn btn-secondary">Cari</button>
  <?php if ($cari !== ''): ?>
    <a href="<?= BASE_URL ?>/admin/pelanggan.php" class="btn btn-secondary">Reset</a>
  <?php endif; ?>
</form>

<?php if (empty($daftar)): ?>
  <div class="card-neo text-secondary">
    <?= $cari !== '' ? 'Tidak ada pelanggan yang cocok dengan pencarian.' : 'Belum ada pelanggan terdaftar.' ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Nama</th>
          <th>Email</th>
          <th>Telepon</th>
          <th>Terdaftar</th>
          <th class="text-end">Pesanan</th>
          <th class="text-end">Total transaksi</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($daftar as $u): ?>
          <tr>
            <td class="fw-semibold"><?= e($u['nama']) ?></td>
            <td><?= e($u['email']) ?></td>
            <td class="angka"><?= e($u['telepon']) ?></td>
            <td><?= e(format_tanggal($u['created_at'])) ?></td>
            <td class="text-end angka"><?= (int) $u['jumlah_pesanan'] ?></td>
            <td class="text-end angka"><?= rupiah($u['total_transaksi']) ?></td>
            <td>
              <a href="<?= BASE_URL ?>/admin/pelanggan-detail.php?id=<?= (int) $u['id'] ?>"
                 class="btn btn-secondary btn-sm">Detail</a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
