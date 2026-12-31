<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$tab = ($_GET['tab'] ?? 'travel') === 'rental' ? 'rental' : 'travel';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $aksi  = $_POST['aksi'] ?? '';
    $jenis = ($_POST['jenis'] ?? '') === 'rental' ? 'rental' : 'travel';
    $id    = (int) ($_POST['id'] ?? 0);

    if ($id > 0 && $jenis === 'rental') {
        if ($aksi === 'hapus') {
            $q = $pdo->prepare('SELECT foto FROM kendaraan WHERE id = ?');
            $q->execute([$id]);
            $row = $q->fetch();

            if ($row) {
                $cek = $pdo->prepare('SELECT COUNT(*) FROM pemesanan WHERE kendaraan_id = ?');
                $cek->execute([$id]);
                $sudahDipesan = (int) $cek->fetchColumn() > 0;

                if ($sudahDipesan) {
                    $u = $pdo->prepare("UPDATE kendaraan SET is_aktif = 0, status = 'tidak_tersedia' WHERE id = ?");
                    $u->execute([$id]);
                    flash_set('sukses', 'Kendaraan sudah memiliki riwayat pemesanan, sehingga dinonaktifkan agar histori tetap terjaga.');
                } else {
                    $d = $pdo->prepare('DELETE FROM kendaraan WHERE id = ?');
                    $d->execute([$id]);
                    if (!empty($row['foto'])) {
                        $fileFoto = __DIR__ . '/../uploads/kendaraan/' . basename($row['foto']);
                        if (is_file($fileFoto)) {
                            @unlink($fileFoto);
                        }
                    }
                    flash_set('sukses', 'Data kendaraan berhasil dihapus.');
                }
            }
        } elseif ($aksi === 'aktifkan') {
            $u = $pdo->prepare('UPDATE kendaraan SET is_aktif = 1 WHERE id = ?');
            $u->execute([$id]);
            flash_set('sukses', 'Kendaraan berhasil diaktifkan kembali.');
        }
        redirect('/admin/layanan.php?tab=rental');
    }

    if ($id > 0 && $jenis === 'travel') {
        if ($aksi === 'hapus') {
            $q = $pdo->prepare('SELECT id FROM rute_travel WHERE id = ?');
            $q->execute([$id]);

            if ($q->fetch()) {
                $cek = $pdo->prepare(
                    'SELECT COUNT(*) FROM pemesanan p
                       JOIN jadwal_travel j ON j.id = p.jadwal_id
                      WHERE j.rute_id = ?'
                );
                $cek->execute([$id]);
                $sudahDipesan = (int) $cek->fetchColumn() > 0;

                if ($sudahDipesan) {
                    $u = $pdo->prepare('UPDATE rute_travel SET is_aktif = 0 WHERE id = ?');
                    $u->execute([$id]);
                    flash_set('sukses', 'Rute sudah memiliki riwayat pemesanan, sehingga dinonaktifkan agar histori tetap terjaga.');
                } else {
                    $d = $pdo->prepare('DELETE FROM rute_travel WHERE id = ?');
                    $d->execute([$id]);
                    flash_set('sukses', 'Rute travel beserta jadwalnya berhasil dihapus.');
                }
            }
        } elseif ($aksi === 'aktifkan') {
            $u = $pdo->prepare('UPDATE rute_travel SET is_aktif = 1 WHERE id = ?');
            $u->execute([$id]);
            flash_set('sukses', 'Rute travel berhasil diaktifkan kembali.');
        }
        redirect('/admin/layanan.php?tab=travel');
    }
}

$daftarRute = $pdo->query(
    "SELECT r.*,
            GROUP_CONCAT(
              CASE WHEN j.is_aktif = 1 THEN TIME_FORMAT(j.jam_berangkat, '%H.%i') END
              ORDER BY j.jam_berangkat SEPARATOR ', '
            ) AS daftar_jam,
            (SELECT COUNT(*) FROM pemesanan p
               JOIN jadwal_travel jt ON jt.id = p.jadwal_id
              WHERE jt.rute_id = r.id) AS total_pesanan
       FROM rute_travel r
       LEFT JOIN jadwal_travel j ON j.rute_id = r.id
      GROUP BY r.id
      ORDER BY r.is_aktif DESC, r.id ASC"
)->fetchAll();

$daftarKendaraan = $pdo->query(
    "SELECT k.*,
            (SELECT COUNT(*) FROM pemesanan p WHERE p.kendaraan_id = k.id) AS total_pesanan
       FROM kendaraan k
      ORDER BY k.is_aktif DESC, (k.status = 'tersedia') DESC, k.nama ASC"
)->fetchAll();

$flash = flash_get();
$pageTitle = 'Layanan & Armada';
render_admin_header($pageTitle, 'layanan');
?>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h1 class="h3 mb-1">Layanan &amp; Armada</h1>
    <p class="text-secondary mb-0">Kelola rute, jadwal, tarif travel, serta armada kendaraan rental.</p>
  </div>

  <?php if ($tab === 'travel'): ?>
    <a href="<?= BASE_URL ?>/admin/rute-form.php" class="btn btn-primary">+ Tambah rute</a>
  <?php else: ?>
    <a href="<?= BASE_URL ?>/admin/kendaraan-form.php" class="btn btn-primary">+ Tambah kendaraan</a>
  <?php endif; ?>
</div>

<?php if ($flash): ?>
  <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
    <?= e($flash['pesan']) ?>
  </div>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-4" role="tablist" aria-label="Kategori layanan">
  <a href="<?= BASE_URL ?>/admin/layanan.php?tab=travel"
     class="btn <?= $tab === 'travel' ? 'btn-primary' : 'btn-secondary' ?>"
     role="tab" aria-selected="<?= $tab === 'travel' ? 'true' : 'false' ?>">
    Travel (<?= count($daftarRute) ?>)
  </a>
  <a href="<?= BASE_URL ?>/admin/layanan.php?tab=rental"
     class="btn <?= $tab === 'rental' ? 'btn-primary' : 'btn-secondary' ?>"
     role="tab" aria-selected="<?= $tab === 'rental' ? 'true' : 'false' ?>">
    Rental &amp; Armada (<?= count($daftarKendaraan) ?>)
  </a>
</div>

<?php if ($tab === 'travel'): ?>
  <?php if (empty($daftarRute)): ?>
    <div class="card-neo text-center py-4">
      <p class="text-secondary mb-3">Belum ada rute travel yang terdaftar.</p>
      <a href="<?= BASE_URL ?>/admin/rute-form.php" class="btn btn-primary">Tambah data</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Rute</th>
            <th>Asal &rarr; Tujuan</th>
            <th>Jadwal aktif</th>
            <th>Tarif</th>
            <th>Kapasitas</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftarRute as $r): ?>
            <?php
              $aktif = (int) $r['is_aktif'] === 1;
              $dipakai = (int) $r['total_pesanan'] > 0;
            ?>
            <tr>
              <td>
                <div class="fw-bold"><?= e($r['nama']) ?></div>
                <?php if (!empty($r['keterangan'])): ?>
                  <div class="small text-secondary"><?= e($r['keterangan']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= e($r['titik_berangkat']) ?> &rarr; <?= e($r['tujuan']) ?></td>
              <td class="angka">
                <?php if (!empty($r['daftar_jam'])): ?>
                  <?= e($r['daftar_jam']) ?>
                <?php else: ?>
                  <span class="text-secondary">Belum ada jadwal</span>
                <?php endif; ?>
              </td>
              <td class="angka fw-semibold"><?= rupiah($r['tarif']) ?></td>
              <td class="angka"><?= (int) $r['kapasitas'] ?> kursi</td>
              <td>
                <span class="badge-status <?= $aktif ? 'badge-ok' : 'badge-no' ?>">
                  <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <a href="<?= BASE_URL ?>/admin/rute-form.php?id=<?= (int) $r['id'] ?>"
                     class="btn btn-secondary btn-sm">Edit</a>

                  <?php if ($aktif): ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="jenis" value="travel">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <button type="submit" class="btn btn-danger btn-sm"
                              data-confirm="<?= $dipakai
                                  ? 'Rute ini sudah pernah dipesan. Nonaktifkan rute ini?'
                                  : 'Hapus rute travel ini secara permanen?' ?>">
                        <?= $dipakai ? 'Nonaktifkan' : 'Hapus' ?>
                      </button>
                    </form>
                  <?php else: ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="jenis" value="travel">
                      <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                      <input type="hidden" name="aksi" value="aktifkan">
                      <button type="submit" class="btn btn-secondary btn-sm">Aktifkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

<?php else: ?>
  <?php if (empty($daftarKendaraan)): ?>
    <div class="card-neo text-center py-4">
      <p class="text-secondary mb-3">Belum ada armada kendaraan yang terdaftar.</p>
      <a href="<?= BASE_URL ?>/admin/kendaraan-form.php" class="btn btn-primary">Tambah data</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="table">
        <thead>
          <tr>
            <th>Kendaraan</th>
            <th>Jenis &amp; Kapasitas</th>
            <th>Tarif / hari</th>
            <th>Ketersediaan</th>
            <th>Status data</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($daftarKendaraan as $k): ?>
            <?php
              $aktif    = (int) $k['is_aktif'] === 1;
              $tersedia = $k['status'] === 'tersedia';
              $dipakai  = (int) $k['total_pesanan'] > 0;
              $adaFoto  = !empty($k['foto']) && is_file(__DIR__ . '/../uploads/kendaraan/' . basename($k['foto']));
            ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <?php if ($adaFoto): ?>
                    <img src="<?= BASE_URL ?>/uploads/kendaraan/<?= e($k['foto']) ?>"
                         alt="<?= e($k['nama']) ?>"
                         style="width:56px;height:40px;object-fit:cover;border:1.5px solid #171717;border-radius:4px;">
                  <?php endif; ?>
                  <div>
                    <div class="fw-bold"><?= e($k['nama']) ?></div>
                    <?php if (!empty($k['fasilitas'])): ?>
                      <div class="small text-secondary"><?= e($k['fasilitas']) ?></div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>
              <td class="angka"><?= e($k['jenis']) ?> &middot; <?= (int) $k['kapasitas'] ?> org</td>
              <td class="angka fw-semibold"><?= rupiah($k['tarif_per_hari']) ?></td>
              <td>
                <span class="badge-status <?= $tersedia ? 'badge-ok' : 'badge-wait' ?>">
                  <?= $tersedia ? 'Tersedia' : 'Tidak tersedia' ?>
                </span>
              </td>
              <td>
                <span class="badge-status <?= $aktif ? 'badge-ok' : 'badge-no' ?>">
                  <?= $aktif ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td>
                <div class="d-flex flex-wrap gap-2">
                  <a href="<?= BASE_URL ?>/admin/kendaraan-form.php?id=<?= (int) $k['id'] ?>"
                     class="btn btn-secondary btn-sm">Edit</a>

                  <?php if ($aktif): ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="jenis" value="rental">
                      <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <button type="submit" class="btn btn-danger btn-sm"
                              data-confirm="<?= $dipakai
                                  ? 'Kendaraan ini sudah pernah dipesan. Nonaktifkan kendaraan ini?'
                                  : 'Hapus data kendaraan ini secara permanen?' ?>">
                        <?= $dipakai ? 'Nonaktifkan' : 'Hapus' ?>
                      </button>
                    </form>
                  <?php else: ?>
                    <form method="post" class="d-inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="jenis" value="rental">
                      <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                      <input type="hidden" name="aksi" value="aktifkan">
                      <button type="submit" class="btn btn-secondary btn-sm">Aktifkan</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php render_admin_footer(); ?>
