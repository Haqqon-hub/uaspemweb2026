<?php
require __DIR__ . '/../includes/init.php';

if (!empty($_SESSION['user'])) {
    redirect($_SESSION['user']['role'] === 'admin' ? '/admin/index.php' : '/pelanggan/index.php');
}

$pageTitle = 'Daftar akun';
$activeMenu = '';

$v = [
    'nama'    => '',
    'email'   => '',
    'telepon' => '',
];
$err = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $v['nama']          = trim($_POST['nama'] ?? '');
    $v['email']         = strtolower(trim($_POST['email'] ?? ''));
    $v['telepon']       = trim($_POST['telepon'] ?? '');
    $password           = (string) ($_POST['password'] ?? '');
    $passwordKonfirmasi = (string) ($_POST['password_konfirmasi'] ?? '');

    if ($v['nama'] === '') {
        $err['nama'] = 'Nama lengkap wajib diisi.';
    } elseif (mb_strlen($v['nama']) > 100) {
        $err['nama'] = 'Nama lengkap maksimal 100 karakter.';
    }

    if ($v['email'] === '') {
        $err['email'] = 'Alamat email wajib diisi.';
    } elseif (mb_strlen($v['email']) > 120 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
        $err['email'] = 'Format alamat email tidak valid.';
    } else {
        $q = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $q->execute([$v['email']]);
        if ($q->fetch()) {
            $err['email'] = 'Email ini sudah terdaftar. Silakan masuk.';
        }
    }

    $telBersih = preg_replace('/[\s-]/', '', $v['telepon']);
    if ($v['telepon'] === '') {
        $err['telepon'] = 'Nomor telepon wajib diisi.';
    } elseif (!preg_match('/^\+?[0-9]{8,15}$/', $telBersih)) {
        $err['telepon'] = 'Nomor telepon harus 8-15 digit angka.';
    }

    if ($password === '') {
        $err['password'] = 'Kata sandi wajib diisi.';
    } elseif (mb_strlen($password) < 8) {
        $err['password'] = 'Kata sandi minimal 8 karakter.';
    }

    if ($passwordKonfirmasi === '') {
        $err['password_konfirmasi'] = 'Konfirmasi kata sandi wajib diisi.';
    } elseif ($password !== '' && $password !== $passwordKonfirmasi) {
        $err['password_konfirmasi'] = 'Konfirmasi kata sandi tidak sama.';
    }

    if (!$err) {
        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users (nama, email, telepon, password_hash, role)
                 VALUES (?, ?, ?, ?, 'pelanggan')"
            );
            $stmt->execute([
                $v['nama'],
                $v['email'],
                $telBersih,
                password_hash($password, PASSWORD_DEFAULT),
            ]);

            flash_set('sukses', 'Akun berhasil dibuat. Silakan masuk dengan email dan kata sandi Anda.');
            redirect('/auth/login.php');
        } catch (PDOException $ex) {
            if ((int) ($ex->errorInfo[1] ?? 0) === 1062) {
                $err['email'] = 'Email ini sudah terdaftar. Silakan masuk.';
            } else {
                throw $ex;
            }
        }
    }
}

$inv = fn(string $f): string => isset($err[$f]) ? ' is-invalid' : '';

if (file_exists(__DIR__ . '/../includes/header.php')) {
    require __DIR__ . '/../includes/header.php';
} else {
    render_fallback_header($pageTitle);
}
?>

<div class="container">
  <div class="form-narrow">
    <div class="mb-4">
      <h1 class="h3 mb-1">Daftar akun pelanggan</h1>
      <p class="text-secondary mb-0">
        Pendaftaran khusus civitas akademika Universitas Darussalam Gontor untuk memesan travel dan rental kendaraan.
      </p>
    </div>

    <?php if ($err): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert">
        Pendaftaran belum berhasil. Periksa kembali data yang wajib diisi.
      </div>
    <?php endif; ?>

    <form method="post" class="card-neo" novalidate>
      <?= csrf_field() ?>

      <div class="mb-3">
        <label for="nama" class="form-label">Nama lengkap *</label>
        <input type="text" id="nama" name="nama" class="form-control<?= $inv('nama') ?>"
               maxlength="100" value="<?= e($v['nama']) ?>" autocomplete="name" required autofocus>
        <?php if (isset($err['nama'])): ?>
          <div class="invalid-feedback"><?= e($err['nama']) ?></div>
        <?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="email" class="form-label">Alamat email *</label>
        <input type="email" id="email" name="email" class="form-control<?= $inv('email') ?>"
               maxlength="120" value="<?= e($v['email']) ?>" autocomplete="email" required>
        <?php if (isset($err['email'])): ?>
          <div class="invalid-feedback"><?= e($err['email']) ?></div>
        <?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="telepon" class="form-label">Nomor telepon *</label>
        <input type="tel" id="telepon" name="telepon" class="form-control<?= $inv('telepon') ?>"
               maxlength="20" value="<?= e($v['telepon']) ?>" placeholder="08xxxxxxxxxx" autocomplete="tel" required>
        <?php if (isset($err['telepon'])): ?>
          <div class="invalid-feedback"><?= e($err['telepon']) ?></div>
        <?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="password" class="form-label">Kata sandi * <span class="fw-normal text-secondary">(minimal 8 karakter)</span></label>
        <input type="password" id="password" name="password" class="form-control<?= $inv('password') ?>"
               minlength="8" autocomplete="new-password" required>
        <?php if (isset($err['password'])): ?>
          <div class="invalid-feedback"><?= e($err['password']) ?></div>
        <?php endif; ?>
      </div>

      <div class="mb-4">
        <label for="password_konfirmasi" class="form-label">Konfirmasi kata sandi *</label>
        <input type="password" id="password_konfirmasi" name="password_konfirmasi"
               class="form-control<?= $inv('password_konfirmasi') ?>"
               minlength="8" autocomplete="new-password" required>
        <?php if (isset($err['password_konfirmasi'])): ?>
          <div class="invalid-feedback"><?= e($err['password_konfirmasi']) ?></div>
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary w-100">Buat akun</button>

      <p class="small text-secondary text-center mt-3 mb-0">
        Sudah punya akun?
        <a href="<?= BASE_URL ?>/auth/login.php" class="fw-semibold">Masuk di sini</a>.
      </p>
    </form>
  </div>
</div>

<?php
if (file_exists(__DIR__ . '/../includes/footer.php')) {
    require __DIR__ . '/../includes/footer.php';
} else {
    render_fallback_footer();
}
?>
