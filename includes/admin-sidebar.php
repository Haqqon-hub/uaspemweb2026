<?php
// includes/admin-sidebar.php
// Partial sidebar untuk halaman Admin, dipanggil oleh render_admin_header() di includes/functions.php.
$aktif = $activeMenu ?? ($adminMenu ?? '');
$namaAdmin = $_SESSION['user']['nama'] ?? 'Admin';

$menus = [
    'dashboard' => ['Dashboard', '/admin/index.php', 'bi-speedometer2'],
    'pemesanan' => ['Pemesanan', '/admin/pemesanan.php', 'bi-receipt'],
    'layanan'   => ['Layanan & Armada', '/admin/layanan.php', 'bi-bus-front'],
    'pelanggan' => ['Pelanggan', '/admin/pelanggan.php', 'bi-people'],
    'laporan'   => ['Laporan', '/admin/laporan.php', 'bi-file-earmark-bar-graph'],
];
?>
<aside class="sidebar p-3 d-flex flex-column no-print" aria-label="Menu Admin">
  <div class="mb-4 pb-3 border-bottom">
    <a href="<?= BASE_URL ?>/admin/index.php" class="text-decoration-none text-dark d-flex align-items-center gap-2">
      <?php if (file_exists(__DIR__ . '/../assets/img/logo-unida.png')): ?>
        <img src="<?= BASE_URL ?>/assets/img/logo-unida.png" alt="Logo UNIDA" height="28">
      <?php else: ?>
        <i class="bi bi-bus-front-fill fs-5"></i>
      <?php endif; ?>
      <span class="fw-bold">UNIDA Transport</span>
    </a>
    <div class="small text-secondary mt-1">Panel Admin &middot; <?= e($namaAdmin) ?></div>
  </div>

  <nav class="flex-grow-1 d-flex flex-column gap-1">
    <?php foreach ($menus as $key => [$label, $url, $ikon]): ?>
      <?php $isAktif = $aktif === $key; ?>
      <a href="<?= BASE_URL . $url ?>"
         class="d-flex align-items-center gap-2 px-3 py-2 rounded-1 fw-semibold text-dark text-decoration-none <?= $isAktif ? 'active' : '' ?>"
         style="<?= $isAktif
             ? 'background:var(--u-primary);border:2px solid var(--u-ink);'
             : 'border:2px solid transparent;' ?>"
         <?= $isAktif ? 'aria-current="page"' : '' ?>>
        <i class="bi <?= e($ikon) ?>" aria-hidden="true"></i>
        <span><?= e($label) ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="pt-3 mt-3 border-top d-grid gap-2">
    <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/index.php">Halaman publik</a>
    <a class="btn btn-danger btn-sm" href="<?= BASE_URL ?>/auth/logout.php">Keluar</a>
  </div>
</aside>
