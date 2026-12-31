<?php
require __DIR__ . '/includes/init.php';

$pageTitle = 'Detail rental';
$activeMenu = 'layanan';

$q = $pdo->prepare('SELECT * FROM kendaraan WHERE id = ? AND is_aktif = 1');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$k = $q->fetch();

if (!$k) {
    http_response_code(404);
    require __DIR__ . '/includes/header.php';
    echo '<div class="container"><div class="card-neo">Kendaraan tidak ditemukan. '
       . '<a href="' . BASE_URL . '/layanan.php?tab=rental">Kembali ke layanan</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

// Tanggal yang sudah terisi (pesanan dikonfirmasi, belum lewat)
$q = $pdo->prepare(
    "SELECT tgl_mulai, tgl_selesai FROM pemesanan
      WHERE kendaraan_id = ? AND status_pemesanan = 'dikonfirmasi' AND tgl_selesai >= CURDATE()
      ORDER BY tgl_mulai"
);
$q->execute([$k['id']]);
$terisi = $q->fetchAll();

function tgl_indo(string $tgl): string {
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
              'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $d = new DateTime($tgl);
    return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
}

$tersedia = $k['status'] === 'tersedia';
$adaFoto = !empty($k['foto']) && file_exists(__DIR__ . '/uploads/kendaraan/' . $k['foto']);
$user = $_SESSION['user'] ?? null;
$urlPesan = BASE_URL . '/pelanggan/pesan-rental.php?kendaraan=' . (int) $k['id'];

require __DIR__ . '/includes/header.php';
?>

<div class="container">
  <nav class="small mb-3" aria-label="Navigasi halaman">
    <a href="<?= BASE_URL ?>/layanan.php?tab=rental">Layanan</a> / Rental / <?= e($k['nama']) ?>
  </nav>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card-neo">
        <?php if ($adaFoto): ?>
          <img src="<?= BASE_URL ?>/uploads/kendaraan/<?= e($k['foto']) ?>" alt="<?= e($k['nama']) ?>"
               class="w-100 rounded-1 border border-2 border-dark mb-3" style="max-height:320px;object-fit:cover;">
        <?php else: ?>
          <div class="w-100 rounded-1 border border-2 border-dark mb-3 d-flex flex-column align-items-center justify-content-center text-secondary"
               style="height:240px;background:var(--u-bg);">
            <i class="bi bi-car-front display-4"></i>
            <span class="small">Foto armada (ilustrasi)</span>
          </div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
          <h1 class="h3 mb-0"><?= e($k['nama']) ?></h1>
          <span class="badge-status <?= $tersedia ? 'badge-ok' : 'badge-no' ?>">
            <?= $tersedia ? 'Tersedia' : 'Tidak tersedia' ?>
          </span>
        </div>

        <dl class="row mb-0">
          <dt class="col-sm-4">Jenis</dt>
          <dd class="col-sm-8"><?= e($k['jenis']) ?></dd>
          <dt class="col-sm-4">Kapasitas</dt>
          <dd class="col-sm-8"><?= (int) $k['kapasitas'] ?> penumpang</dd>
          <?php if (!empty($k['fasilitas'])): ?>
            <dt class="col-sm-4">Fasilitas</dt>
            <dd class="col-sm-8"><?= e($k['fasilitas']) ?></dd>
          <?php endif; ?>
          <?php if (!empty($k['info_durasi'])): ?>
            <dt class="col-sm-4">Info durasi</dt>
            <dd class="col-sm-8"><?= e($k['info_durasi']) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4">Tarif</dt>
          <dd class="col-sm-8 fw-bold angka"><?= rupiah($k['tarif_per_hari']) ?> <span class="fw-normal text-secondary">per hari</span></dd>
        </dl>
      </div>

      <div class="card-neo mt-4">
        <h2 class="h5 mb-3">Tanggal yang sudah terisi</h2>
        <?php if (empty($terisi)): ?>
          <p class="text-secondary mb-0">Belum ada tanggal yang terisi. Kendaraan siap dipesan.</p>
        <?php else: ?>
          <ul class="mb-0">
            <?php foreach ($terisi as $t): ?>
              <li class="angka">
                <?= e(tgl_indo($t['tgl_mulai'])) ?>
                <?= $t['tgl_mulai'] !== $t['tgl_selesai'] ? ' s.d. ' . e(tgl_indo($t['tgl_selesai'])) : '' ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card-neo">
        <h2 class="h5 mb-3">Sewa kendaraan</h2>
        <p class="small text-secondary">Tarif dihitung per hari, tanggal mulai dan kembali sama-sama dihitung.</p>

        <?php if (!$tersedia): ?>
          <button class="btn btn-primary w-100" disabled>Sewa kendaraan</button>
          <p class="small text-secondary mt-2 mb-0">Kendaraan ini sedang tidak tersedia.</p>
        <?php elseif (!$user): ?>
          <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-primary w-100">Masuk untuk menyewa</a>
          <p class="small text-secondary mt-2 mb-0">Belum punya akun? <a href="<?= BASE_URL ?>/auth/register.php">Daftar di sini</a>.</p>
        <?php elseif ($user['role'] === 'pelanggan'): ?>
          <a href="<?= e($urlPesan) ?>" class="btn btn-primary w-100">Sewa kendaraan</a>
        <?php else: ?>
          <p class="small text-secondary mb-0">Akun Admin tidak dapat membuat pemesanan.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>