<?php
// Page: Cetak Label
// Fungsi: cetak label barcode untuk barang (ditempel di barang/kemasan) atau rak (ditempel di rak).
$allowed_roles = ['admin', 'staf'];
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/barcode.php';

$jenis   = ($_GET['jenis'] ?? '') === 'rak' ? 'rak' : 'barang';
$salinan = min(50, max(1, int_input($_GET['salinan'] ?? '1') ?? 1));
$ukuran  = in_array($_GET['ukuran'] ?? '', ['kecil', 'sedang', 'besar'], true) ? $_GET['ukuran'] : 'sedang';

$ids = array_values(array_filter(array_map('int_input', (array)($_GET['id'] ?? [])), fn($v) => $v !== null && $v > 0));
$ids = array_slice(array_unique($ids), 0, 500);
$semua = ($_GET['semua'] ?? '') === '1';

$daftarLabel = [];
if ($jenis === 'barang') {
    if ($semua) {
        $rows = $pdo->query('SELECT id, kode_barcode, nama_barang, satuan, kategori FROM barang ORDER BY nama_barang LIMIT 500')->fetchAll();
    } elseif ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, kode_barcode, nama_barang, satuan, kategori FROM barang WHERE id IN ($in) ORDER BY nama_barang");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
    } else {
        $rows = [];
    }
    foreach ($rows as $r) {
        $daftarLabel[] = ['kode' => $r['kode_barcode'], 'judul' => $r['nama_barang'], 'sub' => trim(($r['kategori'] ?? '') . ' · per ' . $r['satuan'], ' ·')];
    }
} else {
    if ($semua) {
        $rows = $pdo->query('SELECT id, kode_rak, zona, baris, level, keterangan FROM rak ORDER BY zona, baris, level')->fetchAll();
    } elseif ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT id, kode_rak, zona, baris, level, keterangan FROM rak WHERE id IN ($in) ORDER BY zona, baris, level");
        $stmt->execute($ids);
        $rows = $stmt->fetchAll();
    } else {
        $rows = [];
    }
    foreach ($rows as $r) {
        $daftarLabel[] = ['kode' => $r['kode_rak'], 'judul' => 'Rak ' . $r['kode_rak'], 'sub' => jelaskan_rak($r['zona'], $r['baris'], $r['level'])];
    }
}

$ukuranBarcode = ['kecil' => [36, 1.2], 'sedang' => [48, 1.6], 'besar' => [64, 2.2]][$ukuran];
$base = ['jenis' => $jenis, 'semua' => $semua ? '1' : null, 'id' => $ids ?: null];

$page_title = 'Cetak Label';
$page_css   = 'cetak_label';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header no-print">
    <div>
      <h1>Cetak Label <?= $jenis === 'rak' ? 'Rak' : 'Barang' ?></h1>
      <p><?= count($daftarLabel) ?> label<?= $salinan > 1 ? ', masing-masing ' . $salinan . ' salinan' : '' ?>. Tempel di <?= $jenis === 'rak' ? 'rak supaya mudah dicari' : 'barang atau kemasannya supaya bisa di-scan' ?>.</p>
    </div>
    <div class="btn-group">
      <button type="button" class="btn" id="btn-cetak"<?= $daftarLabel ? '' : ' disabled' ?>>Cetak</button>
    </div>
  </header>

  <form class="card toolbar no-print" method="get">
    <input type="hidden" name="jenis" value="<?= e($jenis) ?>">
    <?php if ($semua): ?><input type="hidden" name="semua" value="1"><?php endif; ?>
    <?php foreach ($ids as $i): ?><input type="hidden" name="id[]" value="<?= (int)$i ?>"><?php endforeach; ?>
    <div class="field">
      <label for="ukuran">Ukuran label</label>
      <select class="select" id="ukuran" name="ukuran">
        <option value="kecil"<?= $ukuran === 'kecil' ? ' selected' : '' ?>>Kecil (stiker barang)</option>
        <option value="sedang"<?= $ukuran === 'sedang' ? ' selected' : '' ?>>Sedang</option>
        <option value="besar"<?= $ukuran === 'besar' ? ' selected' : '' ?>>Besar (papan rak)</option>
      </select>
    </div>
    <div class="field">
      <label for="salinan">Salinan per label</label>
      <input class="input" type="number" id="salinan" name="salinan" min="1" max="50" value="<?= $salinan ?>">
    </div>
    <button type="submit" class="btn btn-light">Terapkan</button>
  </form>

  <?php if (!$daftarLabel): ?>
    <div class="alert alert-info no-print">
      Belum ada yang dipilih. Pilih barang di <a href="data_barang.php">Data Barang</a> (centang lalu "Cetak label terpilih"),
      atau cetak semua: <a href="?jenis=barang&amp;semua=1">semua label barang</a> · <a href="?jenis=rak&amp;semua=1">semua label rak</a>.
    </div>
  <?php else: ?>
    <p class="small muted no-print">Tips: saat mencetak, pilih kertas A4 dan matikan "Headers and footers" di pengaturan cetak browser.</p>
    <div class="label-grid ukuran-<?= e($ukuran) ?>">
      <?php foreach ($daftarLabel as $l): ?>
        <?php for ($s = 0; $s < $salinan; $s++): ?>
          <div class="label">
            <div class="label-judul"><?= e($l['judul']) ?></div>
            <?php if ($l['sub'] !== ''): ?><div class="label-sub"><?= e($l['sub']) ?></div><?php endif; ?>
            <div class="label-barcode"><?= barcode_svg($l['kode'], $ukuranBarcode[0], $ukuranBarcode[1]) ?></div>
          </div>
        <?php endfor; ?>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
