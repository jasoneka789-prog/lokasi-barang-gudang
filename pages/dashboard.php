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

// Tombol pintas sesuai role: [halaman, judul, keterangan singkat, role, warna, ikon svg]
$pintas = array_values(array_filter([
    ['cari_barang.php',   'Cari Barang',   'Cek lokasi rak',        ['admin', 'staf', 'atasan'], 'blue',   '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>'],
    ['barang_keluar.php', 'Ambil Barang',  'Catat pengambilan',     ['admin', 'staf'],           'amber',  '<path d="M12 15V3"/><path d="m8 7 4-4 4 4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>'],
    ['barang_masuk.php',  'Terima Barang', 'Catat kiriman masuk',   ['admin', 'staf'],           'green',  '<path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>'],
    ['penempatan.php',    'Pindah Rak',    'Atur posisi rak',       ['admin', 'staf'],           'indigo', '<path d="M16 3h5v5"/><path d="M8 3H3v5"/><path d="M12 22v-8.3a4 4 0 0 0-1.17-2.83L3 3"/><path d="m15 9 6-6"/>'],
    ['laporan.php',       'Laporan',       'Stok & transaksi',      ['admin', 'atasan'],         'purple', '<path d="M3 3v18h18"/><path d="m19 9-5 5-4-4-3 3"/>'],
    ['scan_barcode.php',  'Scan Barcode',  'Scanner / kamera HP',   ['atasan'],                  'cyan',   '<path d="M3 7V5a2 2 0 0 1 2-2h2"/><path d="M17 3h2a2 2 0 0 1 2 2v2"/><path d="M21 17v2a2 2 0 0 1-2 2h-2"/><path d="M7 21H5a2 2 0 0 1-2-2v-2"/><path d="M7 8v8"/><path d="M11 8v8"/><path d="M15 8v8"/>'],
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
      <p><?= e(format_waktu($today, false)) ?></p>
    </div>
  </header>

  <?php render_flash(); ?>

  <div class="alert alert-info welcome" id="welcome" role="note">
    <span><strong>Baru pertama pakai?</strong> <a href="panduan.php">Lihat panduan singkat</a></span>
    <button type="button" class="link-btn" id="welcome-tutup">Tutup</button>
  </div>

  <form class="card quick-search" method="get" action="cari_barang.php" role="search">
    <label for="quick-q" class="quick-search-label">Cari lokasi barang</label>
    <div class="quick-search-row">
      <div class="quick-input-wrap">
        <svg class="quick-input-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="search" id="quick-q" name="q" class="input" placeholder="Ketik nama barang atau scan barcode..." autocomplete="off">
      </div>
      <button type="submit" class="btn">Cari</button>
    </div>
  </form>

  <section aria-labelledby="pintas-title">
    <h2 id="pintas-title" class="section-title">Aksi Cepat</h2>
    <div class="pintas">
      <?php foreach ($pintas as [$href, $judul, $ket, $_roles, $warna, $ikon]): ?>
        <a class="pintas-item pintas--<?= e($warna) ?>" href="<?= e($href) ?>">
          <span class="pintas-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $ikon ?></svg>
          </span>
          <span class="pintas-text">
            <span class="pintas-judul"><?= e($judul) ?></span>
            <span class="pintas-ket"><?= e($ket) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <h2 class="section-title">Ringkasan Hari Ini</h2>
  <section class="stat-grid" aria-label="Statistik">
    <div class="stat stat--blue">
      <div class="stat-top">
        <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/></svg></span>
        <span class="stat-label">Jenis Barang</span>
      </div>
      <div class="stat-value"><?= angka($totalBarang) ?></div>
    </div>
    <div class="stat stat--indigo">
      <div class="stat-top">
        <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M3 15h18"/><path d="M9 3v18"/></svg></span>
        <span class="stat-label">Total Rak</span>
      </div>
      <div class="stat-value"><?= angka($totalRak) ?></div>
    </div>
    <div class="stat stat--green">
      <div class="stat-top">
        <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="m8 11 4 4 4-4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></span>
        <span class="stat-label">Masuk Hari Ini</span>
      </div>
      <div class="stat-value"><?= angka($hariIni['masuk']) ?></div>
    </div>
    <div class="stat stat--amber">
      <div class="stat-top">
        <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3"/><path d="m8 7 4-4 4 4"/><path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg></span>
        <span class="stat-label">Keluar Hari Ini</span>
      </div>
      <div class="stat-value"><?= angka($hariIni['keluar']) ?></div>
    </div>
    <div class="stat<?= count($menipis) > 0 ? ' is-warning' : '' ?>">
      <div class="stat-top">
        <span class="stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg></span>
        <span class="stat-label">Stok Menipis</span>
      </div>
      <div class="stat-value"><?= angka(count($menipis)) ?></div>
    </div>
  </section>

  <div class="grid-2">
    <section class="card">
      <div class="card-head">
        <h2>Aktivitas Terakhir</h2>
        <span class="badge badge-gray">5 terbaru</span>
      </div>
      <?php if (!$aktivitas): ?>
        <p class="muted">Belum ada transaksi.</p>
      <?php else: ?>
        <ul class="activity">
          <?php foreach ($aktivitas as $a): ?>
            <li>
              <span class="badge <?= $a['tipe'] === 'masuk' ? 'badge-green' : 'badge-amber' ?>"><?= $a['tipe'] === 'masuk' ? 'Masuk' : 'Keluar' ?></span>
              <div>
                <div class="activity-main">
                  <strong><?= e($a['nama_barang']) ?></strong>
                  <span class="activity-qty">· <?= angka($a['jumlah']) ?> <?= e($a['satuan']) ?></span>
                  <?php if ($a['kode_rak']): ?>
                    <code><?= e($a['kode_rak']) ?></code>
                  <?php endif; ?>
                </div>
                <div class="small muted"><?= e($a['nama_user']) ?> · <?= e(format_waktu($a['waktu'])) ?></div>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="card">
      <div class="card-head">
        <h2>Stok Menipis</h2>
        <?php if ($menipis): ?>
          <span class="badge badge-amber"><?= count($menipis) ?> item</span>
        <?php endif; ?>
      </div>
      <?php if (!$menipis): ?>
        <p class="muted">Semua stok masih aman.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table stack">
            <thead><tr><th>Barang</th><th class="num">Stok</th><th class="num">Min</th></tr></thead>
            <tbody>
              <?php foreach ($menipis as $b): ?>
                <tr>
                  <td data-label="Barang"><a href="barang_detail.php?id=<?= (int)$b['id'] ?>"><strong><?= e($b['nama_barang']) ?></strong></a><br><span class="small muted"><?= e($b['kode_barcode']) ?></span></td>
                  <td data-label="Stok" class="num"><span class="badge <?= (int)$b['stok'] === 0 ? 'badge-red' : 'badge-amber' ?>"><?= angka($b['stok']) ?> <?= e($b['satuan']) ?></span></td>
                  <td data-label="Min" class="num"><?= angka($b['stok_minimum']) ?></td>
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
