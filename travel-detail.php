<?php
require __DIR__ . '/includes/init.php';

$pageTitle = 'Detail travel';
$activeMenu = 'layanan';

$q = $pdo->prepare('SELECT * FROM rute_travel WHERE id = ? AND is_aktif = 1');
$q->execute([(int) ($_GET['id'] ?? 0)]);
$rute = $q->fetch();

if (!$rute) {
    http_response_code(404);
    require __DIR__ . '/includes/header.php';
    echo '<div class="container"><div class="card-neo">Rute travel tidak ditemukan. '
       . '<a href="' . BASE_URL . '/layanan.php?tab=travel">Kembali ke layanan</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$q = $pdo->prepare(
    'SELECT jam_berangkat FROM jadwal_travel
      WHERE rute_id = ? AND is_aktif = 1 ORDER BY jam_berangkat'
);
$q->execute([$rute['id']]);
$jadwal = $q->fetchAll();

$user = $_SESSION['user'] ?? null;
$urlPesan = BASE_URL . '/pelanggan/pesan-travel.php?rute=' . (int) $rute['id'];

require __DIR__ . '/includes/header.php';
?>

<div class="container">
  <nav class="small mb-3" aria-label="Navigasi halaman">
    <a href="<?= BASE_URL ?>/layanan.php?tab=travel">Layanan</a> / Travel / <?= e($rute['nama']) ?>
  </nav>

  <div class="row g-4">
    <div class="col-lg-8">
      <div class="card-neo">
        <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
          <h1 class="h3 mb-0"><?= e($rute['nama']) ?></h1>
          <span class="badge-status badge-ok">Tersedia</span>
        </div>

        <dl class="row mb-0">
          <dt class="col-sm-4">Titik berangkat</dt>
          <dd class="col-sm-8"><?= e($rute['titik_berangkat']) ?></dd>
          <dt class="col-sm-4">Tujuan</dt>
          <dd class="col-sm-8"><?= e($rute['tujuan']) ?></dd>
          <dt class="col-sm-4">Kapasitas</dt>
          <dd class="col-sm-8"><?= (int) $rute['kapasitas'] ?> kursi per jadwal</dd>
          <dt class="col-sm-4">Tarif</dt>
          <dd class="col-sm-8 fw-bold angka"><?= rupiah($rute['tarif']) ?> <span class="fw-normal text-secondary">per orang</span></dd>
          <?php if (!empty($rute['keterangan'])): ?>
            <dt class="col-sm-4">Keterangan</dt>
            <dd class="col-sm-8"><?= e($rute['keterangan']) ?></dd>
          <?php endif; ?>
        </dl>
      </div>

      <div class="card-neo mt-4">
        <h2 class="h5 mb-3">Jadwal keberangkatan</h2>
        <?php if (empty($jadwal)): ?>
          <p class="text-secondary mb-0">Belum ada jadwal aktif untuk rute ini.</p>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-2">
            <?php foreach ($jadwal as $j): ?>
              <span class="badge-status badge-plain fs-6 angka">
                <i class="bi bi-clock me-1"></i><?= e(str_replace(':', '.', substr($j['jam_berangkat'], 0, 5))) ?>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card-neo">
        <h2 class="h5 mb-3">Pesan perjalanan</h2>
        <p class="small text-secondary">Pilih tanggal, jadwal, dan jumlah penumpang pada langkah berikutnya.</p>

        <?php if (empty($jadwal)): ?>
          <button class="btn btn-primary w-100" disabled>Pesan travel</button>
        <?php elseif (!$user): ?>
          <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-primary w-100">Masuk untuk memesan</a>
          <p class="small text-secondary mt-2 mb-0">Belum punya akun? <a href="<?= BASE_URL ?>/auth/register.php">Daftar di sini</a>.</p>
        <?php elseif ($user['role'] === 'pelanggan'): ?>
          <a href="<?= e($urlPesan) ?>" class="btn btn-primary w-100">Pesan travel</a>
        <?php else: ?>
          <p class="small text-secondary mb-0">Akun Admin tidak dapat membuat pemesanan.</p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>