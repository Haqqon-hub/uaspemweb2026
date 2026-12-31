<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$uid = (int) $_SESSION['user']['id'];
$q = $pdo->prepare('SELECT id, nama, email, telepon, password_hash FROM users WHERE id = ?');
$q->execute([$uid]);
$akun = $q->fetch();
if (!$akun) {
    redirect('/auth/logout.php');
}

$vp = ['nama' => $akun['nama'], 'telepon' => $akun['telepon']];
$errP = [];
$errS = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'profil') {
        $vp['nama']    = trim($_POST['nama'] ?? '');
        $vp['telepon'] = trim($_POST['telepon'] ?? '');
        $tel = preg_replace('/[\s-]/', '', $vp['telepon']);

        if ($vp['nama'] === '') {
            $errP['nama'] = 'Nama lengkap wajib diisi.';
        } elseif (mb_strlen($vp['nama']) > 100) {
            $errP['nama'] = 'Nama lengkap maksimal 100 karakter.';
        }
        if (!preg_match('/^\+?[0-9]{8,15}$/', $tel)) {
            $errP['telepon'] = 'Nomor telepon harus 8-15 digit angka.';
        }

        if (!$errP) {
            $u = $pdo->prepare('UPDATE users SET nama = ?, telepon = ? WHERE id = ?');
            $u->execute([$vp['nama'], $tel, $uid]);
            $_SESSION['user']['nama'] = $vp['nama'];
            flash_set('sukses', 'Profil berhasil diperbarui.');
            redirect('/pelanggan/profil.php');
        }
    } elseif ($aksi === 'sandi') {
        $lama  = (string) ($_POST['sandi_lama'] ?? '');
        $baru  = (string) ($_POST['sandi_baru'] ?? '');
        $konf  = (string) ($_POST['sandi_konfirmasi'] ?? '');

        if ($lama === '' || !password_verify($lama, $akun['password_hash'])) {
            $errS['sandi_lama'] = 'Kata sandi saat ini salah.';
        }
        if (mb_strlen($baru) < 8) {
            $errS['sandi_baru'] = 'Kata sandi baru minimal 8 karakter.';
        }
        if ($konf !== $baru) {
            $errS['sandi_konfirmasi'] = 'Konfirmasi kata sandi tidak sama.';
        }

        if (!$errS) {
            $u = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $u->execute([password_hash($baru, PASSWORD_DEFAULT), $uid]);
            session_regenerate_id(true);
            flash_set('sukses', 'Kata sandi berhasil diubah.');
            redirect('/pelanggan/profil.php');
        }
    }
}

$flash = flash_get();
$invP = fn(string $f): string => isset($errP[$f]) ? ' is-invalid' : '';
$invS = fn(string $f): string => isset($errS[$f]) ? ' is-invalid' : '';

render_page_header('Profil', 'akun');
?>

<div class="container">
  <div class="form-narrow">
    <h1 class="h3 mb-3">Profil saya</h1>

    <?php if ($flash): ?>
      <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
        <?= e($flash['pesan']) ?>
      </div>
    <?php endif; ?>

    <form method="post" class="card-neo mb-4" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="profil">
      <h2 class="h5 mb-3">Data akun</h2>

      <div class="mb-3">
        <label for="email" class="form-label">Alamat email</label>
        <input type="email" id="email" class="form-control" value="<?= e($akun['email']) ?>" disabled>
      </div>

      <div class="mb-3">
        <label for="nama" class="form-label">Nama lengkap *</label>
        <input type="text" id="nama" name="nama" class="form-control<?= $invP('nama') ?>"
               maxlength="100" value="<?= e($vp['nama']) ?>" required>
        <?php if (isset($errP['nama'])): ?><div class="invalid-feedback"><?= e($errP['nama']) ?></div><?php endif; ?>
      </div>

      <div class="mb-4">
        <label for="telepon" class="form-label">Nomor telepon *</label>
        <input type="tel" id="telepon" name="telepon" class="form-control<?= $invP('telepon') ?>"
               maxlength="20" value="<?= e($vp['telepon']) ?>" required>
        <?php if (isset($errP['telepon'])): ?><div class="invalid-feedback"><?= e($errP['telepon']) ?></div><?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary">Simpan perubahan</button>
    </form>

    <form method="post" class="card-neo" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="sandi">
      <h2 class="h5 mb-3">Ubah kata sandi</h2>

      <div class="mb-3">
        <label for="sandi_lama" class="form-label">Kata sandi saat ini *</label>
        <input type="password" id="sandi_lama" name="sandi_lama" class="form-control<?= $invS('sandi_lama') ?>"
               autocomplete="current-password" required>
        <?php if (isset($errS['sandi_lama'])): ?><div class="invalid-feedback"><?= e($errS['sandi_lama']) ?></div><?php endif; ?>
      </div>

      <div class="mb-3">
        <label for="sandi_baru" class="form-label">Kata sandi baru * <span class="fw-normal text-secondary">(minimal 8 karakter)</span></label>
        <input type="password" id="sandi_baru" name="sandi_baru" class="form-control<?= $invS('sandi_baru') ?>"
               autocomplete="new-password" required>
        <?php if (isset($errS['sandi_baru'])): ?><div class="invalid-feedback"><?= e($errS['sandi_baru']) ?></div><?php endif; ?>
      </div>

      <div class="mb-4">
        <label for="sandi_konfirmasi" class="form-label">Konfirmasi kata sandi baru *</label>
        <input type="password" id="sandi_konfirmasi" name="sandi_konfirmasi"
               class="form-control<?= $invS('sandi_konfirmasi') ?>" autocomplete="new-password" required>
        <?php if (isset($errS['sandi_konfirmasi'])): ?><div class="invalid-feedback"><?= e($errS['sandi_konfirmasi']) ?></div><?php endif; ?>
      </div>

      <button type="submit" class="btn btn-primary">Ubah kata sandi</button>
    </form>
  </div>
</div>

<?php render_page_footer(); ?>
