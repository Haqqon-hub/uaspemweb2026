<?php
/**
 * Template konfigurasi produksi (InfinityFree / Shared Hosting).
 *
 * Cara pakai:
 * 1. Salin (copy) file ini menjadi: includes/config.prod.php
 *    (File config.prod.php sudah masuk .gitignore sehingga aman, tidak ikut ter-push ke GitHub).
 * 2. Isi keempat nilai DB_* di bawah sesuai menu "MySQL Databases" & "Account Details" di panel InfinityFree.
 * 3. Upload includes/config.prod.php ke folder htdocs/includes/ di InfinityFree.
 */

// Kosongkan ('') jika file proyek ditaruh langsung di dalam folder htdocs/ InfinityFree.
// Jika ditaruh di dalam subfolder (misal htdocs/unida-transport/), isi '/unida-transport'.
define('BASE_URL', '');

// Lihat di InfinityFree -> Control Panel (VistaPanel) -> MySQL Databases:
define('DB_HOST', 'sqlXXX.infinityfree.com');   // ganti sesuai kolom "MySQL Host Name" (JANGAN pakai 'localhost' di InfinityFree!)
define('DB_NAME', 'if0_XXXXXXXX_unida');        // ganti sesuai kolom "MySQL DB Name"
define('DB_USER', 'if0_XXXXXXXX');              // ganti sesuai kolom "MySQL User Name"

// Lihat di InfinityFree -> Account Settings / Account Details -> Hosting Account Password:
define('DB_PASS', 'ISI_PASSWORD_HOSTING_KAMU');
