<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$statusValid = ['menunggu_konfirmasi', 'dikonfirmasi', 'selesai', 'dibatalkan'];
if (!in_array($statusFilter, $statusValid, true)) {
    $statusFilter = '';
}

$sql = "SELECT p.*,
               r.nama AS nama_rute, j.jam_berangkat,
               k.nama AS nama_kendaraan
          FROM pemesanan p
          LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
          LEFT JOIN rute_travel r ON r.id = j.rute_id
          LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
         WHERE p.user_id = ?";
$params = [(int) $_SESSION['user']['id']];

if ($statusFilter !== '') {
    $sql .= ' AND p.status_pemesanan = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.created_at DESC, p.id DESC';

$q = $pdo->prepare($sql);
$q->execute($params);
$daftar = $q->fetchAll();

$flash = flash_get();
if (!$flash && !empty($_SESSION['flash_sukses'])) {
    $flash = ['tipe' => 'sukses', 'pesan' => (string) $_SESSION['flash_sukses']];
    unset($_SESSION['flash_sukses']);
}

render_page_header('Pesanan Saya', 'pesanan');
?>

<div class="container">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
      <h1 class="h3 mb-1">Pesanan Saya</h1>
      <p class="text-secondary mb-0">Pantau status konfirmasi, pembayaran, dan invoice pemesanan Anda.</p>
    </div>
    <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-primary">Pesan layanan</a>
  </div>

  <?php if ($flash): ?>
    <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
      <?= e($flash['pesan']) ?>
    </div>
  <?php endif; ?>

  <div class="d-flex flex-wrap gap-2 mb-3">
    <a href="<?= BASE_URL ?>/pelanggan/pesanan.php"
       class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-secondary' ?>">Semua</a>
    <?php foreach ($statusValid as $st): ?>
      <a href="<?= BASE_URL ?>/pelanggan/pesanan.php?status=<?= e($st) ?>"
         class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-secondary' ?>">
        <?= e(label_pemesanan($st)) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($daftar)): ?>
    <div class="card-neo">
      <p class="text-secondary mb-3">
        <?= $statusFilter !== ''
            ? 'Tidak ada pemesanan dengan status ' . e(label_pemesanan($statusFilter)) . '.'
            : 'Belum ada pemesanan. Pilih layanan untuk membuat pesanan pertama.' ?>
      </p>
      <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-primary">Lihat layanan</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Kode</th>
            <th>Layanan</th>
            <th>Tanggal</th>
            <th class="text-end">Total</th>
            <th>Status pesanan</th>
            <th>Status bayar</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftar as $row): ?>
            <?php
              $kode = $row['kode'] ?: sprintf('%s-%04d', $row['jenis'] === 'travel' ? 'TRV' : 'RNT', $row['id']);
              if ($row['jenis'] === 'travel') {
                  $layanan = ($row['nama_rute'] ?? 'Travel');
                  $subLayanan = !empty($row['jam_berangkat'])
                      ? 'Jam ' . str_replace(':', '.', substr((string) $row['jam_berangkat'], 0, 5))
                        . ' &middot; ' . (int) $row['jumlah_penumpang'] . ' penumpang'
                      : (int) $row['jumlah_penumpang'] . ' penumpang';
                  $tanggal = format_tanggal($row['tgl_mulai']);
              } else {
                  $layanan = ($row['nama_kendaraan'] ?? 'Rental kendaraan');
                  $subLayanan = (int) $row['jumlah_satuan'] . ' hari';
                  $tanggal = format_tanggal($row['tgl_mulai'])
                      . ($row['tgl_mulai'] !== $row['tgl_selesai'] ? ' s.d. ' . format_tanggal($row['tgl_selesai']) : '');
              }
            ?>
            <tr>
              <td class="fw-semibold angka"><?= e($kode) ?></td>
              <td>
                <div class="fw-semibold"><?= e($layanan) ?></div>
                <div class="small text-secondary">
                  <?= $row['jenis'] === 'travel' ? 'Travel' : 'Rental' ?> &middot; <?= $subLayanan ?>
                </div>
              </td>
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
                <a href="<?= BASE_URL ?>/pelanggan/pesanan-detail.php?id=<?= (int) $row['id'] ?>"
                   class="btn btn-secondary btn-sm">Detail</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_page_footer(); ?>
