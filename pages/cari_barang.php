<?php
// Page: Cari Barang
// Penanggung jawab: (isi nama)
// Fungsi: lihat PAGES.md
require_once __DIR__ . '/../includes/auth.php';

/**
 * Cari barang beserta lokasi raknya berdasarkan nama barang atau kode barcode.
 *
 * @return array<int, array<string, mixed>>
 */
function cariBarang(PDO $pdo, string $keyword): array
{
    $sql = '
        SELECT
            b.id,
            b.nama_barang,
            b.kode_barcode,
            b.satuan,
            CASE WHEN p.id IS NULL THEN b.stok ELSE p.jumlah END AS stok, -- jumlah di rak tsb
            r.zona,
            r.baris,
            r.level
        FROM barang b
        LEFT JOIN penempatan p ON p.barang_id = b.id
        LEFT JOIN rak r ON r.id = p.rak_id
    ';

    $params = [];
    if ($keyword !== '') {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $keyword);
        $like = '%' . $escaped . '%';
        $sql .= "
            WHERE b.nama_barang LIKE :kw_nama ESCAPE '!'
               OR b.kode_barcode LIKE :kw_barcode ESCAPE '!'
               OR r.kode_rak LIKE :kw_rak ESCAPE '!'
        ";
        $params = [
            ':kw_nama' => $like,
            ':kw_barcode' => $like,
            ':kw_rak' => $like,
        ];
    }

    $sql .= ' ORDER BY b.nama_barang ASC, r.zona ASC, r.baris ASC, r.level ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Ambil gambaran peta zona (A, B, C, ...) beserta rak dan isi barangnya.
 *
 * @return array<string, array<string, array<string, mixed>>>
 */
function petaGudang(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT r.kode_rak, r.zona, r.baris, r.level, r.keterangan,
                b.nama_barang, b.satuan, p.jumlah
         FROM rak r
         LEFT JOIN penempatan p ON p.rak_id = r.id AND p.jumlah > 0
         LEFT JOIN barang b ON b.id = p.barang_id
         ORDER BY r.zona ASC, r.baris ASC, r.level ASC, b.nama_barang ASC'
    )->fetchAll();

    $zones = [];
    foreach ($rows as $row) {
        $z = (string)$row['zona'];
        $kode = (string)$row['kode_rak'];
        if (!isset($zones[$z][$kode])) {
            $zones[$z][$kode] = [
                'kode_rak'   => $kode,
                'baris'      => $row['baris'],
                'level'      => $row['level'],
                'keterangan' => $row['keterangan'],
                'items'      => [],
            ];
        }
        if ($row['nama_barang'] !== null) {
            $zones[$z][$kode]['items'][] = [
                'nama'   => $row['nama_barang'],
                'jumlah' => (int)$row['jumlah'],
                'satuan' => $row['satuan'],
            ];
        }
    }
    return $zones;
}

$keyword = trim((string)($_GET['q'] ?? ''));

if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $items = cariBarang($pdo, $keyword);
        echo json_encode([
            'ok' => true,
            'items' => $items,
        ], JSON_UNESCAPED_UNICODE);
    } catch (PDOException $ex) {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => 'Gagal mengambil data barang.',
        ], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

$items = [];
$zones = [];
$db_error = '';
try {
    $items = cariBarang($pdo, $keyword);
    $zones = petaGudang($pdo);
} catch (PDOException $ex) {
    $db_error = 'Gagal memuat data barang.';
}

$matchedRacks = [];
if ($keyword !== '') {
    foreach ($items as $it) {
        if ($it['zona'] !== null && $it['baris'] !== null && $it['level'] !== null) {
            $matchedRacks[$it['zona'] . '-' . $it['baris'] . '-' . $it['level']] = true;
        }
    }
}

$page_title = 'Cari Barang';
$page_css   = 'cari_barang';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="cari-page">
  <header class="cari-header">
    <h1><?= e($page_title) ?></h1>
    <p class="cari-subtitle">Ketik nama barang atau scan/masukkan kode barcode untuk melihat lokasi rak.</p>
  </header>

  <?php render_cara_pakai('cari', [
      'Ketik nama barang atau kode barcode di kotak pencarian. Hasil muncul sendiri saat mengetik.',
      'Lihat kolom Lokasi Rak. Contoh A-01-2 = zona A, baris 01, level 2 (susun ke-2 dari bawah).',
      'Jumlah Stok menunjukkan isi barang di rak tersebut. Barang yang ada di 2 rak muncul 2 baris.',
      'Mau mengambil? Catat lewat menu Barang Keluar.',
    ]); ?>

  <section class="cari-search-box" aria-label="Pencarian barang">
    <form id="search-form" class="cari-form" method="get" action="cari_barang.php" autocomplete="off">
      <label for="search-input" class="sr-only">Nama barang atau kode barcode</label>
      <div class="cari-input-wrap">
        <span class="cari-input-icon" aria-hidden="true">&#128269;</span>
        <input
          type="search"
          id="search-input"
          name="q"
          class="cari-input"
          value="<?= e($keyword) ?>"
          placeholder="Cari nama barang atau kode barcode..."
          autofocus
        >
        <button
          type="button"
          id="clear-search"
          class="cari-clear-btn<?= $keyword === '' ? ' is-hidden' : '' ?>"
          aria-label="Hapus pencarian"
          title="Hapus pencarian"
        >&times;</button>
      </div>
      <button type="submit" class="cari-submit-btn">Cari</button>
    </form>
    <div id="search-status" class="cari-status" aria-live="polite">
      Menampilkan <?= count($items) ?> data
    </div>
  </section>

  <?php if ($db_error !== ''): ?>
    <div class="cari-alert" role="alert"><?= e($db_error) ?></div>
  <?php endif; ?>

  <?php if (!empty($zones)): ?>
    <section class="zona-map" aria-label="Peta lokasi rak gudang">
      <div class="zona-map-head">
        <div>
          <h2>Peta Lokasi Gudang (Zona <?= e(implode(', ', array_keys($zones))) ?>)</h2>
          <p class="small muted">Gambaran letak barang di tiap zona dan rak. Klik nama barang untuk menyorot lokasinya.</p>
        </div>
      </div>
      <div class="zona-grid">
        <?php foreach ($zones as $zona => $raks): ?>
          <div class="zona-card zona--<?= e(strtoupper($zona)) ?>">
            <div class="zona-card-head">
              <span class="zona-title">Zona <?= e($zona) ?></span>
              <span class="badge badge-gray"><?= count($raks) ?> rak</span>
            </div>
            <div class="rak-list">
              <?php foreach ($raks as $rak): ?>
                <?php
                  $isMatch = $keyword !== '' && isset($matchedRacks[$rak['kode_rak']]);
                  $isDim   = $keyword !== '' && !$isMatch;
                  $rakCls  = 'rak-box' . ($isMatch ? ' is-match' : '') . ($isDim ? ' is-dim' : '');
                ?>
                <div class="<?= $rakCls ?>" data-rak="<?= e($rak['kode_rak']) ?>">
                  <div class="rak-box-head">
                    <span class="rak-kode-pill"><?= e($rak['kode_rak']) ?></span>
                    <span class="rak-pos">Baris <?= e($rak['baris']) ?> · Lv <?= e($rak['level']) ?></span>
                  </div>
                  <?php if (!empty($rak['keterangan'])): ?>
                    <div class="rak-ket"><?= e($rak['keterangan']) ?></div>
                  <?php endif; ?>
                  <div class="rak-items">
                    <?php if (empty($rak['items'])): ?>
                      <span class="rak-kosong">Rak kosong</span>
                    <?php else: ?>
                      <?php foreach ($rak['items'] as $ri): ?>
                        <button type="button" class="rak-item-pill" data-item="<?= e($ri['nama']) ?>">
                          <span><?= e($ri['nama']) ?></span>
                          <strong><?= e((string)$ri['jumlah']) ?> <?= e($ri['satuan']) ?></strong>
                        </button>
                      <?php endforeach; ?>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <section class="cari-results" aria-label="Hasil pencarian">
    <div class="cari-table-wrap">
      <table class="cari-table">
        <thead>
          <tr>
            <th>Nama Barang</th>
            <th>Kode Barcode</th>
            <th>Lokasi Rak (Zona, Baris, Level)</th>
            <th>Jumlah Stok</th>
          </tr>
        </thead>
        <tbody id="results-body">
          <?php if (empty($items)): ?>
            <tr class="cari-empty-row">
              <td colspan="4" class="cari-empty">Barang tidak ditemukan</td>
            </tr>
          <?php else: ?>
            <?php foreach ($items as $item): ?>
              <?php
                $hasRack = $item['zona'] !== null && $item['baris'] !== null && $item['level'] !== null;
                $stok = (int)$item['stok'];
              ?>
              <tr>
                <td data-label="Nama Barang" class="cell-nama"><?= e($item['nama_barang']) ?></td>
                <td data-label="Kode Barcode" class="cell-barcode">
                  <code><?= e($item['kode_barcode']) ?></code>
                </td>
                <td data-label="Lokasi Rak" class="cell-lokasi">
                  <?php if ($hasRack): ?>
                    <span class="rak-badge">
                      <?= e($item['zona']) ?>-<?= e($item['baris']) ?>-<?= e($item['level']) ?>
                    </span>
                    <span class="rak-detail">
                      Zona <?= e($item['zona']) ?>, Baris <?= e($item['baris']) ?>, Level <?= e($item['level']) ?>
                    </span>
                  <?php else: ?>
                    <span class="rak-empty">Belum ditempatkan</span>
                  <?php endif; ?>
                </td>
                <td data-label="Jumlah Stok" class="cell-stok">
                  <span class="stok-badge<?= $stok <= 0 ? ' is-empty' : '' ?>">
                    <?= e((string)$stok) ?><?= !empty($item['satuan']) ? ' ' . e($item['satuan']) : '' ?>
                  </span>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
