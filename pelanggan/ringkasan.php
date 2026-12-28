<?php
require __DIR__ . '/../includes/init.php';
require_role('pelanggan');

$pageTitle = 'Ringkasan pemesanan';
$activeMenu = 'layanan';

if (!function_exists('tgl_indo')) {
    function tgl_indo(string $tgl): string {
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
                  'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $d = new DateTime($tgl);
        return $d->format('j') . ' ' . $bulan[(int) $d->format('n')] . ' ' . $d->format('Y');
    }
}

/**
 * Susun data pesanan dari draf. SEMUA harga dan ketersediaan diambil ulang dari
 * database. Tarif, jumlah, dan total dari browser tidak pernah dipercaya.
 * Return: ['error' => string|null, 'data' => array]
 */
function susun_pesanan(PDO $pdo, array $d): array
{
    $gagal = fn(string $pesan): array => ['error' => $pesan, 'data' => []];
    $tglOk = function ($s): bool {
        $x = DateTime::createFromFormat('Y-m-d', (string) $s);
        return $x && $x->format('Y-m-d') === $s;
    };

    $mulai   = $d['tgl_mulai'] ?? '';
    $selesai = $d['tgl_selesai'] ?? '';
    if (!$tglOk($mulai) || !$tglOk($selesai) || $selesai < $mulai) {
        return $gagal('Tanggal pada draf tidak valid. Silakan isi ulang formulir.');
    }
    if ($mulai < date('Y-m-d')) {
        return $gagal('Tanggal pemesanan sudah lewat. Silakan pilih tanggal lain.');
    }

    $dasar = [
        'jenis'        => $d['jenis'] ?? '',
        'tgl_mulai'    => $mulai,
        'tgl_selesai'  => $selesai,
        'nama'         => (string) ($d['nama_pemesan'] ?? ''),
        'telepon'      => (string) ($d['telepon'] ?? ''),
        'catatan'      => (string) ($d['catatan'] ?? ''),
        'jadwal_id'    => null,
        'kendaraan_id' => null,
        'penumpang'    => null,
        'keperluan'    => null,
    ];

    if ($dasar['jenis'] === 'travel') {
        $q = $pdo->prepare(
            'SELECT j.id AS jadwal_id, j.jam_berangkat, r.id AS rute_id, r.nama, r.titik_berangkat, r.tujuan, r.tarif
               FROM jadwal_travel j
               JOIN rute_travel r ON r.id = j.rute_id
              WHERE j.id = ? AND r.id = ? AND j.is_aktif = 1 AND r.is_aktif = 1'
        );
        $q->execute([(int) ($d['jadwal_id'] ?? 0), (int) ($d['rute_id'] ?? 0)]);
        $r = $q->fetch();
        if (!$r) {
            return $gagal('Rute atau jadwal tidak lagi tersedia. Silakan pilih ulang.');
        }
        if (strtotime($mulai . ' ' . $r['jam_berangkat']) <= time()) {
            return $gagal('Jam keberangkatan pada tanggal ini sudah lewat.');
        }
        $jumlah = (int) ($d['jumlah_penumpang'] ?? 0);
        if ($jumlah < 1) {
            return $gagal('Jumlah penumpang minimal 1.');
        }
        $sisa = sisa_kursi($pdo, (int) $r['jadwal_id'], $mulai);
        if ($jumlah > $sisa) {
            return $gagal('Sisa kursi pada jadwal ini: ' . max(0, $sisa) . '.');
        }

        return [
            'error' => null,
            'data'  => array_merge($dasar, [
                'jadwal_id' => (int) $r['jadwal_id'],
                'penumpang' => $jumlah,
                'judul'     => $r['nama'],
                'sub'       => $r['titik_berangkat'] . ' → ' . $r['tujuan'],
                'jam'       => str_replace(':', '.', substr($r['jam_berangkat'], 0, 5)),
                'tarif'     => (int) $r['tarif'],
                'jumlah'    => $jumlah,
                'satuan'    => 'penumpang',
                'total'     => (int) $r['tarif'] * $jumlah,
                'url_ubah'  => BASE_URL . '/pelanggan/pesan-travel.php?rute=' . (int) $r['rute_id'],
            ]),
        ];
    }

    if ($dasar['jenis'] === 'rental') {
        $q = $pdo->prepare('SELECT * FROM kendaraan WHERE id = ? AND is_aktif = 1');
        $q->execute([(int) ($d['kendaraan_id'] ?? 0)]);
        $k = $q->fetch();
        if (!$k || $k['status'] !== 'tersedia') {
            return $gagal('Kendaraan tidak lagi tersedia. Silakan pilih kendaraan lain.');
        }
        if (rental_bentrok($pdo, (int) $k['id'], $mulai, $selesai)) {
            return $gagal('Kendaraan sudah dipesan pada tanggal tersebut. Pilih tanggal lain.');
        }
        $hari = jumlah_hari($mulai, $selesai);

        return [
            'error' => null,
            'data'  => array_merge($dasar, [
                'kendaraan_id' => (int) $k['id'],
                'keperluan'    => (string) ($d['keperluan'] ?? ''),
                'judul'        => $k['nama'],
                'sub'          => $k['jenis'] . ' · ' . (int) $k['kapasitas'] . ' penumpang',
                'jam'          => null,
                'tarif'        => (int) $k['tarif_per_hari'],
                'jumlah'       => $hari,
                'satuan'       => 'hari',
                'total'        => (int) $k['tarif_per_hari'] * $hari,
                'url_ubah'     => BASE_URL . '/pelanggan/pesan-rental.php?kendaraan=' . (int) $k['id'],
            ]),
        ];
    }

    return $gagal('Draf pemesanan tidak ditemukan. Silakan pilih layanan terlebih dahulu.');
}

// Tanpa draf, kembali ke daftar layanan
if (empty($_SESSION['draft']) || !is_array($_SESSION['draft'])) {
    redirect('/layanan.php');
}

$hasil = susun_pesanan($pdo, $_SESSION['draft']);
$p = $hasil['data'];
$pesanError = $hasil['error'];

// Kirim pesanan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pesanError === null) {
    csrf_check();

    try {
        $pdo->beginTransaction();

        $q = $pdo->prepare(
            'INSERT INTO pemesanan
               (user_id, jenis, nama_pemesan, telepon, jadwal_id, kendaraan_id, tgl_mulai, tgl_selesai,
                jumlah_penumpang, keperluan, catatan, tarif_satuan, jumlah_satuan, total_biaya)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $q->execute([
            $_SESSION['user']['id'],
            $p['jenis'],
            $p['nama'],
            $p['telepon'],
            $p['jadwal_id'],
            $p['kendaraan_id'],
            $p['tgl_mulai'],
            $p['tgl_selesai'],
            $p['penumpang'],
            $p['keperluan'],
            $p['catatan'] !== '' ? $p['catatan'] : null,
            $p['tarif'],
            $p['jumlah'],
            $p['total'],
        ]);

        $id = (int) $pdo->lastInsertId();
        $kode = ($p['jenis'] === 'travel' ? 'TRV' : 'RNT') . '-' . date('Ymd') . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);

        $pdo->prepare('UPDATE pemesanan SET kode = ? WHERE id = ?')->execute([$kode, $id]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pesanError = 'Pemesanan belum dapat dikirim. Silakan coba lagi.';
    }

    if ($pesanError === null) {
        unset($_SESSION['draft']);
        $_SESSION['flash_sukses'] = 'Pemesanan berhasil dikirim. Kode pesanan Anda: ' . $kode . '.';
        redirect('/pelanggan/pesanan-detail.php?id=' . $id);
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="container">
  <div class="form-narrow">
    <h1 class="h3 mb-3">Ringkasan pemesanan</h1>

    <?php if ($pesanError !== null): ?>
      <div class="alert alert-danger border-2 border-dark" role="alert"><?= e($pesanError) ?></div>
      <div class="d-flex gap-2">
        <?php if (!empty($p['url_ubah'])): ?>
          <a href="<?= e($p['url_ubah']) ?>" class="btn btn-secondary">Ubah data</a>
        <?php endif; ?>
        <a href="<?= BASE_URL ?>/layanan.php" class="btn btn-primary">Kembali ke layanan</a>
      </div>
    <?php else: ?>
      <div class="card-neo">
        <div class="mb-3 pb-3 border-bottom">
          <span class="badge-status badge-plain mb-2"><?= $p['jenis'] === 'travel' ? 'Travel' : 'Rental kendaraan' ?></span>
          <div class="fw-bold fs-5"><?= e($p['judul']) ?></div>
          <div class="small text-secondary"><?= e($p['sub']) ?></div>
        </div>

        <dl class="row mb-3">
          <?php if ($p['jenis'] === 'travel'): ?>
            <dt class="col-sm-5">Tanggal berangkat</dt>
            <dd class="col-sm-7"><?= e(tgl_indo($p['tgl_mulai'])) ?></dd>
            <dt class="col-sm-5">Jam berangkat</dt>
            <dd class="col-sm-7 angka"><?= e($p['jam']) ?></dd>
            <dt class="col-sm-5">Jumlah penumpang</dt>
            <dd class="col-sm-7"><?= (int) $p['jumlah'] ?> orang</dd>
          <?php else: ?>
            <dt class="col-sm-5">Tanggal mulai</dt>
            <dd class="col-sm-7"><?= e(tgl_indo($p['tgl_mulai'])) ?></dd>
            <dt class="col-sm-5">Tanggal kembali</dt>
            <dd class="col-sm-7"><?= e(tgl_indo($p['tgl_selesai'])) ?></dd>
            <dt class="col-sm-5">Durasi</dt>
            <dd class="col-sm-7"><?= (int) $p['jumlah'] ?> hari</dd>
            <dt class="col-sm-5">Keperluan</dt>
            <dd class="col-sm-7"><?= e($p['keperluan']) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-5">Nama pemesan</dt>
          <dd class="col-sm-7"><?= e($p['nama']) ?></dd>
          <dt class="col-sm-5">Telepon</dt>
          <dd class="col-sm-7"><?= e($p['telepon']) ?></dd>
          <?php if ($p['catatan'] !== ''): ?>
            <dt class="col-sm-5">Catatan</dt>
            <dd class="col-sm-7"><?= e($p['catatan']) ?></dd>
          <?php endif; ?>
        </dl>

        <div class="d-flex justify-content-between small mb-1">
          <span><?= rupiah($p['tarif']) ?> &times; <?= (int) $p['jumlah'] ?> <?= e($p['satuan']) ?></span>
        </div>
        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
          <span class="fw-bold">Total estimasi</span>
          <span class="fw-bold fs-4 angka"><?= rupiah($p['total']) ?></span>
        </div>

        <p class="small text-secondary mt-3 mb-3">
          Pesanan akan diperiksa Admin lebih dulu. Instruksi pembayaran muncul setelah pesanan dikonfirmasi.
        </p>

        <form method="post" class="d-flex flex-wrap justify-content-between align-items-center gap-2">
          <?= csrf_field() ?>
          <a href="<?= e($p['url_ubah']) ?>" class="btn btn-secondary">Ubah data</a>
          <button type="submit" class="btn btn-primary">Kirim pemesanan</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>