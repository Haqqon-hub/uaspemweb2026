<?php
// includes/header.php
// Variabel opsional sebelum require file ini:
//   $pageTitle  (string) judul halaman
//   $activeMenu (string) 'beranda' | 'layanan' | 'pesanan' | 'akun'
$judul = isset($pageTitle) && $pageTitle !== ''
    ? $pageTitle . ' - UNIDA Transport & Travel'
    : 'UNIDA Transport & Travel';
$aktif = $activeMenu ?? '';
$user = $_SESSION['user'] ?? null;
$berandaUrl = ($user && $user['role'] === 'pelanggan')
    ? BASE_URL . '/pelanggan/index.php'
    : BASE_URL . '/index.php';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($judul) ?></title>
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/theme.css">
</head>
<body class="d-flex flex-column min-vh-100">

<nav class="navbar navbar-expand-lg navbar-neo sticky-top no-print">
  <div class="container py-1">
    <a class="navbar-brand fw-bold d-flex align-items-center gap-2 text-dark" href="<?= $berandaUrl ?>">
      <?php if (file_exists(__DIR__ . '/../assets/img/logo-unida.png')): ?>
        <img src="<?= BASE_URL ?>/assets/img/logo-unida.png" alt="Logo UNIDA" height="32">
      <?php else: ?>
        <i class="bi bi-bus-front-fill fs-4"></i>
      <?php endif; ?>
      <span>UNIDA Transport &amp; Travel</span>
    </a>

    <button class="navbar-toggler border-2 border-dark" type="button" data-bs-toggle="collapse"
            data-bs-target="#navUtama" aria-controls="navUtama" aria-expanded="false" aria-label="Buka navigasi">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="collapse navbar-collapse" id="navUtama">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-2 mt-3 mt-lg-0">
        <li class="nav-item">
          <a class="nav-link px-3 <?= $aktif === 'beranda' ? 'active' : '' ?>" href="<?= $berandaUrl ?>">Beranda</a>
        </li>
        <li class="nav-item">
          <a class="nav-link px-3 <?= $aktif === 'layanan' ? 'active' : '' ?>" href="<?= BASE_URL ?>/layanan.php">Layanan</a>
        </li>

        <?php if ($user && $user['role'] === 'pelanggan'): ?>
          <li class="nav-item">
            <a class="nav-link px-3 <?= $aktif === 'pesanan' ? 'active' : '' ?>" href="<?= BASE_URL ?>/pelanggan/pesanan.php">Pesanan Saya</a>
          </li>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle px-3 <?= $aktif === 'akun' ? 'active' : '' ?>" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-person-circle me-1"></i><?= e($user['nama']) ?>
            </a>
            <ul class="dropdown-menu dropdown-menu-end border-2 border-dark">
              <li><a class="dropdown-item" href="<?= BASE_URL ?>/pelanggan/profil.php">Profil</a></li>
              <li><hr class="dropdown-divider"></li>
              <li><a class="dropdown-item text-danger fw-semibold" href="<?= BASE_URL ?>/auth/logout.php">Keluar</a></li>
            </ul>
          </li>
        <?php elseif ($user && $user['role'] === 'admin'): ?>
          <li class="nav-item">
            <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/admin/index.php">Dashboard Admin</a>
          </li>
          <li class="nav-item">
            <a class="btn btn-secondary btn-sm" href="<?= BASE_URL ?>/auth/logout.php">Keluar</a>
          </li>
        <?php else: ?>
          <li class="nav-item ms-lg-2">
            <a class="btn btn-primary" href="<?= BASE_URL ?>/auth/login.php">Masuk</a>
          </li>
        <?php endif; ?>
      </ul>
    </div>
  </div>
</nav>

<main class="flex-grow-1 py-4">