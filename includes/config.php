<?php
date_default_timezone_set('Asia/Jakarta');

// Deteksi otomatis apakah berjalan di laptop lokal (XAMPP / CLI) atau server hosting publik
$hostHeader = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
define(
    'IS_LOCAL',
    PHP_SAPI === 'cli' || in_array($hostHeader, ['localhost', '127.0.0.1', '::1', ''], true)
);

// Muat konfigurasi produksi jika tersedia (file ini diabaikan oleh .gitignore)
if (is_file(__DIR__ . '/config.prod.php')) {
    require_once __DIR__ . '/config.prod.php';
}

// Default untuk pengembangan lokal di XAMPP (tetap '/unida-transport' saat lokal)
if (!defined('BASE_URL')) {
    define('BASE_URL', IS_LOCAL ? '/unida-transport' : '');
}
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'unida_transport');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}
if (!defined('INSTRUKSI_BAYAR')) {
    define(
        'INSTRUKSI_BAYAR',
        'Transfer sesuai nominal total biaya ke Rekening BNI 0123-4567-89 a.n. Unit Transportasi UNIDA (data contoh) atau bayar tunai langsung di loket pengelola transportasi kampus.'
    );
}
