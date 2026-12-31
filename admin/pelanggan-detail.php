<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$id = (int) ($_GET['id'] ?? 0);
$q = $pdo->prepare("SELECT id, nama, email, telepon, created_at FROM users WHERE id = ? AND role = 'pelanggan'");
$q->execute([$id]);
$u = $q->fetch();
if (!$u) {
    http_response_code(404);
    render_admin_header('Pelanggan tidak ditemukan', 'pelanggan');
    echo '<div class="card-neo">Pelanggan tidak ditemukan. <a href="' . BASE_URL . '/admin/pelanggan.php">Kembali ke daftar pelanggan</a></div>';
    render_admin_footer();
    exit;
}

$q = $pdo->prepare(
    "SELECT p.id, p.kode, p.jenis, p.tgl_mulai, p.tgl_selesai, p.total_biaya,
            p.status_pemesanan, p.status_pembayaran
       FROM pemesanan p
      WHERE p.user_id = ?
      ORDER BY p.created_at DESC, p.id DESC"
);
$q->execute([$id]);
$riwayat = $q->fetchAll();

$totalTransaksi = 0;
foreach ($riwayat as $r) {
    if ($r['status_pembayaran'] === 'terverifikasi') {
        $totalTransaksi += (int) $r['total_biaya'];
    }
}

render_admin_header('Detail pelanggan', 'pelanggan');
?>

<nav class="small mb-3" aria-label="Navigasi halaman">
  <a href="<?= BASE_URL ?>/admin/pelanggan.php">&larr; Kembali ke data pelanggan</a>
</nav>

<h1 class="h3 mb-3"><?= e($u['nama']) ?></h1>

<div class="card-neo mb-4">
  <div class="row">
    <div class="col-md-4">
      <div class="small text-secondary">Email</div>
      <div class="fw-semibold"><?= e($u['email']) ?></div>
    </div>
    <div class="col-md-4">
      <div class="small text-secondary">Telepon</div>
      <div class="fw-semibold angka"><?= e($u['telepon']) ?></div>
    </div>
    <div class="col-md-4">
      <div class="small text-secondary">Terdaftar</div>
      <div class="fw-semibold"><?= e(format_tanggal($u['created_at'])) ?></div>
    </div>
  </div>
  <div class="row mt-3 pt-3 border-top">
    <div class="col-md-4">
      <div class="small text-secondary">Jumlah pesanan</div>
      <div class="fw-bold angka"><?= count($riwayat) ?></div>
    </div>
    <div class="col-md-4">
      <div class="small text-secondary">Total transaksi (terverifikasi)</div>
      <div class="fw-bold angka"><?= rupiah($totalTransaksi) ?></div>
    </div>
  </div>
</div>

<h2 class="h5 mb-3">Riwayat pemesanan</h2>
<?php if (empty($riwayat)): ?>
  <div class="card-neo text-secondary">Pelanggan ini belum pernah membuat pesanan.</div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Kode</th>
          <th>Jenis</th>
          <th>Tanggal</th>
          <th class="text-end">Total</th>
          <th>Status</th>
          <th>Pembayaran</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayat as $r): ?>
          <tr>
            <td class="angka"><?= e($r['kode'] ?? '-') ?></td>
            <td><?= $r['jenis'] === 'travel' ? 'Travel' : 'Rental' ?></td>
            <td><?= e(format_tanggal($r['tgl_mulai'])) ?><?= $r['tgl_mulai'] !== $r['tgl_selesai'] ? ' s.d. ' . e(format_tanggal($r['tgl_selesai'])) : '' ?></td>
            <td class="text-end angka"><?= rupiah($r['total_biaya']) ?></td>
            <td><span class="badge-status <?= e(badge_pemesanan($r['status_pemesanan'])) ?>"><?= e(label_pemesanan($r['status_pemesanan'])) ?></span></td>
            <td><span class="badge-status <?= e(badge_pembayaran($r['status_pembayaran'])) ?>"><?= e(label_pembayaran($r['status_pembayaran'], $r['status_pemesanan'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
