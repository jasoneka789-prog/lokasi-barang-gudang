<?php
// Page: Scan Barcode
// Fungsi: cari barang lewat scanner USB atau kamera HP (lihat PAGES.md no. 7)
require_once __DIR__ . '/../includes/auth.php';

$kode = trim((string)($_GET['kode'] ?? ''));
$barang = null;
$lokasi = [];
if ($kode !== '') {
    $stmt = $pdo->prepare('SELECT * FROM barang WHERE kode_barcode = ?');
    $stmt->execute([$kode]);
    $barang = $stmt->fetch() ?: null;
    if ($barang) {
        $stmt = $pdo->prepare(
            'SELECT r.id, r.kode_rak, r.zona, r.baris, r.level, r.keterangan, p.jumlah
             FROM penempatan p JOIN rak r ON r.id = p.rak_id
             WHERE p.barang_id = ? AND p.jumlah > 0
             ORDER BY r.zona, r.baris, r.level'
        );
        $stmt->execute([$barang['id']]);
        $lokasi = $stmt->fetchAll();
    }
}
$bolehTransaksi = has_role('admin', 'staf');

$page_title = 'Scan Barcode';
$page_css   = 'scan_barcode';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page scan-page">
  <header class="page-header">
    <div>
      <h1>Scan Barcode</h1>
      <p>Arahkan scanner ke barcode barang, atau pakai kamera HP.</p>
    </div>
  </header>

  <?php render_cara_pakai('scan', [
      'Klik kotak di bawah, lalu arahkan scanner ke barcode barang. Bisa juga ketik kodenya lalu tekan Enter.',
      'Di HP, tekan Pakai kamera lalu arahkan kamera ke barcode.',
      'Hasilnya: nama barang, stok, dan semua rak tempat barang disimpan.',
      'Tekan Ambil di rak yang dituju untuk langsung mencatat barang keluar.',
    ]); ?>

  <section class="card">
    <form method="get" id="scan-form" class="scan-form" autocomplete="off">
      <label for="kode" class="sr-only">Kode barcode</label>
      <input class="input scan-input" id="kode" name="kode" value="<?= e($kode) ?>" placeholder="Scan atau ketik kode barcode" autofocus>
      <button type="submit" class="btn">Cari</button>
      <button type="button" class="btn btn-light" id="btn-kamera">Pakai kamera</button>
    </form>
    <div id="kamera-wrap" class="kamera-wrap" hidden>
      <div id="kamera"></div>
      <p class="small muted" id="kamera-status" aria-live="polite">Menyiapkan kamera...</p>
      <button type="button" class="btn btn-light btn-sm" id="btn-tutup-kamera">Tutup kamera</button>
    </div>
  </section>

  <?php if ($kode !== '' && !$barang): ?>
    <div class="alert alert-error" role="alert">
      Barcode <strong><?= e($kode) ?></strong> tidak terdaftar.
      <?php if (has_role('admin')): ?>
        <a href="data_barang.php">Tambahkan di Data Barang</a>.
      <?php else: ?>
        Hubungi admin untuk mendaftarkan barang ini.
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if ($barang): ?>
    <section class="card hasil">
      <div class="hasil-head">
        <div>
          <h2><?= e($barang['nama_barang']) ?></h2>
          <p class="muted small"><code><?= e($barang['kode_barcode']) ?></code><?= $barang['kategori'] ? ' · ' . e($barang['kategori']) : '' ?></p>
        </div>
        <div class="hasil-stok">
          <div class="stat-value"><?= angka($barang['stok']) ?></div>
          <div class="stat-label"><?= e($barang['satuan']) ?> total</div>
        </div>
      </div>

      <?php if (!$lokasi): ?>
        <p class="alert alert-info">Barang ini belum ditempatkan di rak mana pun.</p>
      <?php else: ?>
        <h3 class="lokasi-title">Lokasi di gudang</h3>
        <ul class="lokasi-list">
          <?php foreach ($lokasi as $l): ?>
            <li>
              <span class="rak-kode"><?= e($l['kode_rak']) ?></span>
              <div class="lokasi-detail">
                <div><?= e(jelaskan_rak($l['zona'], $l['baris'], $l['level'])) ?></div>
                <div class="small muted">Isi <?= angka($l['jumlah']) ?> <?= e($barang['satuan']) ?><?= $l['keterangan'] ? ' · ' . e($l['keterangan']) : '' ?></div>
              </div>
              <?php if ($bolehTransaksi): ?>
                <a class="btn btn-sm" href="barang_keluar.php?barang_id=<?= (int)$barang['id'] ?>&amp;rak_id=<?= (int)$l['id'] ?>">Ambil</a>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>

      <div class="btn-group">
        <a class="btn btn-light" href="cari_barang.php?q=<?= e(urlencode($barang['kode_barcode'])) ?>">Lihat di Cari Barang</a>
        <?php if ($bolehTransaksi): ?>
          <a class="btn btn-light" href="barang_masuk.php?barang_id=<?= (int)$barang['id'] ?>">Catat barang masuk</a>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>
</main>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
