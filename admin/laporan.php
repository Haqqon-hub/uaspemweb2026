<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$tanpaParam = !isset($_GET['dari']) && !isset($_GET['sampai'])
    && !isset($_GET['jenis']) && !isset($_GET['status']) && !isset($_GET['bayar']);

$dari   = $tanpaParam ? date('Y-m-01') : trim((string) ($_GET['dari'] ?? ''));
$sampai = $tanpaParam ? date('Y-m-d')  : trim((string) ($_GET['sampai'] ?? ''));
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

$tglValid = function (string $tgl): bool {
    if ($tgl === '') {
        return true;
    }
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    return $d && $d->format('Y-m-d') === $tgl;
};

$errorFilter = '';
if (!$tglValid($dari) || !$tglValid($sampai)) {
    $errorFilter = 'Format tanggal periode tidak valid.';
} elseif ($dari !== '' && $sampai !== '' && $dari > $sampai) {
    $errorFilter = 'Tanggal akhir periode tidak boleh lebih awal dari tanggal awal.';
}

$daftar = [];
$jumlahPesanan = 0;
$jumlahSelesai = 0;
$jumlahDibatalkan = 0;
$totalTransaksi = 0;

if ($errorFilter === '') {
    $sql = 'SELECT p.*,
                   r.nama AS nama_rute, j.jam_berangkat,
                   k.nama AS nama_kendaraan
              FROM pemesanan p
              LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
              LEFT JOIN rute_travel r ON r.id = j.rute_id
              LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
             WHERE 1=1';
    $params = [];

    if ($dari !== '') {
        $sql .= ' AND DATE(p.created_at) >= ?';
        $params[] = $dari;
    }
    if ($sampai !== '') {
        $sql .= ' AND DATE(p.created_at) <= ?';
        $params[] = $sampai;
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

    $jumlahPesanan = count($daftar);
    foreach ($daftar as $row) {
        if ($row['status_pemesanan'] === 'selesai') {
            $jumlahSelesai++;
        } elseif ($row['status_pemesanan'] === 'dibatalkan') {
            $jumlahDibatalkan++;
        }
        if ($row['status_pembayaran'] === 'terverifikasi') {
            $totalTransaksi += (int) $row['total_biaya'];
        }
    }
}

$labelBayarMap = [
    'belum_dibayar'       => 'Belum dibayar',
    'menunggu_verifikasi' => 'Menunggu verifikasi',
    'terverifikasi'       => 'Pembayaran terverifikasi',
    'ditolak'             => 'Pembayaran ditolak',
];
$labelPeriode = ($dari !== '' || $sampai !== '')
    ? ($dari !== '' ? format_tanggal($dari) : 'Awal') . ' s.d. ' . ($sampai !== '' ? format_tanggal($sampai) : 'Sekarang')
    : 'Semua periode';

render_admin_header('Laporan', 'laporan');
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4 no-print">
  <div>
    <h1 class="h3 mb-1">Laporan pemesanan &amp; transaksi</h1>
    <p class="text-secondary mb-0">Rekap berdasarkan tanggal pemesanan dibuat. Total transaksi menghitung pembayaran terverifikasi.</p>
  </div>
  <button type="button" class="btn btn-primary" onclick="window.print()">Cetak laporan</button>
</div>

<div class="d-none d-print-block mb-4 pb-3 border-bottom">
  <h1 class="h4 mb-1">UNIDA Transport &amp; Travel &mdash; Laporan Pemesanan &amp; Transaksi</h1>
  <div class="small text-secondary">
    Periode: <?= e($labelPeriode) ?>
    <?php if ($jenis !== ''): ?> &middot; Jenis: <?= $jenis === 'travel' ? 'Travel' : 'Rental' ?><?php endif; ?>
    <?php if ($status !== ''): ?> &middot; Status: <?= e(label_pemesanan($status)) ?><?php endif; ?>
    <?php if ($bayar !== ''): ?> &middot; Bayar: <?= e($labelBayarMap[$bayar] ?? $bayar) ?><?php endif; ?>
    &middot; Dicetak: <?= e(format_tanggal(date('Y-m-d'))) ?>
  </div>
</div>

<form method="get" class="card-neo mb-4 no-print">
  <div class="row g-2 align-items-end">
    <div class="col-md-2">
      <label for="dari" class="form-label">Dari</label>
      <input type="date" id="dari" name="dari" class="form-control" value="<?= e($dari) ?>">
    </div>
    <div class="col-md-2">
      <label for="sampai" class="form-label">Sampai</label>
      <input type="date" id="sampai" name="sampai" class="form-control" value="<?= e($sampai) ?>">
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
        <option value="belum_dibayar" <?= $bayar === 'belum_dibayar' ? 'selected' : '' ?>>Belum dibayar</option>
        <option value="menunggu_verifikasi" <?= $bayar === 'menunggu_verifikasi' ? 'selected' : '' ?>>Menunggu verifikasi</option>
        <option value="terverifikasi" <?= $bayar === 'terverifikasi' ? 'selected' : '' ?>>Pembayaran terverifikasi</option>
        <option value="ditolak" <?= $bayar === 'ditolak' ? 'selected' : '' ?>>Pembayaran ditolak</option>
      </select>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button type="submit" class="btn btn-primary btn-sm">Tampilkan</button>
    <a href="<?= BASE_URL ?>/admin/laporan.php" class="btn btn-secondary btn-sm">Bulan ini</a>
    <a href="<?= BASE_URL ?>/admin/laporan.php?dari=&amp;sampai=" class="btn btn-secondary btn-sm">Semua tanggal</a>
  </div>
</form>

<?php if ($errorFilter !== ''): ?>
  <div class="alert alert-danger border-2 border-dark" role="alert">
    <?= e($errorFilter) ?>
  </div>
<?php else: ?>
  <div class="row g-3 mb-4">
    <div class="col-6 col-lg-3">
      <div class="card-neo h-100">
        <div class="small text-secondary mb-1">Jumlah pesanan</div>
        <div class="fs-2 fw-bold angka"><?= $jumlahPesanan ?></div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card-neo h-100">
        <div class="small text-secondary mb-1">Selesai</div>
        <div class="fs-2 fw-bold angka"><?= $jumlahSelesai ?></div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card-neo h-100">
        <div class="small text-secondary mb-1">Dibatalkan</div>
        <div class="fs-2 fw-bold angka"><?= $jumlahDibatalkan ?></div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card-neo h-100">
        <div class="small text-secondary mb-1">Total transaksi</div>
        <div class="fs-4 fw-bold angka"><?= rupiah($totalTransaksi) ?></div>
        <div class="small text-secondary">Terverifikasi</div>
      </div>
    </div>
  </div>

  <?php if (empty($daftar)): ?>
    <div class="card-neo text-secondary">Tidak ada data pemesanan pada periode dan filter yang dipilih.</div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Tanggal pesan</th>
            <th>Kode</th>
            <th>Pelanggan</th>
            <th>Layanan</th>
            <th>Tanggal layanan</th>
            <th>Status</th>
            <th>Bayar</th>
            <th class="text-end">Total</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftar as $row): ?>
            <?php
              $kode = $row['kode'] ?: sprintf('%s-%04d', $row['jenis'] === 'travel' ? 'TRV' : 'RNT', $row['id']);
              if ($row['jenis'] === 'travel') {
                  $layanan = 'Travel: ' . ($row['nama_rute'] ?? '-');
                  $tglLayanan = format_tanggal($row['tgl_mulai']);
              } else {
                  $layanan = 'Rental: ' . ($row['nama_kendaraan'] ?? '-');
                  $tglLayanan = format_tanggal($row['tgl_mulai'])
                      . ($row['tgl_mulai'] !== $row['tgl_selesai'] ? ' s.d. ' . format_tanggal($row['tgl_selesai']) : '');
              }
            ?>
            <tr>
              <td><?= e(format_tanggal($row['created_at'])) ?></td>
              <td class="fw-semibold angka"><?= e($kode) ?></td>
              <td><?= e($row['nama_pemesan']) ?></td>
              <td><?= e($layanan) ?></td>
              <td><?= e($tglLayanan) ?></td>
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
              <td class="text-end fw-semibold angka"><?= rupiah($row['total_biaya']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php render_admin_footer(); ?>
