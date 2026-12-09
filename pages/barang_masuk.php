<?php
// Page: Barang Masuk
// Fungsi: catat barang datang, stok + penempatan rak bertambah (lihat PAGES.md no. 8)
$allowed_roles = ['admin', 'staf'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = [
    'barang_id'  => (string)(int_input($_GET['barang_id'] ?? '') ?? ''),
    'rak_id'     => '',
    'jumlah'     => '',
    'berat'      => '',
    'waktu'      => '',
    'keterangan' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form = [
        'barang_id'  => trim((string)($_POST['barang_id'] ?? '')),
        'rak_id'     => trim((string)($_POST['rak_id'] ?? '')),
        'jumlah'     => trim((string)($_POST['jumlah'] ?? '')),
        'berat'      => trim((string)($_POST['berat'] ?? '')),
        'waktu'      => trim((string)($_POST['waktu'] ?? '')),
        'keterangan' => trim((string)($_POST['keterangan'] ?? '')),
    ];
    $barangId = int_input($form['barang_id']);
    $rakId    = int_input($form['rak_id']);
    $jumlah   = int_input($form['jumlah']);
    $berat    = $form['berat'] === '' ? null : decimal_input($form['berat']);
    $waktu    = $form['waktu'] === '' ? now_db() : datetime_input($form['waktu']);

    $stmt = $pdo->prepare('SELECT id, nama_barang, satuan FROM barang WHERE id = ?');
    $stmt->execute([$barangId]);
    $barang = $stmt->fetch();
    $stmt = $pdo->prepare('SELECT id, kode_rak FROM rak WHERE id = ?');
    $stmt->execute([$rakId]);
    $rak = $stmt->fetch();

    if (!$barang) $errors[] = 'Pilih barang yang masuk.';
    if (!$rak) $errors[] = 'Pilih rak tujuan penyimpanan.';
    if (!$jumlah || $jumlah < 1) $errors[] = 'Jumlah minimal 1.';
    elseif ($jumlah > MAX_JUMLAH) $errors[] = 'Jumlah terlalu besar (maksimal ' . angka(MAX_JUMLAH) . ').';
    if ($form['berat'] !== '' && $berat === null) $errors[] = 'Berat harus berupa angka (kg).';
    elseif ($berat !== null && $berat > MAX_BERAT) $errors[] = 'Berat terlalu besar.';
    if ($waktu === null) $errors[] = 'Tanggal dan jam tidak valid.';
    if ($waktu !== null && $waktu > now_db()) $errors[] = 'Tanggal tidak boleh di masa depan.';
    if (mb_strlen($form['keterangan']) > 255) $errors[] = 'Keterangan maksimal 255 karakter.';

    if (!$errors) {
        $userId = (int)$_SESSION['user_id'];
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                "INSERT INTO transaksi (barang_id, rak_id, tipe, jumlah, berat, user_id, keterangan, waktu)
                 VALUES (?, ?, 'masuk', ?, ?, ?, ?, ?)"
            )->execute([$barangId, $rakId, $jumlah, $berat, $userId, $form['keterangan'] === '' ? null : $form['keterangan'], $waktu]);

            $pdo->prepare('UPDATE barang SET stok = stok + ? WHERE id = ?')->execute([$jumlah, $barangId]);

            $upd = $pdo->prepare('UPDATE penempatan SET jumlah = jumlah + ?, updated_by = ?, updated_at = ? WHERE barang_id = ? AND rak_id = ?');
            $upd->execute([$jumlah, $userId, now_db(), $barangId, $rakId]);
            if ($upd->rowCount() === 0) {
                $pdo->prepare('INSERT INTO penempatan (barang_id, rak_id, jumlah, updated_by) VALUES (?, ?, ?, ?)')
                    ->execute([$barangId, $rakId, $jumlah, $userId]);
            }
            $pdo->commit();
            flash('success', $jumlah . ' ' . $barang['satuan'] . ' ' . $barang['nama_barang'] . ' tercatat masuk ke rak ' . $rak['kode_rak'] . '.');
            redirect('barang_masuk.php');
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Gagal menyimpan. Coba lagi.';
        }
    }
}

$barangList = $pdo->query('SELECT id, kode_barcode, nama_barang, satuan, berat_standar, stok FROM barang ORDER BY nama_barang')->fetchAll();
$rakList    = $pdo->query('SELECT id, kode_rak, keterangan FROM rak ORDER BY zona, baris, level')->fetchAll();

// Riwayat dengan filter tanggal
$dari   = date_input($_GET['dari'] ?? '') ?? date('Y-m-d', strtotime(today_db() . ' -30 days'));
$sampai = date_input($_GET['sampai'] ?? '') ?? today_db();
$params = ['dari' => $dari . ' 00:00:00', 'sampai' => $sampai . ' 23:59:59'];
$stmt = $pdo->prepare("SELECT COUNT(*) FROM transaksi WHERE tipe = 'masuk' AND waktu BETWEEN :dari AND :sampai");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
[$page, $offset, $pages] = paginate($total, 15);
$stmt = $pdo->prepare(
    "SELECT t.*, b.nama_barang, b.satuan, r.kode_rak, u.nama AS penerima
     FROM transaksi t
     JOIN barang b ON b.id = t.barang_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN rak r ON r.id = t.rak_id
     WHERE t.tipe = 'masuk' AND t.waktu BETWEEN :dari AND :sampai
     ORDER BY t.waktu DESC, t.id DESC
     LIMIT :limit OFFSET :offset"
);
$stmt->bindValue('dari', $params['dari']);
$stmt->bindValue('sampai', $params['sampai']);
$stmt->bindValue('limit', 15, PDO::PARAM_INT);
$stmt->bindValue('offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$riwayat = $stmt->fetchAll();

$page_title = 'Barang Masuk';
$page_css   = 'barang_masuk';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Barang Masuk</h1>
      <p>Catat barang yang datang. Stok dan isi rak tujuan bertambah otomatis.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <?php render_cara_pakai('masuk', [
      'Scan barcode barang yang datang, atau pilih dari daftar Barang.',
      'Isi jumlah. Berat terisi otomatis, ubah kalau hasil timbangan berbeda.',
      'Pilih rak tempat barang akan disimpan.',
      'Tulis nomor surat jalan atau nama supplier, lalu tekan Simpan.',
      'Letakkan barang di rak yang tadi dipilih.',
    ]); ?>

  <div class="grid-form">
    <section class="card">
      <h2>Catat barang masuk</h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" id="form-transaksi" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="scan">Scan barcode</label>
          <input class="input" id="scan" placeholder="Scan atau ketik kode, lalu Enter" autocomplete="off">
          <span class="hint" id="scan-hint" aria-live="polite">Barang otomatis terpilih setelah scan.</span>
        </div>
        <div class="field">
          <label for="barang_id">Barang</label>
          <select class="select" id="barang_id" name="barang_id" required>
            <option value="">Pilih barang</option>
            <?php foreach ($barangList as $b): ?>
              <option value="<?= (int)$b['id'] ?>" data-kode="<?= e($b['kode_barcode']) ?>" data-berat="<?= e((string)$b['berat_standar']) ?>" data-satuan="<?= e($b['satuan']) ?>"<?= (string)$b['id'] === $form['barang_id'] ? ' selected' : '' ?>>
                <?= e($b['nama_barang']) ?> (stok <?= angka($b['stok']) ?> <?= e($b['satuan']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="jumlah">Jumlah <span id="satuan-label" class="muted"></span></label>
            <input class="input" id="jumlah" name="jumlah" type="number" min="1" step="1" value="<?= e($form['jumlah']) ?>" required>
          </div>
          <div class="field">
            <label for="berat">Berat total (kg)</label>
            <input class="input" id="berat" name="berat" inputmode="decimal" value="<?= e($form['berat']) ?>" placeholder="opsional">
          </div>
        </div>
        <div class="field">
          <label for="rak_id">Simpan di rak</label>
          <select class="select" id="rak_id" name="rak_id" required>
            <option value="">Pilih rak tujuan</option>
            <?php foreach ($rakList as $r): ?>
              <option value="<?= (int)$r['id'] ?>"<?= (string)$r['id'] === $form['rak_id'] ? ' selected' : '' ?>><?= e($r['kode_rak']) ?><?= $r['keterangan'] ? ' · ' . e($r['keterangan']) : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="waktu">Tanggal dan jam</label>
          <input class="input" id="waktu" name="waktu" type="datetime-local" value="<?= e($form['waktu']) ?>">
          <span class="hint">Kosongkan untuk memakai waktu sekarang.</span>
        </div>
        <div class="field">
          <label for="keterangan">Keterangan / supplier</label>
          <input class="input" id="keterangan" name="keterangan" value="<?= e($form['keterangan']) ?>" maxlength="255" placeholder="Misal: Surat jalan SJ-120, PT Sumber Makmur">
        </div>
        <p class="small muted">Penerima: <strong><?= e($_SESSION['nama'] ?? '') ?></strong> (otomatis dari akun login)</p>
        <button type="submit" class="btn">Simpan barang masuk</button>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get">
        <div class="field"><label for="dari">Dari</label><input class="input" type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
        <div class="field"><label for="sampai">Sampai</label><input class="input" type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
      </form>
      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Waktu</th><th>Barang</th><th class="num">Jumlah</th><th>Rak</th><th>Penerima</th></tr></thead>
          <tbody>
            <?php if (!$riwayat): ?>
              <tr><td colspan="5" class="table-empty">Tidak ada barang masuk di periode ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($riwayat as $t): ?>
              <tr>
                <td data-label="Waktu"><?= e(format_waktu($t['waktu'])) ?></td>
                <td data-label="Barang"><?= e($t['nama_barang']) ?><?= $t['keterangan'] ? '<br><span class="small muted">' . e($t['keterangan']) . '</span>' : '' ?></td>
                <td data-label="Jumlah" class="num"><?= angka($t['jumlah']) ?> <?= e($t['satuan']) ?><?= $t['berat'] !== null ? '<br><span class="small muted">' . angka($t['berat'], 2) . ' kg</span>' : '' ?></td>
                <td data-label="Rak"><?= $t['kode_rak'] ? '<code>' . e($t['kode_rak']) . '</code>' : '-' ?></td>
                <td data-label="Penerima"><?= e($t['penerima']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pagination($page, $pages); ?>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
