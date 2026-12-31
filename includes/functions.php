<?php
function e($teks): string {                 // pakai untuk SEMUA output
    return htmlspecialchars((string) $teks, ENT_QUOTES, 'UTF-8');
}
function rupiah($angka): string {
    return 'Rp ' . number_format((int) $angka, 0, ',', '.');
}
function redirect(string $path): void {
    header('Location: ' . BASE_URL . $path);
    exit;
}

// ---- Pesan kilat (flash message) satu kali tampil ----
if (!function_exists('flash_set')) {
    function flash_set(string $tipe, string $pesan): void {
        $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
    }
}
if (!function_exists('flash_get')) {
    function flash_get(): ?array {
        if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
            return null;
        }
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
}

// ---- Hak akses ----
function require_login(): void {
    if (empty($_SESSION['user'])) {
        redirect('/auth/login.php');
    }
}
function require_role(string $role): void {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== $role) {
        http_response_code(403);
        exit('Akses ditolak.');
    }
}

// ---- CSRF: csrf_field() di dalam <form>, csrf_check() saat menerima POST ----
function csrf_field(): string {
    $_SESSION['csrf'] = $_SESSION['csrf'] ?? bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Sesi formulir tidak valid. Muat ulang halaman.');
    }
}

// ---- Aturan bisnis ----
// Hitungan inklusif: mulai = selesai berarti 1 hari.
// Pastikan dulu $selesai tidak lebih awal dari $mulai.
function jumlah_hari(string $mulai, string $selesai): int {
    return (new DateTime($mulai))->diff(new DateTime($selesai))->days + 1;
}
function rental_bentrok(PDO $pdo, int $kendaraanId, string $mulai, string $selesai, int $abaikanId = 0): bool {
    $q = $pdo->prepare(
        "SELECT COUNT(*) FROM pemesanan
          WHERE kendaraan_id = ? AND status_pemesanan = 'dikonfirmasi'
            AND tgl_mulai <= ? AND tgl_selesai >= ? AND id <> ?"
    );
    $q->execute([$kendaraanId, $selesai, $mulai, $abaikanId]);
    return $q->fetchColumn() > 0;
}
function sisa_kursi(PDO $pdo, int $jadwalId, string $tanggal, int $abaikanId = 0): int {
    $q = $pdo->prepare(
        "SELECT r.kapasitas - COALESCE((
                   SELECT SUM(p.jumlah_penumpang) FROM pemesanan p
                    WHERE p.jadwal_id = j.id AND p.tgl_mulai = ?
                      AND p.status_pemesanan = 'dikonfirmasi' AND p.id <> ?), 0)
           FROM jadwal_travel j
           JOIN rute_travel r ON r.id = j.rute_id
          WHERE j.id = ?"
    );
    $q->execute([$tanggal, $abaikanId, $jadwalId]);
    return (int) $q->fetchColumn();
}

// ---- Label status untuk tampilan ----
function label_pemesanan(string $status): string {
    return [
        'menunggu_konfirmasi' => 'Menunggu konfirmasi',
        'dikonfirmasi'        => 'Dikonfirmasi',
        'selesai'             => 'Selesai',
        'dibatalkan'          => 'Dibatalkan',
    ][$status] ?? $status;
}
function label_pembayaran(string $bayar, string $pesan): string {
    if ($bayar === 'belum_dibayar') {
        return $pesan === 'dikonfirmasi' ? 'Menunggu pembayaran' : 'Belum dibayar';
    }
    return [
        'menunggu_verifikasi' => 'Menunggu verifikasi',
        'terverifikasi'       => 'Pembayaran terverifikasi',
        'ditolak'             => 'Pembayaran ditolak',
    ][$bayar] ?? $bayar;
}

if (!function_exists('badge_pemesanan')) {
    function badge_pemesanan(string $status): string {
        return [
            'menunggu_konfirmasi' => 'badge-wait',
            'dikonfirmasi'        => 'badge-ok',
            'selesai'             => 'badge-ok',
            'dibatalkan'          => 'badge-no',
        ][$status] ?? 'badge-plain';
    }
}
if (!function_exists('badge_pembayaran')) {
    function badge_pembayaran(string $bayar): string {
        return [
            'belum_dibayar'       => 'badge-plain',
            'menunggu_verifikasi' => 'badge-wait',
            'terverifikasi'       => 'badge-ok',
            'ditolak'             => 'badge-no',
        ][$bayar] ?? 'badge-plain';
    }
}

// ---- Format tanggal Indonesia: 24 Desember 2026 ----
if (!function_exists('format_tanggal')) {
    function format_tanggal(?string $tgl): string {
        if (!$tgl) {
            return '-';
        }
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                  'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $d = new DateTime($tgl);
        return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
    }
}

// ---- Layout publik/pelanggan dengan fallback ----
if (!function_exists('render_page_header')) {
    function render_page_header(string $pageTitle, string $activeMenu = ''): void {
        if (file_exists(__DIR__ . '/header.php')) {
            require __DIR__ . '/header.php';
        } else {
            render_fallback_header($pageTitle);
        }
    }
}
if (!function_exists('render_page_footer')) {
    function render_page_footer(): void {
        if (file_exists(__DIR__ . '/footer.php')) {
            require __DIR__ . '/footer.php';
        } else {
            render_fallback_footer();
        }
    }
}

// ---- Unggah foto kendaraan ----
function simpan_foto(array $file): string {
    $errCode = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }
    if ($errCode !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Unggah foto gagal.');
    }
    if (($file['size'] ?? 0) > 2 * 1024 * 1024) {
        throw new RuntimeException('Ukuran foto maksimal 2 MB.');
    }
    $tipe = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset($tipe[$mime])) {
        throw new RuntimeException('Foto harus JPG, PNG, atau WEBP.');
    }
    $tujuanDir = __DIR__ . '/../uploads/kendaraan';
    if (!is_dir($tujuanDir) && !mkdir($tujuanDir, 0775, true)) {
        throw new RuntimeException('Folder unggahan tidak dapat dibuat.');
    }
    $nama = bin2hex(random_bytes(8)) . '.' . $tipe[$mime];
    if (!move_uploaded_file($file['tmp_name'], $tujuanDir . '/' . $nama)) {
        throw new RuntimeException('Foto tidak dapat disimpan.');
    }
    return $nama;
}

// ---- Fallback layout saat bekerja terpisah sebelum header/footer/admin-sidebar digabung ----
if (!function_exists('fallback_neo_css')) {
    function fallback_neo_css(): string {
        return '*,*::before,*::after{box-sizing:border-box;}'
             . 'body{margin:0;font-family:Inter,Arial,sans-serif;background:#F7F8F1;color:#171717;line-height:1.5;font-size:.9375rem;}'
             . 'h1,h2{font-weight:800;margin-top:0;}h3,h4,h5{font-weight:700;margin-top:0;}'
             . 'a{color:#285C36;}a:hover{color:#171717;}'
             . '.navbar-neo{background:#fff;border-bottom:2px solid #171717;padding:12px 20px;display:flex;justify-content:space-between;align-items:center;}'
             . '.container{max-width:1200px;margin:0 auto;padding:24px 16px;}'
             . '.form-narrow{max-width:640px;margin:0 auto;}'
             . '.card-neo{background:#fff;border:2px solid #171717;border-radius:6px;box-shadow:4px 4px 0 #171717;padding:20px;}'
             . '.mb-0{margin-bottom:0!important;}.mb-1{margin-bottom:4px;}.mb-2{margin-bottom:8px;}.mb-3{margin-bottom:16px;}.mb-4{margin-bottom:24px;}'
             . '.mt-1{margin-top:4px;}.mt-2{margin-top:8px;}.mt-3{margin-top:16px;}.mt-4{margin-top:24px;}.me-1{margin-right:4px;}.me-2{margin-right:8px;}'
             . '.p-3{padding:16px;}.p-md-4{padding:24px;}.pt-3{padding-top:16px;}.pb-3{padding-bottom:16px;}'
             . '.border-top{border-top:1.5px solid #D8DCD2;}.border-bottom{border-bottom:1.5px solid #D8DCD2;}'
             . '.d-flex{display:flex;}.d-inline{display:inline;}.flex-wrap{flex-wrap:wrap;}.flex-column{flex-direction:column;}.flex-grow-1{flex-grow:1;}'
             . '.justify-content-between{justify-content:space-between;}.align-items-center{align-items:center;}.align-items-start{align-items:flex-start;}'
             . '.gap-2{gap:8px;}.gap-3{gap:16px;}'
             . '.row{display:flex;flex-wrap:wrap;margin:-8px;}.row>*{padding:8px;width:100%;}'
             . '@media(min-width:768px){.col-md-4{width:33.3333%;}.col-md-6{width:50%;}.col-md-8{width:66.6667%;}.flex-md-row{flex-direction:row!important;}}'
             . '.form-label{display:block;font-size:.875rem;font-weight:600;margin-bottom:6px;}'
             . '.form-control,.form-select{width:100%;border:2px solid #171717;border-radius:4px;min-height:44px;padding:8px 12px;font-size:.9375rem;background:#fff;font-family:inherit;}'
             . 'textarea.form-control{min-height:92px;}'
             . '.form-control:focus,.form-select:focus{outline:2px solid #285C36;outline-offset:2px;}'
             . '.form-control.is-invalid,.form-select.is-invalid{border-color:#F28B82;}'
             . '.invalid-feedback{color:#9b1c1c;font-size:.8125rem;margin-top:4px;display:block;}'
             . '.form-text{color:#666B63;font-size:.8125rem;margin-top:4px;}'
             . '.btn{display:inline-block;border:2px solid #171717;border-radius:4px;font-weight:700;padding:10px 20px;cursor:pointer;text-decoration:none;text-align:center;color:#171717;background:#fff;font-family:inherit;font-size:.9375rem;line-height:1.2;}'
             . '.btn-sm{padding:6px 12px;font-size:.8125rem;}'
             . '.btn-primary{background:#B9F27C;box-shadow:4px 4px 0 #171717;}.btn-primary:hover{background:#A5E85F;}'
             . '.btn-secondary{background:#fff;}.btn-secondary:hover{background:#F7F8F1;}'
             . '.btn-danger{background:#F28B82;box-shadow:4px 4px 0 #171717;}.btn-danger:hover{background:#EE7268;}'
             . '.w-100{width:100%;}'
             . '.alert{border:2px solid #171717;border-radius:4px;padding:12px 16px;margin-bottom:16px;}'
             . '.alert-danger{background:#F28B82;}.alert-success{background:#B9F27C;}.alert-warning{background:#F6C85F;}'
             . '.table-wrap{border:2px solid #171717;border-radius:6px;background:#fff;overflow-x:auto;}'
             . '.table{width:100%;border-collapse:collapse;margin:0;}'
             . '.table thead th{background:#F7F8F1;border-bottom:2px solid #171717;font-size:.8125rem;text-align:left;padding:10px 14px;white-space:nowrap;}'
             . '.table td{padding:10px 14px;vertical-align:middle;border-bottom:1px solid #D8DCD2;}'
             . '.table tbody tr:last-child td{border-bottom:0;}'
             . '.badge-status{display:inline-block;border:1.5px solid #171717;border-radius:4px;padding:4px 10px;font-size:.75rem;font-weight:600;color:#171717;white-space:nowrap;}'
             . '.badge-ok{background:#B9F27C;}.badge-wait{background:#F6C85F;}.badge-no{background:#F28B82;}.badge-plain{background:#fff;}'
             . '.angka{font-variant-numeric:tabular-nums;}'
             . '.text-secondary{color:#666B63;}.text-center{text-align:center;}.text-end{text-align:right;}.small{font-size:.875rem;}.fw-bold{font-weight:700;}.fw-semibold{font-weight:600;}.fw-normal{font-weight:400;}'
             . '.sidebar{width:240px;flex-shrink:0;min-height:100vh;background:#fff;border-right:2px solid #171717;padding:20px 16px;display:flex;flex-direction:column;}'
             . '.sidebar-link{display:block;padding:10px 12px;border:2px solid transparent;border-radius:4px;color:#171717;text-decoration:none;font-weight:600;margin-bottom:4px;}'
             . '.sidebar-link:hover{background:#F7F8F1;}.sidebar-link.active{background:#B9F27C;border-color:#171717;}'
             . '@media(max-width:767.98px){.sidebar{width:100%;min-height:0;border-right:0;border-bottom:2px solid #171717;}}'
             . '@media print{.no-print,.navbar-neo,.sidebar{display:none!important;}body{background:#fff;}.card-neo{box-shadow:none;}}';
    }
}

if (!function_exists('render_fallback_header')) {
    function render_fallback_header(string $pageTitle = ''): void {
        $judul = $pageTitle !== '' ? $pageTitle . ' - UNIDA Transport & Travel' : 'UNIDA Transport & Travel';
        echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<title>' . e($judul) . '</title>'
           . '<style>' . fallback_neo_css() . '</style></head><body>'
           . '<nav class="navbar-neo"><strong>UNIDA Transport &amp; Travel</strong>'
           . '<a href="' . e(BASE_URL) . '/index.php">Beranda</a></nav><main>';
    }
}
if (!function_exists('render_fallback_footer')) {
    function render_fallback_footer(): void {
        echo '</main></body></html>';
    }
}

if (!function_exists('render_admin_header')) {
    function render_admin_header(string $pageTitle = '', string $activeMenu = ''): void {
        $judul = $pageTitle !== '' ? $pageTitle . ' - Admin UNIDA Transport' : 'Admin - UNIDA Transport & Travel';
        $adaAssets = file_exists(__DIR__ . '/../assets/vendor/bootstrap/css/bootstrap.min.css');
        $sidebarFile = __DIR__ . '/admin-sidebar.php';

        // Jika anggota C sudah membuat admin-sidebar.php, dukung baik mode full-layout maupun partial <aside>
        if (file_exists($sidebarFile)) {
            $adminMenu = $activeMenu; // alias variabel umum
            ob_start();
            require $sidebarFile;
            $out = ob_get_clean();
            if (stripos($out, '<!doctype') !== false) {
                $GLOBALS['__admin_full_sidebar'] = true;
                echo $out;
                return;
            }
            $GLOBALS['__admin_full_sidebar'] = false;
            echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
               . '<meta name="viewport" content="width=device-width, initial-scale=1">'
               . '<title>' . e($judul) . '</title>';
            if ($adaAssets) {
                echo '<link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap/css/bootstrap.min.css">'
                   . '<link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">'
                   . '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/theme.css">';
            } else {
                echo '<style>' . fallback_neo_css() . '</style>';
            }
            echo '</head><body><div class="d-flex flex-column flex-md-row min-vh-100">'
               . $out
               . '<main class="flex-grow-1 p-3 p-md-4">';
            return;
        }

        $GLOBALS['__admin_full_sidebar'] = false;
        $menus = [
            'dashboard' => ['Dashboard', '/admin/index.php'],
            'pemesanan' => ['Pemesanan', '/admin/pemesanan.php'],
            'layanan'   => ['Layanan & Armada', '/admin/layanan.php'],
            'pelanggan' => ['Pelanggan', '/admin/pelanggan.php'],
            'laporan'   => ['Laporan', '/admin/laporan.php'],
        ];
        $namaAdmin = $_SESSION['user']['nama'] ?? 'Admin';

        echo '<!doctype html><html lang="id"><head><meta charset="utf-8">'
           . '<meta name="viewport" content="width=device-width, initial-scale=1">'
           . '<title>' . e($judul) . '</title>';
        if ($adaAssets) {
            echo '<link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap/css/bootstrap.min.css">'
               . '<link rel="stylesheet" href="' . BASE_URL . '/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">'
               . '<link rel="stylesheet" href="' . BASE_URL . '/assets/css/theme.css">';
        } else {
            echo '<style>' . fallback_neo_css() . '</style>';
        }
        echo '</head><body><div class="d-flex flex-column flex-md-row min-vh-100">'
           . '<aside class="sidebar p-3 no-print">'
           . '<div class="mb-4 pb-3 border-bottom">'
           . '<div class="fw-bold">UNIDA Transport</div>'
           . '<div class="small text-secondary">Panel Admin &middot; ' . e($namaAdmin) . '</div>'
           . '</div><nav class="flex-grow-1">';
        foreach ($menus as $key => [$label, $url]) {
            $cls = $activeMenu === $key
                ? 'd-block px-3 py-2 mb-1 rounded-1 fw-semibold text-dark text-decoration-none sidebar-link active'
                : 'd-block px-3 py-2 mb-1 rounded-1 fw-semibold text-dark text-decoration-none sidebar-link';
            $style = ($adaAssets && $activeMenu === $key)
                ? ' style="background:var(--u-primary);border:2px solid var(--u-ink);"'
                : ($adaAssets ? ' style="border:2px solid transparent;"' : '');
            echo '<a class="' . $cls . '" href="' . BASE_URL . $url . '"' . $style . '>' . e($label) . '</a>';
        }
        echo '</nav><div class="pt-3 mt-3 border-top">'
           . '<a class="btn btn-secondary btn-sm w-100" href="' . BASE_URL . '/auth/logout.php">Keluar</a>'
           . '</div></aside>'
           . '<main class="flex-grow-1 p-3 p-md-4">';
    }
}

if (!function_exists('render_admin_footer')) {
    function render_admin_footer(): void {
        $adaAssets = file_exists(__DIR__ . '/../assets/vendor/bootstrap/js/bootstrap.bundle.min.js');
        if (!empty($GLOBALS['__admin_full_sidebar'])) {
            if (file_exists(__DIR__ . '/footer.php')) {
                require __DIR__ . '/footer.php';
            }
            return;
        }
        echo '</main></div>';
        if ($adaAssets) {
            echo '<script src="' . BASE_URL . '/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>'
               . '<script src="' . BASE_URL . '/assets/js/app.js"></script>';
        } else {
            echo '<script>document.addEventListener("DOMContentLoaded",function(){'
               . 'document.querySelectorAll("[data-confirm]").forEach(function(el){'
               . 'el.addEventListener("click",function(ev){if(!window.confirm(el.getAttribute("data-confirm")||"Lanjutkan tindakan ini?")){ev.preventDefault();}});'
               . '});});</script>';
        }
        echo '</body></html>';
    }
}

