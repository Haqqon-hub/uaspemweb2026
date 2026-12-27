<?php
require __DIR__ . '/includes/init.php';

$pageTitle = 'Beranda';
$activeMenu = 'beranda';

// Ambil 3 rute travel aktif untuk cuplikan di beranda
$ruteContoh = $pdo->query(
    "SELECT id, nama, titik_berangkat, tujuan, tarif, kapasitas
       FROM rute_travel
      WHERE is_aktif = 1
      ORDER BY id ASC
      LIMIT 3"
)->fetchAll();

// Ambil 3 kendaraan aktif untuk cuplikan di beranda
$armadaContoh = $pdo->query(
    "SELECT id, nama, jenis, kapasitas, tarif_per_hari, status
       FROM kendaraan
      WHERE is_aktif = 1
      ORDER BY (status = 'tersedia') DESC, id ASC
      LIMIT 3"
)->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<div class="container">
  <!-- Hero -->
  <section class="card-neo mb-4 p-4 p-md-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-8">
        <span class="badge-status badge-ok mb-3">Khusus Civitas Akademika UNIDA Gontor</span>
        <h1 class="display-6 mb-3">Pemesanan travel dan rental kendaraan kampus dalam satu tempat</h1>
        <p class="text-secondary mb-4">
          Pesan jadwal travel antarkampus maupun sewa kendaraan untuk kegiatan akademik, dinas,
          atau keperluan pribadi dengan alur transparan dan pembayaran manual terverifikasi Admin.
        </p>
        <div class="d-flex flex-wrap gap-2">
          <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-primary">
            <i class="bi bi-compass me-1"></i>Lihat layanan
          </a>
          <?php if (empty($_SESSION['user'])): ?>
            <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-secondary">Daftar akun</a>
          <?php elseif ($_SESSION['user']['role'] === 'pelanggan'): ?>
            <a href="<?= BASE_URL ?>/pelanggan/pesanan.php" class="btn btn-secondary">Pesanan Saya</a>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="p-3 rounded-2 border border-2 border-dark" style="background: var(--u-bg);">
          <div class="fw-bold mb-2"><i class="bi bi-info-circle me-1"></i>Layanan tersedia</div>
          <ul class="list-unstyled small mb-0 d-grid gap-2">
            <li><i class="bi bi-check2-square me-1"></i><strong>Travel reguler:</strong> pilih rute, tanggal, jadwal, dan jumlah kursi.</li>
            <li><i class="bi bi-check2-square me-1"></i><strong>Rental kendaraan:</strong> pilih armada, tanggal mulai dan kembali.</li>
            <li><i class="bi bi-check2-square me-1"></i><strong>Invoice resmi:</strong> dapat dicetak langsung setelah pesanan dikonfirmasi.</li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- Panduan Pemesanan -->
  <section class="mb-5">
    <h2 class="h4 mb-3">Cara memesan layanan</h2>
    <div class="row g-3">
      <div class="col-md-6 col-lg-3">
        <div class="card-neo h-100">
          <span class="badge-status badge-ok mb-2">Langkah 1</span>
          <h3 class="h6 mb-1">Pilih layanan</h3>
          <p class="small text-secondary mb-0">Buka halaman Layanan untuk melihat rute travel atau daftar armada rental.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-neo h-100">
          <span class="badge-status badge-ok mb-2">Langkah 2</span>
          <h3 class="h6 mb-1">Isi formulir &amp; kirim</h3>
          <p class="small text-secondary mb-0">Masuk ke akun pelanggan, lengkapi data pesanan, cek ringkasan biaya, lalu kirim.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-neo h-100">
          <span class="badge-status badge-wait mb-2">Langkah 3</span>
          <h3 class="h6 mb-1">Konfirmasi &amp; bayar</h3>
          <p class="small text-secondary mb-0">Setelah Admin mengonfirmasi pesanan, lakukan pembayaran manual dan kirim konfirmasi bayar.</p>
        </div>
      </div>
      <div class="col-md-6 col-lg-3">
        <div class="card-neo h-100">
          <span class="badge-status badge-ok mb-2">Langkah 4</span>
          <h3 class="h6 mb-1">Verifikasi &amp; invoice</h3>
          <p class="small text-secondary mb-0">Admin memverifikasi pembayaran, lalu kamu bisa mencetak invoice dan menggunakan layanan.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- Cuplikan Rute Travel -->
  <section class="mb-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="h4 mb-0">Rute travel populer</h2>
      <a href="<?= BASE_URL ?>/layanan.php?tab=travel" class="fw-semibold text-decoration-none">
        Semua rute travel <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <?php if (empty($ruteContoh)): ?>
      <div class="card-neo text-secondary">Belum ada rute travel yang tersedia saat ini.</div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($ruteContoh as $r): ?>
          <div class="col-md-4">
            <div class="card-neo h-100 d-flex flex-column">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <h3 class="h5 mb-0"><?= e($r['nama']) ?></h3>
                <span class="badge-status badge-ok">Aktif</span>
              </div>
              <p class="small text-secondary mb-2">
                <i class="bi bi-geo-alt me-1"></i><?= e($r['titik_berangkat']) ?> &rarr; <?= e($r['tujuan']) ?>
              </p>
              <div class="small text-secondary mb-3">
                <i class="bi bi-people me-1"></i>Kapasitas <?= (int) $r['kapasitas'] ?> kursi
              </div>
              <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                <div>
                  <div class="fw-bold angka"><?= rupiah($r['tarif']) ?></div>
                  <div class="small text-secondary">per orang</div>
                </div>
                <a href="<?= BASE_URL ?>/travel-detail.php?id=<?= (int) $r['id'] ?>" class="btn btn-secondary btn-sm">
                  Lihat detail
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Cuplikan Armada Rental -->
  <section class="mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="h4 mb-0">Armada rental kendaraan</h2>
      <a href="<?= BASE_URL ?>/layanan.php?tab=rental" class="fw-semibold text-decoration-none">
        Semua armada rental <i class="bi bi-arrow-right"></i>
      </a>
    </div>

    <?php if (empty($armadaContoh)): ?>
      <div class="card-neo text-secondary">Belum ada kendaraan rental yang tersedia saat ini.</div>
    <?php else: ?>
      <div class="row g-3">
        <?php foreach ($armadaContoh as $k): ?>
          <?php $tersedia = $k['status'] === 'tersedia'; ?>
          <div class="col-md-4">
            <div class="card-neo h-100 d-flex flex-column">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                <h3 class="h5 mb-0"><?= e($k['nama']) ?></h3>
                <span class="badge-status <?= $tersedia ? 'badge-ok' : 'badge-no' ?>">
                  <?= $tersedia ? 'Tersedia' : 'Tidak tersedia' ?>
                </span>
              </div>
              <div class="small text-secondary mb-3">
                <i class="bi bi-car-front me-1"></i><?= e($k['jenis']) ?> &middot;
                <i class="bi bi-people ms-1 me-1"></i><?= (int) $k['kapasitas'] ?> penumpang
              </div>
              <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                <div>
                  <div class="fw-bold angka"><?= rupiah($k['tarif_per_hari']) ?></div>
                  <div class="small text-secondary">per hari</div>
                </div>
                <a href="<?= BASE_URL ?>/rental-detail.php?id=<?= (int) $k['id'] ?>" class="btn btn-secondary btn-sm">
                  Lihat detail
                </a>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <p class="small text-secondary mt-3 mb-0">
      Catatan: Rute, jadwal, dan tarif yang ditampilkan merupakan data contoh pengembangan dan dapat disesuaikan oleh pengelola.
    </p>
  </section>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>