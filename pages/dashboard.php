<?php
// Page: Dashboard
// Fungsi: ringkasan kondisi gudang (lihat PAGES.md no. 2)
require_once __DIR__ . '/../includes/auth.php';

$today = today_db();
$range = [$today . ' 00:00:00', $today . ' 23:59:59'];

$totalBarang = (int)$pdo->query('SELECT COUNT(*) FROM barang')->fetchColumn();
$totalRak    = (int)$pdo->query('SELECT COUNT(*) FROM rak')->fetchColumn();

$stmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN tipe = 'masuk'  THEN jumlah ELSE 0 END), 0) AS masuk,
        COALESCE(SUM(CASE WHEN tipe = 'keluar' THEN jumlah ELSE 0 END), 0) AS keluar
     FROM transaksi
     WHERE waktu BETWEEN :dari AND :sampai"
);
$stmt->execute(['dari' => $range[0], 'sampai' => $range[1]]);
$hariIni = $stmt->fetch();

$menipis = $pdo->query(
    'SELECT id, nama_barang, kode_barcode, satuan, stok, stok_minimum
     FROM barang
     WHERE stok <= stok_minimum
     ORDER BY stok ASC, nama_barang ASC
     LIMIT 10'
)->fetchAll();

$aktivitas = $pdo->query(
    'SELECT t.tipe, t.jumlah, t.waktu, t.keterangan,
            b.nama_barang, b.satuan, u.nama AS nama_user, r.kode_rak
     FROM transaksi t
     JOIN barang b ON b.id = t.barang_id
     JOIN users u  ON u.id = t.user_id
     LEFT JOIN rak r ON r.id = t.rak_id
     ORDER BY t.waktu DESC, t.id DESC
     LIMIT 5'
)->fetchAll();

// Tombol pintas sesuai role: [halaman, judul, penjelasan singkat]
$pintas = array_values(array_filter([
    ['cari_barang.php',   'Cari barang',      'Tahu letak barang di rak mana',          ['admin', 'staf', 'atasan']],
    ['barang_keluar.php', 'Ambil barang',     'Catat setiap barang yang kamu ambil',    ['admin', 'staf']],
    ['barang_masuk.php',  'Terima barang',    'Catat kiriman yang baru datang',         ['admin', 'staf']],
    ['penempatan.php',    'Pindah barang',    'Catat barang yang dipindah ke rak lain', ['admin', 'staf']],
    ['laporan.php',       'Lihat laporan',    'Stok, transaksi, dan selisih',           ['admin', 'atasan']],
    ['scan_barcode.php',  'Scan barcode',     'Pakai scanner atau kamera HP',           ['atasan']],
], fn($p) => in_array(current_role(), $p[3], true)));

$page_title = 'Dashboard';
$page_css   = 'dashboard';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Halo, <?= e($_SESSION['nama'] ?? '') ?></h1>
      <p>Ringkasan gudang hari ini, <?= e(format_waktu($today, false)) ?>.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <div class="alert alert-info welcome" id="welcome" role="note">
    <strong>Karyawan baru?</strong> Baca <a href="panduan.php">Panduan Pemakaian</a> dulu: cara membaca kode rak dan langkah setiap pekerjaan.
    <button type="button" class="link-btn" id="welcome-tutup">Tutup</button>
  </div>

  <form class="card quick-search" method="get" action="cari_barang.php" role="search">
    <label for="quick-q" class="quick-search-label">Cari lokasi barang</label>
    <div class="quick-search-row">
      <input type="search" id="quick-q" name="q" class="input" placeholder="Ketik nama barang atau kode barcode..." autocomplete="off">
      <button type="submit" class="btn">Cari</button>
    </div>
  </form>

  <section aria-labelledby="pintas-title">
    <h2 id="pintas-title" class="section-title">Mau melakukan apa?</h2>
    <div class="pintas">
      <?php foreach ($pintas as [$href, $judul, $ket]): ?>
        <a class="pintas-item" href="<?= e($href) ?>">
          <span class="pintas-judul"><?= e($judul) ?></span>
          <span class="pintas-ket"><?= e($ket) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <h2 class="section-title">Kondisi gudang hari ini</h2>
  <section class="stat-grid" aria-label="Statistik">
    <div class="stat">
      <div class="stat-value"><?= angka($totalBarang) ?></div>
      <div class="stat-label">Jenis barang</div>
    </div>
    <div class="stat">
      <div class="stat-value"><?= angka($totalRak) ?></div>
      <div class="stat-label">Rak</div>
    </div>
    <div class="stat">
      <div class="stat-value"><?= angka($hariIni['masuk']) ?></div>
      <div class="stat-label">Barang masuk hari ini</div>
    </div>
    <div class="stat">
      <div class="stat-value"><?= angka($hariIni['keluar']) ?></div>
      <div class="stat-label">Barang keluar hari ini</div>
    </div>
    <div class="stat<?= count($menipis) > 0 ? ' is-warning' : '' ?>">
      <div class="stat-value"><?= angka(count($menipis)) ?></div>
      <div class="stat-label">Stok menipis</div>
    </div>
  </section>

  <div class="grid-2">
    <section class="card">
      <h2>5 aktivitas terakhir</h2>
      <?php if (!$aktivitas): ?>
        <p class="muted">Belum ada transaksi.</p>
      <?php else: ?>
        <ul class="activity">
          <?php foreach ($aktivitas as $a): ?>
            <li>
              <span class="badge <?= $a['tipe'] === 'masuk' ? 'badge-green' : 'badge-amber' ?>"><?= $a['tipe'] === 'masuk' ? 'Masuk' : 'Keluar' ?></span>
              <div>
                <div><strong><?= e($a['nama_user']) ?></strong>
                  <?= $a['tipe'] === 'masuk' ? 'menerima' : 'mengambil' ?>
                  <?= angka($a['jumlah']) ?> <?= e($a['satuan']) ?> <?= e($a['nama_barang']) ?>
                  <?php if ($a['kode_rak']): ?>
                    <?= $a['tipe'] === 'masuk' ? 'ke' : 'dari' ?> rak <code><?= e($a['kode_rak']) ?></code>
                  <?php endif; ?>
                </div>
                <div class="small muted"><?= e(format_waktu($a['waktu'])) ?><?= $a['keterangan'] ? ' · ' . e($a['keterangan']) : '' ?></div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card">
      <h2>Stok menipis</h2>
      <?php if (!$menipis): ?>
        <p class="muted">Semua stok masih aman.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table stack">
            <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Minimum</th></tr></thead>
            <tbody>
              <?php foreach ($menipis as $b): ?>
                <tr>
                  <td data-label="Barang"><?= e($b['nama_barang']) ?><br><span class="small muted"><?= e($b['kode_barcode']) ?></span></td>
                  <td data-label="Stok" class="num"><span class="badge <?= (int)$b['stok'] === 0 ? 'badge-red' : 'badge-amber' ?>"><?= angka($b['stok']) ?> <?= e($b['satuan']) ?></span></td>
                  <td data-label="Minimum" class="num"><?= angka($b['stok_minimum']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
