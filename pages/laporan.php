<?php
// Page: Laporan
// Fungsi: laporan stok, isi rak, transaksi per periode, ringkasan bulanan, export CSV, cetak (lihat PAGES.md no. 10)
$allowed_roles = ['admin', 'atasan'];
require_once __DIR__ . '/../includes/auth.php';

$jenisList = [
    'stok'      => 'Stok per barang',
    'rak'       => 'Stok per rak',
    'transaksi' => 'Transaksi',
    'bulanan'   => 'Ringkasan bulanan',
];
$jenis = array_key_exists($_GET['jenis'] ?? '', $jenisList) ? $_GET['jenis'] : 'stok';

$dari      = date_input($_GET['dari'] ?? '') ?? date('Y-m-01', strtotime(today_db()));
$sampai    = date_input($_GET['sampai'] ?? '') ?? today_db();
$barangF   = int_input($_GET['barang'] ?? '');
$userF     = int_input($_GET['pengambil'] ?? '');
$tipeF     = in_array($_GET['tipe'] ?? '', ['masuk', 'keluar'], true) ? $_GET['tipe'] : '';
$tahun     = int_input($_GET['tahun'] ?? '') ?? (int)substr(today_db(), 0, 4);
$cari = trim((string)($_GET['cari'] ?? ''));
$kolom = [];
$baris = [];

if ($jenis === 'stok') {
    $kolom = ['Kode barcode', 'Nama barang', 'Kategori', 'Satuan', 'Stok tercatat', 'Jumlah di rak', 'Selisih', 'Stok minimum', 'Status'];
    $rows = $pdo->query(
        'SELECT b.kode_barcode, b.nama_barang, b.kategori, b.satuan, b.stok, b.stok_minimum,
                COALESCE(SUM(p.jumlah), 0) AS di_rak
         FROM barang b LEFT JOIN penempatan p ON p.barang_id = b.id
         GROUP BY b.id, b.kode_barcode, b.nama_barang, b.kategori, b.satuan, b.stok, b.stok_minimum
         ORDER BY b.nama_barang'
    )->fetchAll();
    foreach ($rows as $r) {
        $selisih = (int)$r['stok'] - (int)$r['di_rak'];
        $status = $selisih !== 0 ? 'Selisih' : ((int)$r['stok'] <= (int)$r['stok_minimum'] ? 'Menipis' : 'Aman');
        $baris[] = [$r['kode_barcode'], $r['nama_barang'], (string)$r['kategori'], $r['satuan'], (int)$r['stok'], (int)$r['di_rak'], $selisih, (int)$r['stok_minimum'], $status];
    }
    if ($cari !== '') {
        $needle = mb_strtolower($cari);
        $baris = array_values(array_filter($baris, static function ($b) use ($needle) {
            return str_contains(mb_strtolower((string)$b[0]), $needle)
                || str_contains(mb_strtolower((string)$b[1]), $needle)
                || str_contains(mb_strtolower((string)$b[2]), $needle);
        }));
    }
} elseif ($jenis === 'rak') {
    $kolom = ['Kode rak', 'Zona', 'Baris', 'Level', 'Barang', 'Jumlah', 'Satuan'];
    $rows = $pdo->query(
        'SELECT r.kode_rak, r.zona, r.baris, r.level, b.nama_barang, p.jumlah, b.satuan
         FROM rak r
         LEFT JOIN penempatan p ON p.rak_id = r.id AND p.jumlah > 0
         LEFT JOIN barang b ON b.id = p.barang_id
         ORDER BY r.zona, r.baris, r.level, b.nama_barang'
    )->fetchAll();
    foreach ($rows as $r) {
        $baris[] = [$r['kode_rak'], $r['zona'], $r['baris'], $r['level'], $r['nama_barang'] ?? '(kosong)', $r['jumlah'] === null ? 0 : (int)$r['jumlah'], (string)$r['satuan']];
    }
} elseif ($jenis === 'transaksi') {
    $kolom = ['Waktu', 'Tipe', 'Kode barcode', 'Barang', 'Jumlah', 'Satuan', 'Berat (kg)', 'Rak', 'Petugas', 'Keterangan'];
    $where = ['t.waktu BETWEEN :dari AND :sampai'];
    $params = ['dari' => $dari . ' 00:00:00', 'sampai' => $sampai . ' 23:59:59'];
    if ($barangF) { $where[] = 't.barang_id = :barang'; $params['barang'] = $barangF; }
    if ($userF)   { $where[] = 't.user_id = :uid';      $params['uid'] = $userF; }
    if ($tipeF)   { $where[] = 't.tipe = :tipe';        $params['tipe'] = $tipeF; }
    if ($cari !== '') {
        // Tiap placeholder dipakai sekali, dan tanda % _ dari input diperlakukan sebagai huruf biasa
        $where[] = "(b.kode_barcode LIKE :cari1 ESCAPE '!' OR b.nama_barang LIKE :cari2 ESCAPE '!' OR COALESCE(t.keterangan, '') LIKE :cari3 ESCAPE '!')";
        $likeCari = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari) . '%';
        $params['cari1'] = $likeCari;
        $params['cari2'] = $likeCari;
        $params['cari3'] = $likeCari;
    }
    $stmt = $pdo->prepare(
        'SELECT t.waktu, t.tipe, b.kode_barcode, b.nama_barang, t.jumlah, b.satuan, t.berat, r.kode_rak, u.nama, t.keterangan
         FROM transaksi t
         JOIN barang b ON b.id = t.barang_id
         JOIN users u ON u.id = t.user_id
         LEFT JOIN rak r ON r.id = t.rak_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY t.waktu DESC, t.id DESC'
    );
    $stmt->execute($params);
    foreach ($stmt as $r) {
        $baris[] = [$r['waktu'], ucfirst($r['tipe']), $r['kode_barcode'], $r['nama_barang'], (int)$r['jumlah'], $r['satuan'],
            $r['berat'] === null ? '' : (float)$r['berat'], (string)$r['kode_rak'], $r['nama'], (string)$r['keterangan']];
    }
} else {
    $kolom = ['Bulan', 'Transaksi masuk', 'Unit masuk', 'Transaksi keluar', 'Unit keluar', 'Berat keluar (kg)'];
    $stmt = $pdo->prepare(
        "SELECT SUBSTR(waktu, 1, 7) AS bulan,
                SUM(CASE WHEN tipe = 'masuk' THEN 1 ELSE 0 END) AS trx_masuk,
                SUM(CASE WHEN tipe = 'masuk' THEN jumlah ELSE 0 END) AS unit_masuk,
                SUM(CASE WHEN tipe = 'keluar' THEN 1 ELSE 0 END) AS trx_keluar,
                SUM(CASE WHEN tipe = 'keluar' THEN jumlah ELSE 0 END) AS unit_keluar,
                SUM(CASE WHEN tipe = 'keluar' THEN COALESCE(berat, 0) ELSE 0 END) AS berat_keluar
         FROM transaksi
         WHERE waktu BETWEEN :dari AND :sampai
         GROUP BY SUBSTR(waktu, 1, 7)
         ORDER BY bulan"
    );
    $stmt->execute(['dari' => $tahun . '-01-01 00:00:00', 'sampai' => $tahun . '-12-31 23:59:59']);
    $namaBulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    foreach ($stmt as $r) {
        $label = $namaBulan[(int)substr($r['bulan'], 5, 2) - 1] . ' ' . substr($r['bulan'], 0, 4);
        $baris[] = [$label, (int)$r['trx_masuk'], (int)$r['unit_masuk'], (int)$r['trx_keluar'], (int)$r['unit_keluar'], round((float)$r['berat_keluar'], 2)];
    }
}

// Export CSV (titik koma sebagai pemisah supaya langsung rapi di Excel Indonesia)
if (($_GET['export'] ?? '') === 'csv') {
    $nama = 'laporan-' . $jenis . '-' . today_db() . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nama . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $kolom, ';');
    foreach ($baris as $b) {
        // Cegah formula injection di Excel
        $b = array_map(fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $b);
        fputcsv($out, $b, ';');
    }
    fclose($out);
    exit;
}

// Ringkasan di atas tabel
$ringkasan = [];
if ($jenis === 'stok') {
    $ringkasan = [
        ['Jenis barang', count($baris)],
        ['Stok menipis', count(array_filter($baris, fn($b) => $b[8] === 'Menipis'))],
        ['Ada selisih', count(array_filter($baris, fn($b) => $b[8] === 'Selisih'))],
    ];
} elseif ($jenis === 'transaksi') {
    $ringkasan = [
        ['Transaksi', count($baris)],
        ['Unit masuk', array_sum(array_map(fn($b) => $b[1] === 'Masuk' ? $b[4] : 0, $baris))],
        ['Unit keluar', array_sum(array_map(fn($b) => $b[1] === 'Keluar' ? $b[4] : 0, $baris))],
    ];
}

$totalBaris = [];
if ($jenis === 'transaksi' && $baris) {
    $totalBaris = [
        'Total', // kolom 0: Waktu
        '',      // kolom 1: Tipe
        '',      // kolom 2: Kode barcode
        '',      // kolom 3: Barang
        array_sum(array_column($baris, 4)), // kolom 4: Jumlah
        '',      // kolom 5: Satuan
        array_sum(array_map(fn($b) => (float)($b[6] ?: 0), $baris)), // kolom 6: Berat (kg)
        '',      // kolom 7: Rak
        '',      // kolom 8: Petugas
        '',      // kolom 9: Keterangan
    ];
} elseif ($jenis === 'bulanan' && $baris) {
    $totalBaris = [
        'Total Setahun',                    // kolom 0: Bulan
        array_sum(array_column($baris, 1)), // kolom 1: Transaksi masuk
        array_sum(array_column($baris, 2)), // kolom 2: Unit masuk
        array_sum(array_column($baris, 3)), // kolom 3: Transaksi keluar
        array_sum(array_column($baris, 4)), // kolom 4: Unit keluar
        array_sum(array_column($baris, 5)), // kolom 5: Berat keluar (kg)
    ];
}

$barangList = $pdo->query('SELECT id, nama_barang FROM barang ORDER BY nama_barang')->fetchAll();
$userList   = $pdo->query('SELECT id, nama FROM users ORDER BY nama')->fetchAll();
$numCols = ['Stok tercatat', 'Jumlah di rak', 'Selisih', 'Stok minimum', 'Jumlah', 'Berat (kg)', 'Transaksi masuk', 'Unit masuk', 'Transaksi keluar', 'Unit keluar', 'Berat keluar (kg)'];
$csvUrl = '?' . http_build_query(array_merge($_GET, ['jenis' => $jenis, 'export' => 'csv']));

$page_title = 'Laporan';
$page_css   = 'laporan';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Laporan</h1>
      <p><?= e($jenisList[$jenis]) ?> · dibuat <?= e(format_waktu(now_db())) ?> oleh <?= e($_SESSION['nama'] ?? '') ?></p>
    </div>
    <div class="btn-group no-print">
      <a class="btn btn-light" href="<?= e($csvUrl) ?>">Export CSV (Excel)</a>
      <button type="button" class="btn btn-light" id="btn-cetak">Cetak</button>
    </div>
  </header>

  <nav class="tabs no-print" aria-label="Jenis laporan">
    <?php foreach ($jenisList as $key => $label): ?>
      <a href="?jenis=<?= e($key) ?>"<?= $key === $jenis ? ' class="is-active" aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>

  <section class="card">
    <?php if ($jenis === 'transaksi'): ?>   
      <form class="toolbar" method="get">
        <input type="hidden" name="jenis" value="transaksi">
        <div class="field"><label for="dari">Dari</label><input class="input" type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
        <div class="field"><label for="sampai">Sampai</label><input class="input" type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="field">
          <label for="tipe">Tipe</label>
          <select class="select" id="tipe" name="tipe">
            <option value="">Semua</option>
            <option value="masuk"<?= $tipeF === 'masuk' ? ' selected' : '' ?>>Masuk</option>
            <option value="keluar"<?= $tipeF === 'keluar' ? ' selected' : '' ?>>Keluar</option>
          </select>
        </div>
        <div class="field">
          <label for="barang">Barang</label>
          <select class="select" id="barang" name="barang">
            <option value="">Semua</option>
            <?php foreach ($barangList as $b): ?>
              <option value="<?= (int)$b['id'] ?>"<?= (int)$b['id'] === $barangF ? ' selected' : '' ?>><?= e($b['nama_barang']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="pengambil">Petugas / pengambil</label>
          <select class="select" id="pengambil" name="pengambil">
            <option value="">Semua</option>
            <?php foreach ($userList as $u): ?>
              <option value="<?= (int)$u['id'] ?>"<?= (int)$u['id'] === $userF ? ' selected' : '' ?>><?= e($u['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="cari">Cari barang / barcode</label>
          <input class="input" type="search" id="cari" name="cari" value="<?= e($cari) ?>" placeholder="Nama, barcode, ket...">
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
        <a href="?jenis=transaksi" class="btn btn-light">Reset</a>
      </form>
      <p class="print-only">Periode <?= e(format_waktu($dari, false)) ?> s.d. <?= e(format_waktu($sampai, false)) ?></p>
    <?php elseif ($jenis === 'bulanan'): ?>
      <form class="toolbar" method="get">
        <input type="hidden" name="jenis" value="bulanan">
        <div class="field">
          <label for="tahun">Tahun</label>
          <input class="input" type="number" id="tahun" name="tahun" min="2000" max="2100" value="<?= (int)$tahun ?>">
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
        <a href="?jenis=bulanan" class="btn btn-light">Reset</a>
      </form>
      <p class="print-only">Tahun <?= (int)$tahun ?></p>
      <?php elseif ($jenis === 'stok'): ?>
          <form class="toolbar" method="get">
            <input type="hidden" name="jenis" value="stok">
            <div class="field">
              <label for="cari-stok">Cari barang / barcode</label>
              <input class="input" type="search" id="cari-stok" name="cari" value="<?= e($cari) ?>" placeholder="Nama, barcode, kategori...">
            </div>
            <button type="submit" class="btn btn-light">Cari</button>
            <a href="?jenis=stok" class="btn btn-light">Reset</a>
          </form>
          <p class="small muted">"Selisih" = stok tercatat berbeda dengan total isi rak. Periksa ke gudang lalu rapikan lewat Penempatan Barang.</p>
        <?php endif; ?>

    <?php if ($ringkasan): ?>
      <div class="stat-grid">
        <?php foreach ($ringkasan as [$label, $nilai]): ?>
          <div class="stat<?= in_array($label, ['Stok menipis', 'Ada selisih'], true) && $nilai > 0 ? ' is-warning' : '' ?>">
            <div class="stat-value"><?= angka($nilai) ?></div>
            <div class="stat-label"><?= e($label) ?></div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="table-wrap">
      <table class="table stack laporan-table">
        <thead>
          <tr><?php foreach ($kolom as $k): ?><th<?= in_array($k, $numCols, true) ? ' class="num"' : '' ?>><?= e($k) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php if (!$baris): ?>
            <tr><td colspan="<?= count($kolom) ?>" class="table-empty">Tidak ada data untuk filter ini.</td></tr>
          <?php endif; ?>
          <?php foreach ($baris as $b): ?>
            <tr>
              <?php foreach ($b as $i => $v): ?>
                <?php $k = $kolom[$i]; $isNum = in_array($k, $numCols, true); ?>
                <td data-label="<?= e($k) ?>"<?= $isNum ? ' class="num"' : '' ?>>
                  <?php if ($k === 'Status'): ?>
                    <span class="badge <?= $v === 'Aman' ? 'badge-green' : ($v === 'Menipis' ? 'badge-amber' : 'badge-red') ?>"><?= e($v) ?></span>
                  <?php elseif ($k === 'Selisih' && $v !== 0): ?>
                    <strong class="text-red"><?= $v > 0 ? '+' : '' ?><?= angka($v) ?></strong>
                  <?php elseif ($k === 'Waktu'): ?>
                    <?= e(format_waktu($v)) ?>
                  <?php elseif ($isNum && $v !== ''): ?>
                    <?= angka($v, is_float($v) ? 2 : 0) ?>
                  <?php else: ?>
                    <?= e($v === '' ? '-' : $v) ?>
                  <?php endif; ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if ($totalBaris): ?>
          <tfoot>
            <tr>
              <?php foreach ($totalBaris as $i => $val): ?>
                <?php $k = $kolom[$i]; $isNum = in_array($k, $numCols, true); ?>
                <th<?= $isNum ? ' class="num"' : '' ?>>
                  <?php if ($val === ''): ?>
                    &nbsp;
                  <?php elseif ($isNum): ?>
                    <?= angka($val, is_float($val) ? 2 : 0) ?>
                  <?php else: ?>
                    <?= e($val) ?>
                  <?php endif; ?>
                </th>
              <?php endforeach; ?>
            </tr>
          </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
