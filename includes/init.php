<?php
// Dipanggil paling atas di setiap halaman.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

// Sembunyikan detail error teknis PHP di server publik
if (!IS_LOCAL) {
    ini_set('display_errors', '0');
}

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure'   => $isHttps,
    ]);
}

if (!IS_LOCAL && !is_file(__DIR__ . '/config.prod.php')) {
    http_response_code(500);
    exit('Konfigurasi produksi belum diatur. Salin includes/config.prod.example.php menjadi includes/config.prod.php lalu isi kredensial MySQL InfinityFree.');
}

try {
    $pdo = new PDO(
        'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    // Samakan zona waktu sesi MySQL ke WIB (UTC+7) karena server MySQL InfinityFree memakai zona waktu AS
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $ex) {
    http_response_code(500);
    if (IS_LOCAL) {
        exit('Koneksi database gagal. Pastikan MySQL di XAMPP aktif dan database ' . e(DB_NAME) . ' sudah diimpor.');
    }
    exit('Koneksi database gagal. Periksa kembali DB_HOST, DB_NAME, DB_USER, dan DB_PASS di includes/config.prod.php.');
}
