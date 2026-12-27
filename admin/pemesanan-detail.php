<?php
require __DIR__ . '/../includes/init.php';
require_role('admin');

$id = (int) ($_GET['id'] ?? 0);

function ambil_detail_pemesanan(PDO $pdo, int $id): ?array
{
    $q = $pdo->prepare(
        'SELECT p.*,
                u.nama AS nama_akun, u.email AS email_akun, u.telepon AS telepon_akun,
                r.id AS rute_id, r.nama AS nama_rute, r.titik_berangkat, r.tujuan, r.is_aktif AS rute_aktif,
                j.jam_berangkat, j.is_aktif AS jadwal_aktif,
                k.nama AS nama_kendaraan, k.jenis AS jenis_kendaraan, k.kapasitas AS kapasitas_kendaraan,
                k.status AS status_kendaraan, k.is_aktif AS kendaraan_aktif
           FROM pemesanan p
           JOIN users u ON u.id = p.user_id
           LEFT JOIN jadwal_travel j ON j.id = p.jadwal_id
           LEFT JOIN rute_travel r ON r.id = j.rute_id
           LEFT JOIN kendaraan k ON k.id = p.kendaraan_id
          WHERE p.id = ?'
    );
    $q->execute([$id]);
    $row = $q->fetch();
    return $row ?: null;
}

$p = ambil_detail_pemesanan($pdo, $id);
if (!$p) {
    http_response_code(404);
    render_admin_header('Pemesanan tidak ditemukan', 'pemesanan');
    echo '<div class="card-neo">Pemesanan tidak ditemukan. <a href="' . BASE_URL . '/admin/pemesanan.php">Kembali ke daftar pemesanan</a></div>';
    render_admin_footer();
    exit;
}

$tunaiErrors = [];
$tunaiForm = [
    'nama_pengirim' => $p['nama_pemesan'],
    'jumlah'        => (string) (int) $p['total_biaya'],
    'tgl_bayar'     => date('Y-m-d'),
    'catatan'       => 'Pembayaran tunai di loket',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'catat_tunai') {
        $tunaiForm['nama_pengirim'] = trim((string) ($_POST['nama_pengirim'] ?? ''));
        $tunaiForm['jumlah']        = trim((string) ($_POST['jumlah'] ?? ''));
        $tunaiForm['tgl_bayar']     = trim((string) ($_POST['tgl_bayar'] ?? ''));
        $tunaiForm['catatan']       = trim((string) ($_POST['catatan'] ?? ''));

        if ($tunaiForm['nama_pengirim'] === '' || mb_strlen($tunaiForm['nama_pengirim']) > 100) {
            $tunaiErrors['nama_pengirim'] = 'Nama penyetor wajib diisi (maksimal 100 karakter).';
        }
        $jumlahTunai = filter_var($tunaiForm['jumlah'], FILTER_VALIDATE_INT);
        if ($jumlahTunai === false || $jumlahTunai <= 0) {
            $tunaiErrors['jumlah'] = 'Nominal pembayaran harus lebih dari 0.';
        }
        $tglObj = DateTime::createFromFormat('Y-m-d', $tunaiForm['tgl_bayar']);
        if (!$tglObj || $tglObj->format('Y-m-d') !== $tunaiForm['tgl_bayar']) {
            $tunaiErrors['tgl_bayar'] = 'Tanggal bayar tidak valid.';
        } elseif ($tunaiForm['tgl_bayar'] > date('Y-m-d')) {
            $tunaiErrors['tgl_bayar'] = 'Tanggal bayar tidak boleh melebihi hari ini.';
        }
        if (mb_strlen($tunaiForm['catatan']) > 255) {
            $tunaiErrors['catatan'] = 'Catatan maksimal 255 karakter.';
        }
    }

    if (empty($tunaiErrors)) {
        try {
            $pdo->beginTransaction();

            $lock = $pdo->prepare('SELECT * FROM pemesanan WHERE id = ? FOR UPDATE');
            $lock->execute([$id]);
            $cur = $lock->fetch();
            if (!$cur) {
                throw new RuntimeException('Data pemesanan tidak ditemukan.');
            }

            if ($aksi === 'konfirmasi') {
                if ($cur['status_pemesanan'] !== 'menunggu_konfirmasi') {
                    throw new RuntimeException('Hanya pesanan berstatus Menunggu konfirmasi yang dapat dikonfirmasi.');
                }

                if ($cur['jenis'] === 'travel') {
                    $qJadwal = $pdo->prepare(
                        'SELECT j.jam_berangkat, j.is_aktif AS jadwal_aktif, r.is_aktif AS rute_aktif
                           FROM jadwal_travel j
                           JOIN rute_travel r ON r.id = j.rute_id
                          WHERE j.id = ?'
                    );
                    $qJadwal->execute([(int) $cur['jadwal_id']]);
                    $rj = $qJadwal->fetch();
                    if (!$rj || !$rj['jadwal_aktif'] || !$rj['rute_aktif']) {
                        throw new RuntimeException('Rute atau jadwal travel sudah tidak aktif.');
                    }
                    if (strtotime($cur['tgl_mulai'] . ' ' . $rj['jam_berangkat']) <= time()) {
                        throw new RuntimeException('Jadwal keberangkatan pesanan ini sudah lewat.');
                    }
                    $sisa = sisa_kursi($pdo, (int) $cur['jadwal_id'], $cur['tgl_mulai'], $id);
                    if ((int) $cur['jumlah_penumpang'] > $sisa) {
                        throw new RuntimeException('Sisa kursi pada jadwal ini: ' . max(0, $sisa) . '. Tidak mencukupi untuk konfirmasi.');
                    }
                } else {
                    $qKend = $pdo->prepare('SELECT status, is_aktif FROM kendaraan WHERE id = ?');
                    $qKend->execute([(int) $cur['kendaraan_id']]);
                    $kend = $qKend->fetch();
                    if (!$kend || !$kend['is_aktif'] || $kend['status'] !== 'tersedia') {
                        throw new RuntimeException('Kendaraan saat ini tidak aktif atau tidak tersedia.');
                    }
                    if (rental_bentrok($pdo, (int) $cur['kendaraan_id'], $cur['tgl_mulai'], $cur['tgl_selesai'], $id)) {
                        throw new RuntimeException('Kendaraan sudah dipesan pada tanggal tersebut. Pilih tanggal lain.');
                    }
                }

                $u = $pdo->prepare(
                    "UPDATE pemesanan
                        SET status_pemesanan = 'dikonfirmasi',
                            tgl_konfirmasi = COALESCE(tgl_konfirmasi, NOW())
                      WHERE id = ?"
                );
                $u->execute([$id]);
                $pesanSukses = 'Pesanan berhasil dikonfirmasi.';
            } elseif ($aksi === 'tolak' || $aksi === 'batalkan') {
                if (!in_array($cur['status_pemesanan'], ['menunggu_konfirmasi', 'dikonfirmasi'], true)) {
                    throw new RuntimeException('Status pesanan ini tidak dapat dibatalkan.');
                }
                if ($cur['status_pembayaran'] === 'terverifikasi') {
                    throw new RuntimeException('Pesanan dengan pembayaran terverifikasi tidak dapat dibatalkan melalui aplikasi.');
                }

                $u = $pdo->prepare("UPDATE pemesanan SET status_pemesanan = 'dibatalkan' WHERE id = ?");
                $u->execute([$id]);
                $pesanSukses = $aksi === 'tolak' ? 'Pesanan ditolak dan berstatus Dibatalkan.' : 'Pesanan berhasil dibatalkan.';
            } elseif ($aksi === 'verifikasi_bayar') {
                if ($cur['status_pemesanan'] !== 'dikonfirmasi' || $cur['status_pembayaran'] !== 'menunggu_verifikasi') {
                    throw new RuntimeException('Pembayaran hanya dapat diverifikasi saat berstatus Menunggu verifikasi.');
                }

                $u = $pdo->prepare("UPDATE pemesanan SET status_pembayaran = 'terverifikasi' WHERE id = ?");
                $u->execute([$id]);
                $pesanSukses = 'Pembayaran berhasil diverifikasi.';
            } elseif ($aksi === 'tolak_bayar') {
                if ($cur['status_pemesanan'] !== 'dikonfirmasi' || $cur['status_pembayaran'] !== 'menunggu_verifikasi') {
                    throw new RuntimeException('Pembayaran hanya dapat ditolak saat berstatus Menunggu verifikasi.');
                }

                $u = $pdo->prepare("UPDATE pemesanan SET status_pembayaran = 'ditolak' WHERE id = ?");
                $u->execute([$id]);
                $pesanSukses = 'Pembayaran ditolak. Pelanggan dapat mengirim ulang konfirmasi pembayaran.';
            } elseif ($aksi === 'catat_tunai') {
                if ($cur['status_pemesanan'] !== 'dikonfirmasi') {
                    throw new RuntimeException('Pesanan harus dikonfirmasi sebelum mencatat pembayaran tunai.');
                }
                if (!in_array($cur['status_pembayaran'], ['belum_dibayar', 'ditolak'], true)) {
                    throw new RuntimeException('Status pembayaran tidak valid untuk pencatatan tunai.');
                }

                $ins = $pdo->prepare(
                    "INSERT INTO pembayaran (pemesanan_id, metode, nama_pengirim, jumlah, tgl_bayar, catatan)
                     VALUES (?, 'tunai', ?, ?, ?, ?)"
                );
                $ins->execute([
                    $id,
                    $tunaiForm['nama_pengirim'],
                    (int) $jumlahTunai,
                    $tunaiForm['tgl_bayar'],
                    $tunaiForm['catatan'] !== '' ? $tunaiForm['catatan'] : null,
                ]);

                $u = $pdo->prepare("UPDATE pemesanan SET status_pembayaran = 'terverifikasi' WHERE id = ?");
                $u->execute([$id]);
                $pesanSukses = 'Pembayaran tunai berhasil dicatat dan terverifikasi.';
            } elseif ($aksi === 'selesai') {
                if ($cur['status_pemesanan'] !== 'dikonfirmasi' || $cur['status_pembayaran'] !== 'terverifikasi') {
                    throw new RuntimeException('Pesanan hanya dapat ditandai selesai setelah dikonfirmasi dan pembayaran terverifikasi.');
                }

                $u = $pdo->prepare("UPDATE pemesanan SET status_pemesanan = 'selesai' WHERE id = ?");
                $u->execute([$id]);
                $pesanSukses = 'Pesanan telah ditandai selesai.';
            } else {
                throw new RuntimeException('Aksi tidak dikenali.');
            }

            $pdo->commit();
            flash_set('sukses', $pesanSukses);
            redirect('/admin/pemesanan-detail.php?id=' . $id);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash_set('gagal', $ex instanceof RuntimeException ? $ex->getMessage() : 'Terjadi kesalahan saat memproses pesanan.');
            redirect('/admin/pemesanan-detail.php?id=' . $id);
        }
    }
}

$qBayar = $pdo->prepare('SELECT * FROM pembayaran WHERE pemesanan_id = ? ORDER BY created_at DESC, id DESC');
$qBayar->execute([$id]);
$riwayatBayar = $qBayar->fetchAll();

// Informasi ketersediaan saat menunggu konfirmasi
$infoKetersediaan = null;
$bentrokAtauPenuh = false;
if ($p['status_pemesanan'] === 'menunggu_konfirmasi') {
    if ($p['jenis'] === 'travel' && !empty($p['jadwal_id'])) {
        $sisaKursi = sisa_kursi($pdo, (int) $p['jadwal_id'], $p['tgl_mulai'], $id);
        $jadwalLewat = strtotime($p['tgl_mulai'] . ' ' . ($p['jam_berangkat'] ?? '00:00:00')) <= time();
        $bentrokAtauPenuh = (!$p['rute_aktif'] || !$p['jadwal_aktif'] || $jadwalLewat || (int) $p['jumlah_penumpang'] > $sisaKursi);
        $infoKetersediaan = 'Sisa kursi pada jadwal ini: ' . max(0, $sisaKursi)
            . ' (pesanan meminta ' . (int) $p['jumlah_penumpang'] . ' kursi).'
            . ($jadwalLewat ? ' Jadwal keberangkatan sudah lewat.' : '')
            . ((!$p['rute_aktif'] || !$p['jadwal_aktif']) ? ' Rute/jadwal nonaktif.' : '');
    } elseif ($p['jenis'] === 'rental' && !empty($p['kendaraan_id'])) {
        $bentrok = rental_bentrok($pdo, (int) $p['kendaraan_id'], $p['tgl_mulai'], $p['tgl_selesai'], $id);
        $tidakTersedia = (!$p['kendaraan_aktif'] || $p['status_kendaraan'] !== 'tersedia');
        $bentrokAtauPenuh = $bentrok || $tidakTersedia;
        if ($tidakTersedia) {
            $infoKetersediaan = 'Kendaraan sedang berstatus nonaktif atau tidak tersedia.';
        } elseif ($bentrok) {
            $infoKetersediaan = 'Terdeteksi bentrok dengan pesanan rental lain yang sudah dikonfirmasi pada tanggal tersebut.';
        } else {
            $infoKetersediaan = 'Kendaraan tersedia dan tidak bentrok pada tanggal sewa tersebut.';
        }
    }
}

$flash = flash_get();
$kode = $p['kode'] ?: sprintf('%s-%04d', $p['jenis'] === 'travel' ? 'TRV' : 'RNT', $p['id']);
$bisaInvoice = in_array($p['status_pemesanan'], ['dikonfirmasi', 'selesai'], true);

render_admin_header('Detail pemesanan ' . $kode, 'pemesanan');
?>

<nav class="small mb-3" aria-label="Navigasi halaman">
  <a href="<?= BASE_URL ?>/admin/pemesanan.php">&larr; Kembali ke daftar pemesanan</a>
</nav>

<?php if ($flash): ?>
  <div class="alert <?= $flash['tipe'] === 'sukses' ? 'alert-success' : 'alert-danger' ?> border-2 border-dark" role="alert">
    <?= e($flash['pesan']) ?>
  </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
  <div>
    <div class="small text-secondary">Kode pesanan</div>
    <h1 class="h3 mb-1 angka"><?= e($kode) ?></h1>
    <div class="small text-secondary">
      Dibuat: <?= e(format_tanggal($p['created_at'])) ?>
      <?php if (!empty($p['tgl_konfirmasi'])): ?>
        &middot; Dikonfirmasi: <?= e(format_tanggal($p['tgl_konfirmasi'])) ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2 align-items-center">
    <span class="badge-status <?= e(badge_pemesanan($p['status_pemesanan'])) ?>">
      <?= e(label_pemesanan($p['status_pemesanan'])) ?>
    </span>
    <span class="badge-status <?= e(badge_pembayaran($p['status_pembayaran'])) ?>">
      <?= e(label_pembayaran($p['status_pembayaran'], $p['status_pemesanan'])) ?>
    </span>
    <?php if ($bisaInvoice): ?>
      <a href="<?= BASE_URL ?>/invoice.php?id=<?= (int) $p['id'] ?>" class="btn btn-secondary btn-sm">Lihat invoice</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($infoKetersediaan !== null): ?>
  <div class="alert <?= $bentrokAtauPenuh ? 'alert-danger' : 'alert-warning' ?> border-2 border-dark mb-4" role="alert">
    <strong>Pengecekan ketersediaan:</strong> <?= e($infoKetersediaan) ?>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card-neo h-100">
      <h2 class="h5 mb-3">Data pelanggan</h2>
      <div class="mb-2">
        <div class="small text-secondary">Nama pemesan</div>
        <div class="fw-semibold"><?= e($p['nama_pemesan']) ?></div>
      </div>
      <div class="mb-2">
        <div class="small text-secondary">Telepon pemesan</div>
        <div class="angka"><?= e($p['telepon']) ?></div>
      </div>
      <div class="mb-3">
        <div class="small text-secondary">Akun terdaftar</div>
        <div><?= e($p['nama_akun']) ?></div>
        <div class="small text-secondary"><?= e($p['email_akun']) ?></div>
      </div>
      <a href="<?= BASE_URL ?>/admin/pelanggan-detail.php?id=<?= (int) $p['user_id'] ?>" class="btn btn-secondary btn-sm">
        Lihat profil pelanggan
      </a>
    </div>
  </div>

  <div class="col-md-5">
    <div class="card-neo h-100">
      <h2 class="h5 mb-3">Detail layanan</h2>
      <dl class="row mb-0">
        <dt class="col-sm-4">Jenis</dt>
        <dd class="col-sm-8"><?= $p['jenis'] === 'travel' ? 'Travel' : 'Rental kendaraan' ?></dd>

        <?php if ($p['jenis'] === 'travel'): ?>
          <dt class="col-sm-4">Rute</dt>
          <dd class="col-sm-8">
            <div class="fw-semibold"><?= e($p['nama_rute'] ?? '-') ?></div>
            <div class="small text-secondary"><?= e($p['titik_berangkat'] ?? '-') ?> &rarr; <?= e($p['tujuan'] ?? '-') ?></div>
          </dd>
          <dt class="col-sm-4">Tanggal</dt>
          <dd class="col-sm-8"><?= e(format_tanggal($p['tgl_mulai'])) ?></dd>
          <dt class="col-sm-4">Jam</dt>
          <dd class="col-sm-8 angka"><?= e(str_replace(':', '.', substr((string) ($p['jam_berangkat'] ?? ''), 0, 5))) ?></dd>
          <dt class="col-sm-4">Penumpang</dt>
          <dd class="col-sm-8"><?= (int) $p['jumlah_penumpang'] ?> orang</dd>
        <?php else: ?>
          <dt class="col-sm-4">Kendaraan</dt>
          <dd class="col-sm-8">
            <div class="fw-semibold"><?= e($p['nama_kendaraan'] ?? '-') ?></div>
            <div class="small text-secondary"><?= e($p['jenis_kendaraan'] ?? '-') ?> &middot; <?= (int) $p['kapasitas_kendaraan'] ?> penumpang</div>
          </dd>
          <dt class="col-sm-4">Tanggal sewa</dt>
          <dd class="col-sm-8">
            <?= e(format_tanggal($p['tgl_mulai'])) ?>
            <?= $p['tgl_mulai'] !== $p['tgl_selesai'] ? ' s.d. ' . e(format_tanggal($p['tgl_selesai'])) : '' ?>
            (<?= (int) $p['jumlah_satuan'] ?> hari)
          </dd>
          <dt class="col-sm-4">Keperluan</dt>
          <dd class="col-sm-8"><?= e($p['keperluan'] ?: '-') ?></dd>
        <?php endif; ?>

        <?php if (!empty($p['catatan'])): ?>
          <dt class="col-sm-4">Catatan</dt>
          <dd class="col-sm-8"><?= e($p['catatan']) ?></dd>
        <?php endif; ?>
      </dl>
    </div>
  </div>

  <div class="col-md-3">
    <div class="card-neo h-100 d-flex flex-column justify-content-between">
      <div>
        <h2 class="h5 mb-3">Rincian biaya</h2>
        <div class="small text-secondary">Tarif satuan</div>
        <div class="fw-semibold angka mb-2"><?= rupiah($p['tarif_satuan']) ?></div>
        <div class="small text-secondary">Jumlah</div>
        <div class="fw-semibold angka mb-3">
          <?= (int) $p['jumlah_satuan'] ?> <?= $p['jenis'] === 'travel' ? 'penumpang' : 'hari' ?>
        </div>
      </div>
      <div class="pt-3 border-top">
        <div class="small text-secondary">Total biaya</div>
        <div class="fs-4 fw-bold angka"><?= rupiah($p['total_biaya']) ?></div>
      </div>
    </div>
  </div>
</div>

<!-- Panel tindakan Admin sesuai status -->
<div class="card-neo mb-4">
  <h2 class="h5 mb-3">Tindakan pengelola</h2>

  <?php if ($p['status_pemesanan'] === 'menunggu_konfirmasi'): ?>
    <div class="d-flex flex-wrap gap-2">
      <form method="post" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="konfirmasi">
        <button type="submit" class="btn btn-primary">Konfirmasi pesanan</button>
      </form>

      <form method="post" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="tolak">
        <button type="submit" class="btn btn-danger"
                data-confirm="Tolak pemesanan ini? Status pesanan akan menjadi Dibatalkan.">
          Tolak
        </button>
      </form>
    </div>

  <?php elseif ($p['status_pemesanan'] === 'dikonfirmasi'): ?>
    <?php if ($p['status_pembayaran'] === 'menunggu_verifikasi'): ?>
      <p class="text-secondary mb-3">
        Pelanggan telah mengirim konfirmasi pembayaran. Periksa riwayat pembayaran di bawah sebelum memverifikasi.
      </p>
      <div class="d-flex flex-wrap gap-2">
        <form method="post" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="verifikasi_bayar">
          <button type="submit" class="btn btn-primary">Verifikasi pembayaran</button>
        </form>

        <form method="post" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="tolak_bayar">
          <button type="submit" class="btn btn-danger"
                  data-confirm="Tolak konfirmasi pembayaran ini? Pelanggan harus mengirim ulang bukti/data bayar.">
            Tolak bayar
          </button>
        </form>

        <form method="post" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="batalkan">
          <button type="submit" class="btn btn-secondary"
                  data-confirm="Batalkan pesanan ini?">
            Batalkan pesanan
          </button>
        </form>
      </div>

    <?php elseif (in_array($p['status_pembayaran'], ['belum_dibayar', 'ditolak'], true)): ?>
      <p class="text-secondary mb-3">
        Menunggu pembayaran pelanggan. Jika pelanggan membayar tunai langsung di loket, catat pembayaran tunai di bawah.
      </p>

      <form method="post" class="p-3 mb-3 rounded-1 border border-2 border-dark" style="background:var(--u-bg);" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="catat_tunai">
        <h3 class="h6 mb-3">Catat pembayaran tunai</h3>
        <div class="row g-3">
          <div class="col-md-4">
            <label for="nama_pengirim" class="form-label">Nama penyetor *</label>
            <input type="text" id="nama_pengirim" name="nama_pengirim"
                   class="form-control <?= isset($tunaiErrors['nama_pengirim']) ? 'is-invalid' : '' ?>"
                   value="<?= e($tunaiForm['nama_pengirim']) ?>" maxlength="100" required>
            <?php if (isset($tunaiErrors['nama_pengirim'])): ?>
              <div class="invalid-feedback"><?= e($tunaiErrors['nama_pengirim']) ?></div>
            <?php endif; ?>
          </div>
          <div class="col-md-4">
            <label for="jumlah" class="form-label">Nominal (Rp) *</label>
            <input type="number" id="jumlah" name="jumlah" min="1"
                   class="form-control angka <?= isset($tunaiErrors['jumlah']) ? 'is-invalid' : '' ?>"
                   value="<?= e($tunaiForm['jumlah']) ?>" required>
            <?php if (isset($tunaiErrors['jumlah'])): ?>
              <div class="invalid-feedback"><?= e($tunaiErrors['jumlah']) ?></div>
            <?php endif; ?>
          </div>
          <div class="col-md-4">
            <label for="tgl_bayar" class="form-label">Tanggal bayar *</label>
            <input type="date" id="tgl_bayar" name="tgl_bayar" max="<?= e(date('Y-m-d')) ?>"
                   class="form-control <?= isset($tunaiErrors['tgl_bayar']) ? 'is-invalid' : '' ?>"
                   value="<?= e($tunaiForm['tgl_bayar']) ?>" required>
            <?php if (isset($tunaiErrors['tgl_bayar'])): ?>
              <div class="invalid-feedback"><?= e($tunaiErrors['tgl_bayar']) ?></div>
            <?php endif; ?>
          </div>
          <div class="col-12">
            <label for="catatan_tunai" class="form-label">Catatan (opsional)</label>
            <input type="text" id="catatan_tunai" name="catatan"
                   class="form-control <?= isset($tunaiErrors['catatan']) ? 'is-invalid' : '' ?>"
                   value="<?= e($tunaiForm['catatan']) ?>" maxlength="255">
            <?php if (isset($tunaiErrors['catatan'])): ?>
              <div class="invalid-feedback"><?= e($tunaiErrors['catatan']) ?></div>
            <?php endif; ?>
          </div>
        </div>
        <div class="mt-3 d-flex flex-wrap gap-2">
          <button type="submit" class="btn btn-primary">Catat bayar tunai</button>
        </div>
      </form>

      <form method="post" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="batalkan">
        <button type="submit" class="btn btn-danger"
                data-confirm="Batalkan pesanan ini? Status pesanan akan menjadi Dibatalkan.">
          Batalkan pesanan
        </button>
      </form>

    <?php elseif ($p['status_pembayaran'] === 'terverifikasi'): ?>
      <p class="text-secondary mb-3">
        Pembayaran sudah terverifikasi. Tandai selesai setelah layanan perjalanan/rental tuntas dilaksanakan.
      </p>
      <div class="d-flex flex-wrap gap-2">
        <form method="post" class="d-inline">
          <?= csrf_field() ?>
          <input type="hidden" name="aksi" value="selesai">
          <button type="submit" class="btn btn-primary">Tandai selesai</button>
        </form>
        <a href="<?= BASE_URL ?>/invoice.php?id=<?= (int) $p['id'] ?>" class="btn btn-secondary">Lihat invoice</a>
      </div>
    <?php endif; ?>

  <?php elseif ($p['status_pemesanan'] === 'selesai'): ?>
    <p class="text-secondary mb-3">Pesanan ini sudah selesai.</p>
    <a href="<?= BASE_URL ?>/invoice.php?id=<?= (int) $p['id'] ?>" class="btn btn-secondary">Lihat invoice</a>

  <?php else: ?>
    <p class="text-secondary mb-0">Pesanan berstatus Dibatalkan. Tidak ada tindakan lanjutan.</p>
  <?php endif; ?>
</div>

<h2 class="h5 mb-3">Riwayat pembayaran</h2>
<?php if (empty($riwayatBayar)): ?>
  <div class="card-neo text-secondary">Belum ada catatan pembayaran untuk pesanan ini.</div>
<?php else: ?>
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Tanggal bayar</th>
          <th>Metode</th>
          <th>Pengirim / Penyetor</th>
          <th class="text-end">Nominal</th>
          <th>Catatan</th>
          <th>Dikirim pada</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($riwayatBayar as $b): ?>
          <tr>
            <td><?= e(format_tanggal($b['tgl_bayar'])) ?></td>
            <td><?= $b['metode'] === 'tunai' ? 'Tunai' : 'Transfer' ?></td>
            <td><?= e($b['nama_pengirim']) ?></td>
            <td class="text-end fw-semibold angka"><?= rupiah($b['jumlah']) ?></td>
            <td><?= e($b['catatan'] ?: '-') ?></td>
            <td class="small text-secondary"><?= e(format_tanggal($b['created_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php render_admin_footer(); ?>
