<?php
// Page: Scan Barcode
// Fungsi: cari barang lewat scanner USB atau kamera HP (lihat PAGES.md no. 7)
require_once __DIR__ . '/../includes/auth.php';

/**
 * Cari barang berdasarkan kode barcode beserta daftar lokasi raknya.
 *
 * @return array{barang: ?array<string, mixed>, lokasi: array<int, array<string, mixed>>}
 */
function cariBarangByBarcode(PDO $pdo, string $barcode): array
{
    $stmt = $pdo->prepare(
        'SELECT id, kode_barcode, nama_barang, kategori, satuan, stok, stok_minimum
         FROM barang
         WHERE kode_barcode = ?
         LIMIT 1'
    );
    $stmt->execute([$barcode]);
    $barang = $stmt->fetch() ?: null;

    if (!$barang) {
        return ['barang' => null, 'lokasi' => []];
    }

    $stmt = $pdo->prepare(
        'SELECT r.id, r.kode_rak, r.zona, r.baris, r.level, r.keterangan, p.jumlah
         FROM penempatan p
         JOIN rak r ON r.id = p.rak_id
         WHERE p.barang_id = ? AND p.jumlah > 0
         ORDER BY r.zona ASC, r.baris ASC, r.level ASC'
    );
    $stmt->execute([$barang['id']]);
    $lokasi = $stmt->fetchAll();

    foreach ($lokasi as &$lok) {
        $lok['penjelasan'] = jelaskan_rak((string)$lok['zona'], (string)$lok['baris'], (string)$lok['level']);
    }
    unset($lok);

    return ['barang' => $barang, 'lokasi' => $lokasi];
}

$bolehTransaksi = has_role('admin', 'staf');
$isAdmin        = has_role('admin');

// Endpoint AJAX: mengembalikan JSON jika ada parameter ?barcode=
if (isset($_GET['barcode'])) {
    header('Content-Type: application/json; charset=utf-8');
    $barcode = trim((string)$_GET['barcode']);

    if ($barcode === '') {
        http_response_code(400);
        echo json_encode([
            'ok'      => false,
            'found'   => false,
            'barcode' => '',
            'message' => 'Masukkan atau scan kode barcode terlebih dahulu.',
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    try {
        $hasil = cariBarangByBarcode($pdo, $barcode);
        if (!$hasil['barang']) {
            echo json_encode([
                'ok'           => true,
                'found'        => false,
                'barcode'      => $barcode,
                'message'      => 'Barang tidak ditemukan',
                'is_admin'     => $isAdmin,
                'can_transact' => $bolehTransaksi,
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }

        echo json_encode([
            'ok'           => true,
            'found'        => true,
            'barcode'      => $barcode,
            'barang'       => $hasil['barang'],
            'lokasi'       => $hasil['lokasi'],
            'is_admin'     => $isAdmin,
            'can_transact' => $bolehTransaksi,
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $ex) {
        http_response_code(500);
        echo json_encode([
            'ok'      => false,
            'found'   => false,
            'barcode' => $barcode,
            'message' => 'Gagal mengambil data barang.',
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

// Fallback render HTML jika halaman dibuka dengan ?kode=...
$kode   = trim((string)($_GET['kode'] ?? ''));
$barang = null;
$lokasi = [];
if ($kode !== '') {
    $hasil  = cariBarangByBarcode($pdo, $kode);
    $barang = $hasil['barang'];
    $lokasi = $hasil['lokasi'];
}

$page_title = 'Scan Barcode';
$page_css   = 'scan_barcode';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page scan-page"
      data-can-transact="<?= $bolehTransaksi ? '1' : '0' ?>"
      data-is-admin="<?= $isAdmin ? '1' : '0' ?>">
  <header class="page-header">
    <div>
      <h1>Scan Barcode</h1>
      <p>Arahkan scanner USB atau kamera HP ke barcode barang untuk melihat stok dan lokasi rak.</p>
    </div>
  </header>

  <?php render_cara_pakai('scan', [
      'Klik kotak input di bawah, lalu scan dengan alat scanner USB (otomatis mencari saat Enter) atau ketik kode lalu tekan Cari.',
      'Di HP atau perangkat berkamera, tekan Mulai Scan lalu arahkan kamera ke barcode. Tekan Stop untuk menutup kamera.',
      'Hasilnya menampilkan nama barang, kode barcode, kategori, stok, serta semua lokasi rak (zona, baris, level).',
      'Tekan Ambil di rak tujuan untuk langsung mencatat barang keluar.',
  ]); ?>

  <section class="card scan-card" aria-label="Scanner dan pencarian barcode">
    <form method="get" action="scan_barcode.php" id="scan-form" class="scan-form" autocomplete="off">
      <label for="kode" class="sr-only">Kode barcode</label>
      <input
        type="text"
        class="input scan-input"
        id="kode"
        name="kode"
        value="<?= e($kode) ?>"
        placeholder="Scan atau ketik kode barcode lalu tekan Enter"
        inputmode="text"
        autofocus
      >
      <div class="scan-actions">
        <button type="submit" class="btn" id="btn-cari">Cari</button>
        <button type="button" class="btn btn-light" id="btn-mulai-scan">Mulai Scan</button>
        <button type="button" class="btn btn-danger" id="btn-stop-scan" disabled>Stop</button>
      </div>
    </form>

    <div id="kamera-wrap" class="kamera-wrap" hidden>
      <div id="kamera" class="kamera-box"></div>
      <p class="small muted" id="kamera-status" aria-live="polite">Menyiapkan kamera...</p>
    </div>
  </section>

  <section id="scan-result" class="scan-result" aria-live="polite">
    <?php if ($kode !== '' && !$barang): ?>
      <div class="alert alert-error" role="alert">
        <strong>Barang tidak ditemukan.</strong>
        Barcode <code><?= e($kode) ?></code> tidak terdaftar.
        <?php if ($isAdmin): ?>
          <a href="data_barang.php">Tambahkan di Data Barang</a>.
        <?php else: ?>
          Hubungi admin untuk mendaftarkan barang ini.
        <?php endif; ?>
      </div>
    <?php elseif ($barang): ?>
      <?php $stokMenipis = (int)$barang['stok'] <= (int)$barang['stok_minimum']; ?>
      <section class="card hasil">
        <div class="hasil-head">
          <div class="hasil-info">
            <h2><?= e($barang['nama_barang']) ?></h2>
            <div class="hasil-meta">
              <code><?= e($barang['kode_barcode']) ?></code>
              <?php if (!empty($barang['kategori'])): ?>
                <span class="badge badge-blue"><?= e($barang['kategori']) ?></span>
              <?php endif; ?>
              <?php if ($stokMenipis): ?>
                <span class="badge badge-amber">Stok menipis</span>
              <?php endif; ?>
            </div>
          </div>
          <div class="hasil-stok">
            <div class="stat-value"><?= angka($barang['stok']) ?></div>
            <div class="stat-label"><?= e($barang['satuan']) ?> total</div>
          </div>
        </div>

        <?php if (!$lokasi): ?>
          <p class="alert alert-info">Barang ini belum ditempatkan di rak mana pun.</p>
        <?php else: ?>
          <h3 class="lokasi-title">Lokasi Rak (Zona, Baris, Level)</h3>
          <ul class="lokasi-list">
            <?php foreach ($lokasi as $l): ?>
              <li class="lokasi-item">
                <span class="rak-kode"><?= e($l['kode_rak']) ?></span>
                <div class="lokasi-detail">
                  <div class="lokasi-koordinat">
                    <span>Zona <strong><?= e($l['zona']) ?></strong></span>
                    <span>Baris <strong><?= e($l['baris']) ?></strong></span>
                    <span>Level <strong><?= e($l['level']) ?></strong></span>
                  </div>
                  <div class="small muted">
                    <?= e(jelaskan_rak((string)$l['zona'], (string)$l['baris'], (string)$l['level'])) ?>
                    · Isi <strong><?= angka($l['jumlah']) ?> <?= e($barang['satuan']) ?></strong>
                    <?= !empty($l['keterangan']) ? ' · ' . e($l['keterangan']) : '' ?>
                  </div>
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
            <a class="btn btn-light" href="barang_keluar.php?barang_id=<?= (int)$barang['id'] ?>">Barang keluar</a>
          <?php endif; ?>
        </div>
      </section>
    <?php endif; ?>
  </section>

  <section class="card riwayat-card" aria-labelledby="riwayat-title">
    <div class="card-head">
      <div>
        <h2 id="riwayat-title">Riwayat 5 Scan Terakhir</h2>
        <p class="small muted">Klik riwayat untuk mencari ulang kode barcode.</p>
      </div>
      <button type="button" class="link-btn small" id="btn-hapus-riwayat" hidden>Hapus riwayat</button>
    </div>
    <ul id="riwayat-list" class="riwayat-list">
      <li class="riwayat-empty muted small">Belum ada riwayat scan pada sesi ini.</li>
    </ul>
  </section>
</main>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" defer></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
