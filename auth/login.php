<?php
require __DIR__ . '/../includes/init.php';

if (!empty($_SESSION['user'])) {
    redirect($_SESSION['user']['role'] === 'admin' ? '/admin/index.php' : '/pelanggan/index.php');
}

$pageTitle = 'Masuk';
$activeMenu = '';

$flash = flash_get();
$email = '';
$err = [];
$errorUmum = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $email    = trim($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '') {
        $err['email'] = 'Email wajib diisi.';
    }
    if ($password === '') {
        $err['password'] = 'Kata sandi wajib diisi.';
    }

    if (!$err) {
        $q = $pdo->prepare('SELECT id, nama, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $q->execute([$email]);
        $user = $q->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id'    => (int) $user['id'],
                'nama'  => $user['nama'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ];
            redirect($user['role'] === 'admin' ? '/admin/index.php' : '/pelanggan/index.php');
        }

        $errorUmum = 'Email atau kata sandi salah.';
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
      <h1 class="h3 mb-1">Masuk ke akun</h1>
      <p class="text-secondary mb-0">
        Layanan pemesanan travel dan rental kendaraan khusus civitas akademika Universitas Darussalam Gontor.
      </p>
    </div>

    <?php if ($flash): ?>
      <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
        <?= e($flash['pesan']) ?>
      </div>
    <?php endif; ?>

    <?php if ($errorUmum !== ''): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert">
        <?= e($errorUmum) ?>
      </div>
    <?php elseif ($err): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert">
        Periksa kembali email dan kata sandi yang wajib diisi.
      </div>
    <?php endif; ?>

    <form method="post" class="card-neo" novalidate>
      <?= csrf_field() ?>

      <div class="mb-3">
        <label for="email" class="form-label">Alamat email *</label>
        <input type="email" id="email" name="email" class="form-control<?= $inv('email') ?>"
               maxlength="120" value="<?= e($email) ?>" autocomplete="email" required autofocus>
        <?php if (isset($err['email'])): ?>
          <div class="invalid-feedback"><?= e($err['email']) ?></div>
        <?php endif; ?>
      </div>

      <div class="mb-4">
        <label for="password" class="form-label">Kata sandi *</label>
        <input type="password" id="password" name="password" class="form-control<?= $inv('password') ?>"
               autocomplete="current-password" required>
        <?php if (isset($err['password'])): ?>
          <div class="invalid-feedback"><?= e($err['password']) ?></div>
        <?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary w-100">Masuk</button>

      <p class="small text-secondary text-center mt-3 mb-0">
        Belum punya akun pelanggan?
        <a href="<?= BASE_URL ?>/auth/register.php" class="fw-semibold">Daftar di sini</a>.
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
