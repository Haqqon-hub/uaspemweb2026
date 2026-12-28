<?php
require __DIR__ . '/includes/init.php';
require_login();

$user    = $_SESSION['user'];
$isAdmin = $user['role'] === 'admin';
$id      = (int) ($_GET['id'] ?? 0);

// Pelanggan hanya boleh membuka pesanan miliknya; Admin boleh semua.
$sql = 'SELECT p.*, u.email AS email_pelanggan,
               r.nama AS nama_rute, r.titik_berangkat, r.tujuan, j.jam_berangkat,
               k.nama AS nama_kendaraan, k.jenis AS jenis_kendaraan
          FROM pemesanan p
          JOIN users u ON u.id = p.user_id
          LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
          LEFT JOIN rute_travel r ON r.id = j.rute_id
          LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
         WHERE p.id = ?';
$params = [$id];
if (!$isAdmin) {
    $sql .= ' AND p.user_id = ?';
    $params[] = $user['id'];
}
$q = $pdo->prepare($sql);
$q->execute($params);
$p = $q->fetch();

if (!$p) {
    http_response_code(404);
    exit('Pesanan tidak ditemukan.');
}

// Invoice tersedia sejak pesanan dikonfirmasi.
if (!in_array($p['status_pemesanan'], ['dikonfirmasi', 'selesai'], true)) {
    http_response_code(403);
    exit('Invoice baru tersedia setelah pesanan dikonfirmasi Admin.');
}

$nomor   = 'INV-' . ($p['kode'] ?: sprintf('%s-%04d', $p['jenis'] === 'travel' ? 'TRV' : 'RNT', $p['id']));
$terbit  = $p['tgl_konfirmasi'] ?: $p['created_at'];
$lunas   = $p['status_pembayaran'] === 'terverifikasi';
$urlBack = $isAdmin
    ? BASE_URL . '/admin/pemesanan-detail.php?id=' . (int) $p['id']
    : BASE_URL . '/pelanggan/pesanan-detail.php?id=' . (int) $p['id'];

if ($p['jenis'] === 'travel') {
    $layanan = $p['nama_rute'] . ' (' . $p['titik_berangkat'] . ' → ' . $p['tujuan'] . ')';
    $tanggal = format_tanggal($p['tgl_mulai']) . ', ' . str_replace(':', '.', substr((string) $p['jam_berangkat'], 0, 5));
    $satuan  = 'penumpang';
} else {
    $layanan = $p['nama_kendaraan'] . ' (' . $p['jenis_kendaraan'] . ')';
    $tanggal = format_tanggal($p['tgl_mulai'])
             . ($p['tgl_mulai'] !== $p['tgl_selesai'] ? ' s.d. ' . format_tanggal($p['tgl_selesai']) : '');
    $satuan  = 'hari';
}

render_page_header('Invoice ' . $nomor, '');
?>

<div class="container">
  <div class="no-print d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <a href="<?= e($urlBack) ?>">&larr; Kembali ke detail pesanan</a>
    <button type="button" class="btn btn-primary" onclick="window.print()">Cetak invoice</button>
  </div>

  <div class="card-neo">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4 pb-3 border-bottom">
      <div>
        <h1 class="h4 mb-1">UNIDA Transport &amp; Travel</h1>
        <div class="small text-secondary">Universitas Darussalam Gontor</div>
      </div>
      <div class="text-end">
        <div class="fw-bold angka"><?= e($nomor) ?></div>
        <div class="small text-secondary">Tanggal terbit: <?= e(format_tanggal($terbit)) ?></div>
        <div class="mt-2">
          <span class="badge-status <?= $lunas ? 'badge-ok' : 'badge-wait' ?>">
            Status bayar: <?= e(label_pembayaran($p['status_pembayaran'], $p['status_pemesanan'])) ?>
          </span>
        </div>
      </div>
    </div>

    <div class="row mb-4">
      <div class="col-md-6">
        <div class="small text-secondary">Pelanggan</div>
        <div class="fw-bold"><?= e($p['nama_pemesan']) ?></div>
        <div class="small"><?= e($p['telepon']) ?></div>
        <div class="small"><?= e($p['email_pelanggan']) ?></div>
      </div>
      <div class="col-md-6">
        <div class="small text-secondary">Kode pesanan</div>
        <div class="fw-bold angka"><?= e($p['kode'] ?? '-') ?></div>
        <div class="small">Jenis layanan: <?= $p['jenis'] === 'travel' ? 'Travel' : 'Rental kendaraan' ?></div>
        <div class="small">Status pesanan: <?= e(label_pemesanan($p['status_pemesanan'])) ?></div>
      </div>
    </div>

    <div class="table-wrap mb-3">
      <table class="table">
        <thead>
          <tr>
            <th>Layanan</th>
            <th>Tanggal</th>
            <th class="text-end">Tarif</th>
            <th class="text-end">Jumlah</th>
            <th class="text-end">Subtotal</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td><?= e($layanan) ?></td>
            <td><?= e($tanggal) ?></td>
            <td class="text-end angka"><?= rupiah($p['tarif_satuan']) ?></td>
            <td class="text-end angka"><?= (int) $p['jumlah_satuan'] ?> <?= e($satuan) ?></td>
            <td class="text-end angka"><?= rupiah($p['total_biaya']) ?></td>
          </tr>
        </tbody>
      </table>
    </div>

    <div class="d-flex justify-content-end">
      <div class="text-end">
        <div class="small text-secondary">Total</div>
        <div class="fs-4 fw-bold angka"><?= rupiah($p['total_biaya']) ?></div>
      </div>
    </div>

    <?php if (!$lunas): ?>
      <p class="small text-secondary mt-4 mb-0">
        Pembayaran belum terverifikasi. Instruksi pembayaran: <?= e(INSTRUKSI_BAYAR) ?>
      </p>
    <?php endif; ?>
  </div>
</div>

<?php render_page_footer(); ?>
