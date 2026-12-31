<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$pageTitle = 'Beranda pelanggan';
$activeMenu = 'beranda';

$userId = (int) $_SESSION['user']['id'];
$namaUser = (string) ($_SESSION['user']['nama'] ?? 'Pelanggan');
$flash = function_exists('flash_get') ? flash_get() : null;

// Format tanggal Indonesia (pakai helper fondasi jika tersedia)
if (!function_exists('tgl_indo_beranda')) {
    function tgl_indo_beranda(?string $tgl): string {
        if (!$tgl) {
            return '-';
        }
        if (function_exists('format_tanggal')) {
            return format_tanggal($tgl);
        }
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                  'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $d = new DateTime($tgl);
        return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
    }
}

// Ringkasan jumlah pesanan milik pelanggan ini
$qRingkasan = $pdo->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status_pemesanan = 'menunggu_konfirmasi'), 0) AS menunggu,
        COALESCE(SUM(status_pemesanan = 'dikonfirmasi' AND status_pembayaran IN ('belum_dibayar', 'ditolak')), 0) AS perlu_bayar,
        COALESCE(SUM(status_pemesanan = 'selesai'), 0) AS selesai
       FROM pemesanan
      WHERE user_id = ?"
);
$qRingkasan->execute([$userId]);
$ringkasan = $qRingkasan->fetch() ?: ['total' => 0, 'menunggu' => 0, 'perlu_bayar' => 0, 'selesai' => 0];

// 5 pesanan terbaru milik pelanggan ini
$qTerbaru = $pdo->prepare(
    "SELECT p.id, p.kode, p.jenis, p.tgl_mulai, p.tgl_selesai, p.total_biaya,
            p.status_pemesanan, p.status_pembayaran,
            r.nama AS nama_rute, j.jam_berangkat, k.nama AS nama_kendaraan
       FROM pemesanan p
       LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
       LEFT JOIN rute_travel r ON r.id = j.rute_id
       LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
      WHERE p.user_id = ?
      ORDER BY p.created_at DESC, p.id DESC
      LIMIT 5"
);
$qTerbaru->execute([$userId]);
$pesananTerbaru = $qTerbaru->fetchAll();

$clsPemesanan = fn(string $s): string => function_exists('badge_pemesanan')
    ? badge_pemesanan($s)
    : (['menunggu_konfirmasi' => 'badge-wait', 'dikonfirmasi' => 'badge-ok', 'selesai' => 'badge-ok', 'dibatalkan' => 'badge-no'][$s] ?? 'badge-plain');

$clsPembayaran = fn(string $b): string => function_exists('badge_pembayaran')
    ? badge_pembayaran($b)
    : (['menunggu_verifikasi' => 'badge-wait', 'terverifikasi' => 'badge-ok', 'ditolak' => 'badge-no'][$b] ?? 'badge-plain');

require __DIR__ . '/../includes/header.php';
?>

<div class="container">
  <?php if ($flash): ?>
    <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark mb-4" role="alert">
      <?= e($flash['pesan']) ?>
    </div>
  <?php endif; ?>

  <!-- Sapaan & aksi utama -->
  <section class="card-neo mb-4 p-4">
    <div class="row align-items-center g-3">
      <div class="col-lg-8">
        <span class="badge-status badge-ok mb-2">Akun Pelanggan</span>
        <h1 class="h2 mb-2">Selamat datang, <?= e($namaUser) ?></h1>
        <p class="text-secondary mb-0">
          Kelola pemesanan travel dan rental kendaraan kampus, pantau status konfirmasi Admin,
          serta akses invoice langsung dari sini.
        </p>
      </div>
      <div class="col-lg-4 d-flex flex-wrap gap-2 justify-content-lg-end">
        <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-primary">
          <i class="bi bi-plus-circle me-1"></i>Pesan layanan
        </a>
        <a href="<?= BASE_URL ?>/pelanggan/pesanan.php" class="btn btn-secondary">
          Pesanan Saya
        </a>
      </div>
    </div>
  </section>

  <!-- Ringkasan status pesanan -->
  <section class="mb-4" aria-label="Ringkasan pemesanan">
    <div class="row g-3">
      <div class="col-6 col-lg-3">
        <div class="card-neo h-100">
          <div class="small text-secondary mb-1">Total pesanan</div>
          <div class="fs-2 fw-bold angka"><?= (int) $ringkasan['total'] ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="card-neo h-100">
          <div class="small text-secondary mb-1">Menunggu konfirmasi</div>
          <div class="fs-2 fw-bold angka"><?= (int) $ringkasan['menunggu'] ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="card-neo h-100">
          <div class="small text-secondary mb-1">Perlu pembayaran</div>
          <div class="fs-2 fw-bold angka"><?= (int) $ringkasan['perlu_bayar'] ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="card-neo h-100">
          <div class="small text-secondary mb-1">Selesai</div>
          <div class="fs-2 fw-bold angka"><?= (int) $ringkasan['selesai'] ?></div>
        </div>
      </div>
    </div>
  </section>

  <!-- Akses cepat layanan -->
  <section class="mb-4">
    <div class="row g-3">
      <div class="col-md-4">
        <div class="card-neo h-100 d-flex flex-column">
          <h2 class="h5 mb-1"><i class="bi bi-signpost-split me-1"></i>Layanan travel</h2>
          <p class="small text-secondary mb-3">Lihat rute keberangkatan, jadwal, dan kapasitas kursi yang tersedia.</p>
          <a href="<?= BASE_URL ?>/layanan.php?tab=travel" class="btn btn-secondary btn-sm mt-auto align-self-start">
            Pilih rute travel
          </a>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card-neo h-100 d-flex flex-column">
          <h2 class="h5 mb-1"><i class="bi bi-car-front me-1"></i>Rental kendaraan</h2>
          <p class="small text-secondary mb-3">Sewa armada kampus sesuai tanggal dan keperluan perjalananmu.</p>
          <a href="<?= BASE_URL ?>/layanan.php?tab=rental" class="btn btn-secondary btn-sm mt-auto align-self-start">
            Pilih kendaraan
          </a>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card-neo h-100 d-flex flex-column">
          <h2 class="h5 mb-1"><i class="bi bi-person-gear me-1"></i>Profil akun</h2>
          <p class="small text-secondary mb-3">Perbarui nama, nomor telepon, atau kata sandi akun pelangganmu.</p>
          <a href="<?= BASE_URL ?>/pelanggan/profil.php" class="btn btn-secondary btn-sm mt-auto align-self-start">
            Buka profil
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- Pesanan terbaru -->
  <section>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="h4 mb-0">Pesanan terbaru</h2>
      <a href="<?= BASE_URL ?>/pelanggan/pesanan.php" class="fw-semibold text-decoration-none">
        Lihat semua pesanan <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <?php if (empty($pesananTerbaru)): ?>
      <div class="card-neo text-center py-4">
        <p class="text-secondary mb-3">Belum ada pemesanan. Pilih layanan untuk membuat pesanan pertama.</p>
        <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-secondary">Lihat layanan</a>
      </div>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Kode</th>
              <th>Layanan</th>
              <th>Tanggal</th>
              <th>Total</th>
              <th>Status</th>
              <th>Pembayaran</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($pesananTerbaru as $p): ?>
              <?php
                $namaLayanan = $p['jenis'] === 'travel'
                    ? ($p['nama_rute'] ?: 'Travel') . ($p['jam_berangkat'] ? ' (' . str_replace(':', '.', substr($p['jam_berangkat'], 0, 5)) . ')' : '')
                    : ($p['nama_kendaraan'] ?: 'Rental kendaraan');
                $tglTampil = $p['tgl_mulai'] === $p['tgl_selesai']
                    ? tgl_indo_beranda($p['tgl_mulai'])
                    : tgl_indo_beranda($p['tgl_mulai']) . ' s.d. ' . tgl_indo_beranda($p['tgl_selesai']);
              ?>
              <tr>
                <td class="fw-semibold angka"><?= e($p['kode'] ?: '#' . $p['id']) ?></td>
                <td>
                  <div class="fw-semibold"><?= e($namaLayanan) ?></div>
                  <div class="small text-secondary"><?= $p['jenis'] === 'travel' ? 'Travel' : 'Rental' ?></div>
                </td>
                <td class="angka"><?= e($tglTampil) ?></td>
                <td class="fw-semibold angka"><?= rupiah($p['total_biaya']) ?></td>
                <td>
                  <span class="badge-status <?= e($clsPemesanan($p['status_pemesanan'])) ?>">
                    <?= e(label_pemesanan($p['status_pemesanan'])) ?>
                  </span>
                </td>
                <td>
                  <span class="badge-status <?= e($clsPembayaran($p['status_pembayaran'])) ?>">
                    <?= e(label_pembayaran($p['status_pembayaran'], $p['status_pemesanan'])) ?>
                  </span>
                </td>
                <td>
                  <a href="<?= BASE_URL ?>/pelanggan/pesanan-detail.php?id=<?= (int) $p['id'] ?>" class="btn btn-secondary btn-sm">
                    Detail
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>