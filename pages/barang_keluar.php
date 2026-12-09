<?php
// Page: Barang Keluar
// Fungsi: catat pengambilan barang dari rak, stok + penempatan berkurang (lihat PAGES.md no. 9)
$allowed_roles = ['admin', 'staf'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = [
    'barang_id'  => (string)(int_input($_GET['barang_id'] ?? '') ?? ''),
    'rak_id'     => (string)(int_input($_GET['rak_id'] ?? '') ?? ''),
    'jumlah'     => '',
    'berat'      => '',
    'keterangan' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form = [
        'barang_id'  => trim((string)($_POST['barang_id'] ?? '')),
        'rak_id'     => trim((string)($_POST['rak_id'] ?? '')),
        'jumlah'     => trim((string)($_POST['jumlah'] ?? '')),
        'berat'      => trim((string)($_POST['berat'] ?? '')),
        'keterangan' => trim((string)($_POST['keterangan'] ?? '')),
    ];
    $barangId = int_input($form['barang_id']);
    $rakId    = int_input($form['rak_id']);
    $jumlah   = int_input($form['jumlah']);
    $berat    = $form['berat'] === '' ? null : decimal_input($form['berat']);

    $stmt = $pdo->prepare(
        'SELECT b.nama_barang, b.satuan, r.kode_rak, p.jumlah AS di_rak
         FROM penempatan p
         JOIN barang b ON b.id = p.barang_id
         JOIN rak r ON r.id = p.rak_id
         WHERE p.barang_id = ? AND p.rak_id = ?'
    );
    $stmt->execute([$barangId, $rakId]);
    $posisi = $stmt->fetch();

    if (!$barangId) $errors[] = 'Pilih barang yang diambil.';
    elseif (!$posisi || (int)$posisi['di_rak'] < 1) $errors[] = 'Pilih rak asal yang berisi barang ini.';
    if (!$jumlah || $jumlah < 1) $errors[] = 'Jumlah minimal 1.';
    elseif ($jumlah > MAX_JUMLAH) $errors[] = 'Jumlah terlalu besar (maksimal ' . angka(MAX_JUMLAH) . ').';
    elseif ($posisi && $jumlah > (int)$posisi['di_rak']) {
        $errors[] = 'Jumlah melebihi isi rak ' . $posisi['kode_rak'] . ' (tersisa ' . $posisi['di_rak'] . ' ' . $posisi['satuan'] . ').';
    }
    if ($form['berat'] !== '' && $berat === null) $errors[] = 'Berat harus berupa angka (kg).';
    elseif ($berat !== null && $berat > MAX_BERAT) $errors[] = 'Berat terlalu besar.';
    if ($form['keterangan'] === '') $errors[] = 'Isi keperluan pengambilan, misalnya "kirim ke toko".';
    elseif (mb_strlen($form['keterangan']) > 255) $errors[] = 'Keperluan maksimal 255 karakter.';

    if (!$errors) {
        $userId = (int)$_SESSION['user_id'];
        try {
            $pdo->beginTransaction();
            // Kurangi isi rak hanya jika masih cukup (aman bila dua orang mengambil bersamaan)
            $upd = $pdo->prepare(
                'UPDATE penempatan SET jumlah = jumlah - ?, updated_by = ?, updated_at = ?
                 WHERE barang_id = ? AND rak_id = ? AND jumlah >= ?'
            );
            $upd->execute([$jumlah, $userId, now_db(), $barangId, $rakId, $jumlah]);
            if ($upd->rowCount() !== 1) {
                throw new RuntimeException('Isi rak sudah berubah. Muat ulang lalu coba lagi.');
            }
            $pdo->prepare('DELETE FROM penempatan WHERE barang_id = ? AND rak_id = ? AND jumlah <= 0')->execute([$barangId, $rakId]);
            $pdo->prepare('UPDATE barang SET stok = stok - ? WHERE id = ?')->execute([$jumlah, $barangId]);
            $pdo->prepare(
                "INSERT INTO transaksi (barang_id, rak_id, tipe, jumlah, berat, user_id, keterangan, waktu)
                 VALUES (?, ?, 'keluar', ?, ?, ?, ?, ?)"
            )->execute([$barangId, $rakId, $jumlah, $berat, $userId, $form['keterangan'], now_db()]);
            $pdo->commit();
            flash('success', $jumlah . ' ' . $posisi['satuan'] . ' ' . $posisi['nama_barang'] . ' tercatat keluar dari rak ' . $posisi['kode_rak'] . '.');
            redirect('barang_keluar.php');
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            $errors[] = $ex->getMessage();
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Gagal menyimpan. Coba lagi.';
        }
    }
}

// Barang yang punya stok di rak, beserta lokasinya (untuk dropdown rak asal)
$rows = $pdo->query(
    'SELECT b.id AS barang_id, b.kode_barcode, b.nama_barang, b.satuan, b.berat_standar,
            r.id AS rak_id, r.kode_rak, p.jumlah
     FROM penempatan p
     JOIN barang b ON b.id = p.barang_id
     JOIN rak r ON r.id = p.rak_id
     WHERE p.jumlah > 0
     ORDER BY b.nama_barang, r.zona, r.baris, r.level'
)->fetchAll();
$barangList = [];
$lokasi = [];
foreach ($rows as $row) {
    $bid = (int)$row['barang_id'];
    if (!isset($barangList[$bid])) {
        $barangList[$bid] = $row + ['total' => 0];
    }
    $barangList[$bid]['total'] += (int)$row['jumlah'];
    $lokasi[$bid][] = ['id' => (int)$row['rak_id'], 'kode' => $row['kode_rak'], 'jumlah' => (int)$row['jumlah']];
}

// Riwayat dengan filter tanggal dan pengambil
$dari   = date_input($_GET['dari'] ?? '') ?? date('Y-m-d', strtotime(today_db() . ' -30 days'));
$sampai = date_input($_GET['sampai'] ?? '') ?? today_db();
$pengambil = int_input($_GET['pengambil'] ?? '');
$where = "t.tipe = 'keluar' AND t.waktu BETWEEN :dari AND :sampai";
$params = ['dari' => $dari . ' 00:00:00', 'sampai' => $sampai . ' 23:59:59'];
if ($pengambil) {
    $where .= ' AND t.user_id = :uid';
    $params['uid'] = $pengambil;
}
$stmt = $pdo->prepare("SELECT COUNT(*) FROM transaksi t WHERE $where");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
[$page, $offset, $pages] = paginate($total, 15);
$stmt = $pdo->prepare(
    "SELECT t.*, b.nama_barang, b.satuan, r.kode_rak, u.nama AS pengambil
     FROM transaksi t
     JOIN barang b ON b.id = t.barang_id
     JOIN users u ON u.id = t.user_id
     LEFT JOIN rak r ON r.id = t.rak_id
     WHERE $where
     ORDER BY t.waktu DESC, t.id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue('limit', 15, PDO::PARAM_INT);
$stmt->bindValue('offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$riwayat = $stmt->fetchAll();
$userList = $pdo->query('SELECT id, nama FROM users ORDER BY nama')->fetchAll();

$page_title = 'Barang Keluar';
$page_css   = 'barang_keluar';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Barang Keluar</h1>
      <p>Setiap pengambilan tercatat: barang apa, dari rak mana, berapa, oleh siapa, dan kapan.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <?php render_cara_pakai('keluar', [
      'Scan barcode barang yang kamu ambil, atau pilih dari daftar Barang.',
      'Pilih rak tempat kamu mengambil. Hanya rak yang berisi barang ini yang muncul.',
      'Isi jumlah dan keperluan (misal: kirim ke toko), lalu tekan Simpan.',
      'Namamu dan jamnya tercatat otomatis. Setiap ambil barang wajib dicatat di sini.',
    ]); ?>

  <div class="grid-form">
    <section class="card">
      <h2>Catat barang keluar</h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" novalidate>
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
            <?php foreach ($barangList as $bid => $b): ?>
              <option value="<?= $bid ?>" data-kode="<?= e($b['kode_barcode']) ?>" data-berat="<?= e((string)$b['berat_standar']) ?>" data-satuan="<?= e($b['satuan']) ?>"<?= (string)$bid === $form['barang_id'] ? ' selected' : '' ?>>
                <?= e($b['nama_barang']) ?> (stok <?= angka($b['total']) ?> <?= e($b['satuan']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="rak_id">Diambil dari rak</label>
          <select class="select" id="rak_id" name="rak_id" required data-selected="<?= e($form['rak_id']) ?>">
            <option value="">Pilih barang dulu</option>
          </select>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="jumlah">Jumlah <span id="satuan-label" class="muted"></span></label>
            <input class="input" id="jumlah" name="jumlah" type="number" min="1" step="1" value="<?= e($form['jumlah']) ?>" required>
            <span class="hint" id="sisa-hint"></span>
          </div>
          <div class="field">
            <label for="berat">Berat total (kg)</label>
            <input class="input" id="berat" name="berat" inputmode="decimal" value="<?= e($form['berat']) ?>" placeholder="dari timbangan">
          </div>
        </div>
        <div class="field">
          <label for="keterangan">Keperluan</label>
          <input class="input" id="keterangan" name="keterangan" value="<?= e($form['keterangan']) ?>" maxlength="255" required placeholder="Misal: kirim ke toko, untuk produksi">
        </div>
        <p class="small muted">Pengambil: <strong><?= e($_SESSION['nama'] ?? '') ?></strong> · waktu dicatat otomatis saat disimpan</p>
        <button type="submit" class="btn">Simpan barang keluar</button>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get">
        <div class="field"><label for="dari">Dari</label><input class="input" type="date" id="dari" name="dari" value="<?= e($dari) ?>"></div>
        <div class="field"><label for="sampai">Sampai</label><input class="input" type="date" id="sampai" name="sampai" value="<?= e($sampai) ?>"></div>
        <div class="field">
          <label for="pengambil">Pengambil</label>
          <select class="select" id="pengambil" name="pengambil">
            <option value="">Semua</option>
            <?php foreach ($userList as $u): ?>
              <option value="<?= (int)$u['id'] ?>"<?= (int)$u['id'] === $pengambil ? ' selected' : '' ?>><?= e($u['nama']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
      </form>
      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Waktu</th><th>Barang</th><th class="num">Jumlah</th><th>Rak</th><th>Pengambil</th></tr></thead>
          <tbody>
            <?php if (!$riwayat): ?>
              <tr><td colspan="5" class="table-empty">Tidak ada barang keluar di periode ini.</td></tr>
            <?php endif; ?>
            <?php foreach ($riwayat as $t): ?>
              <tr>
                <td data-label="Waktu"><?= e(format_waktu($t['waktu'])) ?></td>
                <td data-label="Barang"><?= e($t['nama_barang']) ?><?= $t['keterangan'] ? '<br><span class="small muted">' . e($t['keterangan']) . '</span>' : '' ?></td>
                <td data-label="Jumlah" class="num"><?= angka($t['jumlah']) ?> <?= e($t['satuan']) ?><?= $t['berat'] !== null ? '<br><span class="small muted">' . angka($t['berat'], 2) . ' kg</span>' : '' ?></td>
                <td data-label="Rak"><?= $t['kode_rak'] ? '<code>' . e($t['kode_rak']) . '</code>' : '-' ?></td>
                <td data-label="Pengambil"><?= e($t['pengambil']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php render_pagination($page, $pages); ?>
    </section>
  </div>
</main>

<script type="application/json" id="lokasi-data"><?= json_encode($lokasi, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
