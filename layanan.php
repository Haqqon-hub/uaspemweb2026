<?php
require __DIR__ . '/includes/init.php';

$pageTitle = 'Layanan';
$activeMenu = 'layanan';

$tab = ($_GET['tab'] ?? 'travel') === 'rental' ? 'rental' : 'travel';

// Ambil semua rute travel aktif beserta daftar jam keberangkatan aktifnya
$daftarTravel = $pdo->query(
    "SELECT r.id, r.nama, r.titik_berangkat, r.tujuan, r.tarif, r.kapasitas, r.keterangan,
            GROUP_CONCAT(TIME_FORMAT(j.jam_berangkat, '%H.%i') ORDER BY j.jam_berangkat SEPARATOR ', ') AS daftar_jam
       FROM rute_travel r
       LEFT JOIN jadwal_travel j ON j.rute_id = r.id AND j.is_aktif = 1
      WHERE r.is_aktif = 1
      GROUP BY r.id
      ORDER BY r.id ASC"
)->fetchAll();

// Ambil semua kendaraan aktif (yang tersedia ditampilkan lebih dulu)
$daftarRental = $pdo->query(
    "SELECT id, nama, jenis, kapasitas, fasilitas, tarif_per_hari, info_durasi, foto, status
       FROM kendaraan
      WHERE is_aktif = 1
      ORDER BY (status = 'tersedia') DESC, nama ASC"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="container">
  <div class="mb-4">
    <h1 class="h2 mb-1">Layanan transportasi</h1>
    <p class="text-secondary mb-0">Pilih layanan travel reguler atau rental kendaraan sesuai kebutuhanmu.</p>
  </div>

  <!-- Tab Travel / Rental -->
  <div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Pilih jenis layanan">
    <a href="<?= BASE_URL ?>/layanan.php?tab=travel"
       class="btn <?= $tab === 'travel' ? 'btn-primary' : 'btn-secondary' ?>"
       role="tab" aria-selected="<?= $tab === 'travel' ? 'true' : 'false' ?>">
      <i class="bi bi-signpost-split me-1"></i>Layanan Travel (<?= count($daftarTravel) ?>)
    </a>
    <a href="<?= BASE_URL ?>/layanan.php?tab=rental"
       class="btn <?= $tab === 'rental' ? 'btn-primary' : 'btn-secondary' ?>"
       role="tab" aria-selected="<?= $tab === 'rental' ? 'true' : 'false' ?>">
      <i class="bi bi-car-front me-1"></i>Rental Kendaraan (<?= count($daftarRental) ?>)
    </a>
  </div>

  <?php if ($tab === 'travel'): ?>
    <!-- Daftar Rute Travel -->
    <?php if (empty($daftarTravel)): ?>
      <div class="card-neo text-center py-5">
        <p class="mb-0 text-secondary">Belum ada rute travel yang aktif saat ini.</p>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($daftarTravel as $r): ?>
          <div class="col-md-6">
            <div class="card-neo h-100 d-flex flex-column">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <h2 class="h5 mb-0"><?= e($r['nama']) ?></h2>
                <span class="badge-status badge-ok">Tersedia</span>
              </div>

              <div class="small text-secondary mb-2">
                <i class="bi bi-geo-alt me-1"></i>
                <?= e($r['titik_berangkat']) ?> &rarr; <?= e($r['tujuan']) ?>
              </div>

              <div class="small mb-2">
                <span class="fw-semibold">Jadwal berangkat:</span>
                <?= $r['daftar_jam'] ? e($r['daftar_jam']) : '<span class="text-secondary">Belum ada jadwal aktif</span>' ?>
              </div>

              <div class="small text-secondary mb-3">
                <i class="bi bi-people me-1"></i>Kapasitas <?= (int) $r['kapasitas'] ?> kursi
              </div>

              <?php if (!empty($r['keterangan'])): ?>
                <p class="small text-secondary mb-3"><?= e($r['keterangan']) ?></p>
              <?php endif; ?>

              <div class="mt-auto d-flex justify-content-between align-items-center pt-3 border-top">
                <div>
                  <div class="fw-bold fs-5 angka"><?= rupiah($r['tarif']) ?></div>
                  <div class="small text-secondary">per orang</div>
                </div>
                <a href="<?= BASE_URL ?>/travel-detail.php?id=<?= (int) $r['id'] ?>" class="btn btn-secondary">
                  Lihat detail
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  <?php else: ?>
    <!-- Daftar Armada Rental -->
    <?php if (empty($daftarRental)): ?>
      <div class="card-neo text-center py-5">
        <p class="mb-0 text-secondary">Belum ada kendaraan rental yang aktif saat ini.</p>
      </div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($daftarRental as $k): ?>
          <?php
            $tersedia = $k['status'] === 'tersedia';
            $adaFoto = !empty($k['foto']) && file_exists(__DIR__ . '/uploads/kendaraan/' . $k['foto']);
          ?>
          <div class="col-md-6 col-lg-4">
            <div class="card-neo h-100 d-flex flex-column">
              <?php if ($adaFoto): ?>
                <img src="<?= BASE_URL ?>/uploads/kendaraan/<?= e($k['foto']) ?>"
                     alt="<?= e($k['nama']) ?>"
                     class="w-100 rounded-1 border border-2 border-dark mb-3"
                     style="height: 180px; object-fit: cover;">
              <?php else: ?>
                <div class="w-100 rounded-1 border border-2 border-dark mb-3 d-flex flex-column align-items-center justify-content-center text-secondary"
                     style="height: 180px; background: var(--u-bg);">
                  <i class="bi bi-car-front fs-1"></i>
                  <span class="small">Foto armada (ilustrasi)</span>
                </div>
              <?php endif; ?>

              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <h2 class="h5 mb-0"><?= e($k['nama']) ?></h2>
                <span class="badge-status <?= $tersedia ? 'badge-ok' : 'badge-no' ?>">
                  <?= $tersedia ? 'Tersedia' : 'Tidak tersedia' ?>
                </span>
              </div>

              <div class="small text-secondary mb-2">
                <i class="bi bi-tag me-1"></i><?= e($k['jenis']) ?> &middot;
                <i class="bi bi-people ms-1 me-1"></i><?= (int) $k['kapasitas'] ?> penumpang
              </div>

              <?php if (!empty($k['fasilitas'])): ?>
                <p class="small text-secondary mb-3"><?= e($k['fasilitas']) ?></p>
              <?php endif; ?>

              <div class="mt-auto d-flex justify-content-between align-items-center pt-3 border-top">
                <div>
                  <div class="fw-bold fs-5 angka"><?= rupiah($k['tarif_per_hari']) ?></div>
                  <div class="small text-secondary">per hari</div>
                </div>
                <a href="<?= BASE_URL ?>/rental-detail.php?id=<?= (int) $k['id'] ?>" class="btn btn-secondary">
                  Lihat detail
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>