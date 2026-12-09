<?php
// Page: Data Barang
// Fungsi: CRUD master data barang (lihat PAGES.md no. 4)
$allowed_roles = ['admin'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = ['id' => '', 'kode_barcode' => '', 'nama_barang' => '', 'kategori' => '', 'satuan' => 'pcs', 'berat_standar' => '', 'stok_minimum' => '5'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'hapus') {
        $id = int_input($_POST['id'] ?? '');
        $stmt = $pdo->prepare('SELECT nama_barang, stok FROM barang WHERE id = ?');
        $stmt->execute([$id]);
        $barang = $stmt->fetch();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM transaksi WHERE barang_id = ?');
        $stmt->execute([$id]);
        $jmlTransaksi = (int)$stmt->fetchColumn();

        if (!$barang) {
            flash('error', 'Barang tidak ditemukan.');
        } elseif ((int)$barang['stok'] > 0) {
            flash('error', 'Barang "' . $barang['nama_barang'] . '" tidak bisa dihapus karena masih punya stok.');
        } elseif ($jmlTransaksi > 0) {
            flash('error', 'Barang "' . $barang['nama_barang'] . '" tidak bisa dihapus karena sudah punya riwayat transaksi.');
        } else {
            $pdo->prepare('DELETE FROM penempatan WHERE barang_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM barang WHERE id = ?')->execute([$id]);
            flash('success', 'Barang "' . $barang['nama_barang'] . '" dihapus.');
        }
        redirect('data_barang.php');
    }

    // Tambah atau edit
    $form = [
        'id'            => trim((string)($_POST['id'] ?? '')),
        'kode_barcode'  => trim((string)($_POST['kode_barcode'] ?? '')),
        'nama_barang'   => trim((string)($_POST['nama_barang'] ?? '')),
        'kategori'      => trim((string)($_POST['kategori'] ?? '')),
        'satuan'        => trim((string)($_POST['satuan'] ?? '')),
        'berat_standar' => trim((string)($_POST['berat_standar'] ?? '')),
        'stok_minimum'  => trim((string)($_POST['stok_minimum'] ?? '')),
    ];
    $id = $form['id'] === '' ? null : int_input($form['id']);
    $berat = $form['berat_standar'] === '' ? null : decimal_input($form['berat_standar']);
    $minimum = int_input($form['stok_minimum']);

    if (!preg_match('/^[A-Za-z0-9\-]{3,50}$/', $form['kode_barcode'])) {
        $errors[] = 'Kode barcode wajib diisi, 3-50 karakter (huruf, angka, atau tanda -).';
    }
    if ($form['nama_barang'] === '' || mb_strlen($form['nama_barang']) > 150) {
        $errors[] = 'Nama barang wajib diisi (maksimal 150 karakter).';
    }
    if ($form['satuan'] === '' || mb_strlen($form['satuan']) > 20) {
        $errors[] = 'Satuan wajib diisi, misalnya pcs, karung, atau box.';
    }
    if (mb_strlen($form['kategori']) > 50) {
        $errors[] = 'Kategori maksimal 50 karakter.';
    }
    if ($form['berat_standar'] !== '' && $berat === null) {
        $errors[] = 'Berat per satuan harus berupa angka, misalnya 25 atau 1,5.';
    }
    if ($berat !== null && $berat > MAX_BERAT) {
        $errors[] = 'Berat per satuan terlalu besar.';
    }
    if ($minimum === null || $minimum > MAX_JUMLAH) {
        $errors[] = 'Stok minimum harus angka bulat 0 atau lebih.';
    }

    if (!$errors) {
        $stmt = $pdo->prepare('SELECT id FROM barang WHERE kode_barcode = ? AND id <> ?');
        $stmt->execute([$form['kode_barcode'], $id ?? 0]);
        if ($stmt->fetch()) {
            $errors[] = 'Kode barcode ' . $form['kode_barcode'] . ' sudah dipakai barang lain.';
        }
    }

    if (!$errors) {
        $data = [
            'kode'     => $form['kode_barcode'],
            'nama'     => $form['nama_barang'],
            'kategori' => $form['kategori'] === '' ? null : $form['kategori'],
            'satuan'   => $form['satuan'],
            'berat'    => $berat,
            'minimum'  => $minimum,
        ];
        if ($id) {
            $data['id'] = $id;
            $pdo->prepare(
                'UPDATE barang SET kode_barcode = :kode, nama_barang = :nama, kategori = :kategori,
                        satuan = :satuan, berat_standar = :berat, stok_minimum = :minimum
                 WHERE id = :id'
            )->execute($data);
            flash('success', 'Barang "' . $form['nama_barang'] . '" diperbarui.');
        } else {
            $pdo->prepare(
                'INSERT INTO barang (kode_barcode, nama_barang, kategori, satuan, berat_standar, stok_minimum, stok)
                 VALUES (:kode, :nama, :kategori, :satuan, :berat, :minimum, 0)'
            )->execute($data);
            flash('success', 'Barang "' . $form['nama_barang'] . '" ditambahkan. Stok diisi lewat halaman Barang Masuk.');
        }
        redirect('data_barang.php');
    }
}

// Mode edit: isi form dari database
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($editId = int_input($_GET['edit'] ?? ''))) {
    $stmt = $pdo->prepare('SELECT * FROM barang WHERE id = ?');
    $stmt->execute([$editId]);
    if ($row = $stmt->fetch()) {
        $form = [
            'id'            => (string)$row['id'],
            'kode_barcode'  => $row['kode_barcode'],
            'nama_barang'   => $row['nama_barang'],
            'kategori'      => (string)$row['kategori'],
            'satuan'        => $row['satuan'],
            'berat_standar' => $row['berat_standar'] === null ? '' : rtrim(rtrim((string)$row['berat_standar'], '0'), '.'),
            'stok_minimum'  => (string)$row['stok_minimum'],
        ];
    }
}

// Daftar barang + pencarian + pagination
$q = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($q !== '') {
    $where = "WHERE nama_barang LIKE :q1 ESCAPE '!' OR kode_barcode LIKE :q2 ESCAPE '!' OR kategori LIKE :q3 ESCAPE '!'";
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $params = ['q1' => $like, 'q2' => $like, 'q3' => $like];
}
$stmt = $pdo->prepare("SELECT COUNT(*) FROM barang $where");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
[$page, $offset, $pages] = paginate($total, 10);

$stmt = $pdo->prepare("SELECT * FROM barang $where ORDER BY nama_barang ASC LIMIT :limit OFFSET :offset");
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue('limit', 10, PDO::PARAM_INT);
$stmt->bindValue('offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$daftar = $stmt->fetchAll();

$kategoriList = $pdo->query("SELECT DISTINCT kategori FROM barang WHERE kategori IS NOT NULL AND kategori <> '' ORDER BY kategori")->fetchAll(PDO::FETCH_COLUMN);

$isEdit = $form['id'] !== '';
$page_title = 'Data Barang';
$page_css   = 'data_barang';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Data Barang</h1>
      <p><?= angka($total) ?> barang terdaftar. Stok bertambah lewat Barang Masuk dan berkurang lewat Barang Keluar.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <div class="grid-form">
    <section class="card" id="form-barang">
      <h2><?= $isEdit ? 'Edit barang' : 'Tambah barang' ?></h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= e($form['id']) ?>">
        <div class="field">
          <label for="kode_barcode">Kode barcode</label>
          <input class="input" id="kode_barcode" name="kode_barcode" value="<?= e($form['kode_barcode']) ?>" maxlength="50" required placeholder="Scan atau ketik kode">
        </div>
        <div class="field">
          <label for="nama_barang">Nama barang</label>
          <input class="input" id="nama_barang" name="nama_barang" value="<?= e($form['nama_barang']) ?>" maxlength="150" required>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="kategori">Kategori</label>
            <input class="input" id="kategori" name="kategori" list="kategori-list" value="<?= e($form['kategori']) ?>" maxlength="50">
            <datalist id="kategori-list">
              <?php foreach ($kategoriList as $k): ?><option value="<?= e($k) ?>"><?php endforeach; ?>
            </datalist>
          </div>
          <div class="field">
            <label for="satuan">Satuan</label>
            <input class="input" id="satuan" name="satuan" value="<?= e($form['satuan']) ?>" maxlength="20" required placeholder="pcs, karung, box">
          </div>
        </div>
        <div class="form-row">
          <div class="field">
            <label for="berat_standar">Berat per satuan (kg)</label>
            <input class="input" id="berat_standar" name="berat_standar" inputmode="decimal" value="<?= e($form['berat_standar']) ?>" placeholder="opsional">
          </div>
          <div class="field">
            <label for="stok_minimum">Stok minimum</label>
            <input class="input" id="stok_minimum" name="stok_minimum" type="number" min="0" step="1" value="<?= e($form['stok_minimum']) ?>" required>
          </div>
        </div>
        <div class="btn-group">
          <button type="submit" class="btn"><?= $isEdit ? 'Simpan perubahan' : 'Tambah barang' ?></button>
          <?php if ($isEdit): ?><a href="data_barang.php" class="btn btn-light">Batal</a><?php endif; ?>
        </div>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get" role="search">
        <div class="field">
          <label for="q">Cari barang</label>
          <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama, kode, atau kategori">
        </div>
        <button type="submit" class="btn btn-light">Cari</button>
        <?php if ($q !== ''): ?><a href="data_barang.php" class="btn btn-light">Reset</a><?php endif; ?>
      </form>

      <div class="table-wrap">
        <table class="table stack">
          <thead>
            <tr><th>Barang</th><th>Kategori</th><th class="num">Stok</th><th class="num">Berat/satuan</th><th class="actions">Aksi</th></tr>
          </thead>
          <tbody>
            <?php if (!$daftar): ?>
              <tr><td colspan="5" class="table-empty"><?= $q !== '' ? 'Tidak ada barang yang cocok dengan pencarian.' : 'Belum ada barang. Tambahkan lewat form di samping.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($daftar as $b): ?>
              <?php $menipis = (int)$b['stok'] <= (int)$b['stok_minimum']; ?>
              <tr>
                <td data-label="Barang"><strong><?= e($b['nama_barang']) ?></strong><br><code><?= e($b['kode_barcode']) ?></code></td>
                <td data-label="Kategori"><?= e($b['kategori'] ?? '-') ?></td>
                <td data-label="Stok" class="num">
                  <span class="badge <?= $menipis ? 'badge-amber' : 'badge-gray' ?>"><?= angka($b['stok']) ?> <?= e($b['satuan']) ?></span>
                </td>
                <td data-label="Berat/satuan" class="num"><?= $b['berat_standar'] === null ? '-' : angka($b['berat_standar'], 2) . ' kg' ?></td>
                <td class="actions">
                  <a href="?edit=<?= (int)$b['id'] ?>#form-barang" class="btn btn-light btn-sm">Edit</a>
                  <form method="post" data-confirm="Hapus barang <?= e($b['nama_barang']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                </td>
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
