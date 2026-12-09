<?php
// Page: Data Rak
// Fungsi: CRUD rak dan melihat isi rak (lihat PAGES.md no. 5)
$allowed_roles = ['admin'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = ['id' => '', 'zona' => '', 'baris' => '', 'level' => '', 'keterangan' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'hapus') {
        $id = int_input($_POST['id'] ?? '');
        $stmt = $pdo->prepare('SELECT kode_rak FROM rak WHERE id = ?');
        $stmt->execute([$id]);
        $kode = $stmt->fetchColumn();
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM penempatan WHERE rak_id = ?');
        $stmt->execute([$id]);
        $isi = (int)$stmt->fetchColumn();

        if ($kode === false) {
            flash('error', 'Rak tidak ditemukan.');
        } elseif ($isi > 0) {
            flash('error', 'Rak ' . $kode . ' tidak bisa dihapus karena masih berisi ' . $isi . ' unit barang. Pindahkan dulu lewat halaman Penempatan.');
        } else {
            $pdo->prepare('DELETE FROM penempatan WHERE rak_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM rak WHERE id = ?')->execute([$id]);
            flash('success', 'Rak ' . $kode . ' dihapus.');
        }
        redirect('data_rak.php');
    }

    $form = [
        'id'         => trim((string)($_POST['id'] ?? '')),
        'zona'       => strtoupper(trim((string)($_POST['zona'] ?? ''))),
        'baris'      => trim((string)($_POST['baris'] ?? '')),
        'level'      => trim((string)($_POST['level'] ?? '')),
        'keterangan' => trim((string)($_POST['keterangan'] ?? '')),
    ];
    $id = $form['id'] === '' ? null : int_input($form['id']);

    if (!preg_match('/^[A-Z]{1,3}$/', $form['zona'])) {
        $errors[] = 'Zona diisi 1-3 huruf, misalnya A.';
    }
    if (!preg_match('/^\d{1,3}$/', $form['baris'])) {
        $errors[] = 'Baris diisi angka, misalnya 2.';
    }
    if (!preg_match('/^\d{1,2}$/', $form['level'])) {
        $errors[] = 'Level diisi angka, misalnya 3 (1 = paling bawah).';
    }
    if (mb_strlen($form['keterangan']) > 255) {
        $errors[] = 'Keterangan maksimal 255 karakter.';
    }

    if (!$errors) {
        $form['baris'] = str_pad($form['baris'], 2, '0', STR_PAD_LEFT);
        $kode = kode_rak($form['zona'], $form['baris'], $form['level']);
        $stmt = $pdo->prepare('SELECT id FROM rak WHERE kode_rak = ? AND id <> ?');
        $stmt->execute([$kode, $id ?? 0]);
        if ($stmt->fetch()) {
            $errors[] = 'Rak ' . $kode . ' sudah ada.';
        }
    }

    if (!$errors) {
        $data = [
            'kode'  => $kode,
            'zona'  => $form['zona'],
            'baris' => $form['baris'],
            'level' => $form['level'],
            'ket'   => $form['keterangan'] === '' ? null : $form['keterangan'],
        ];
        if ($id) {
            $data['id'] = $id;
            $pdo->prepare('UPDATE rak SET kode_rak = :kode, zona = :zona, baris = :baris, level = :level, keterangan = :ket WHERE id = :id')->execute($data);
            flash('success', 'Rak ' . $kode . ' diperbarui.');
        } else {
            $pdo->prepare('INSERT INTO rak (kode_rak, zona, baris, level, keterangan) VALUES (:kode, :zona, :baris, :level, :ket)')->execute($data);
            flash('success', 'Rak ' . $kode . ' ditambahkan.');
        }
        redirect('data_rak.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ($editId = int_input($_GET['edit'] ?? ''))) {
    $stmt = $pdo->prepare('SELECT * FROM rak WHERE id = ?');
    $stmt->execute([$editId]);
    if ($row = $stmt->fetch()) {
        $form = [
            'id'         => (string)$row['id'],
            'zona'       => $row['zona'],
            'baris'      => $row['baris'],
            'level'      => $row['level'],
            'keterangan' => (string)$row['keterangan'],
        ];
    }
}

// Isi rak yang dipilih
$lihat = null;
$isiRak = [];
if ($lihatId = int_input($_GET['lihat'] ?? '')) {
    $stmt = $pdo->prepare('SELECT * FROM rak WHERE id = ?');
    $stmt->execute([$lihatId]);
    $lihat = $stmt->fetch() ?: null;
    if ($lihat) {
        $stmt = $pdo->prepare(
            'SELECT b.nama_barang, b.kode_barcode, b.satuan, p.jumlah
             FROM penempatan p JOIN barang b ON b.id = p.barang_id
             WHERE p.rak_id = ? AND p.jumlah > 0
             ORDER BY b.nama_barang'
        );
        $stmt->execute([$lihatId]);
        $isiRak = $stmt->fetchAll();
    }
}

$zonaFilter = strtoupper(trim((string)($_GET['zona'] ?? '')));
$sql = 'SELECT r.*, COUNT(CASE WHEN p.jumlah > 0 THEN 1 END) AS jenis, COALESCE(SUM(p.jumlah), 0) AS total
        FROM rak r LEFT JOIN penempatan p ON p.rak_id = r.id';
$params = [];
if ($zonaFilter !== '') {
    $sql .= ' WHERE r.zona = ?';
    $params[] = $zonaFilter;
}
$sql .= ' GROUP BY r.id, r.kode_rak, r.zona, r.baris, r.level, r.keterangan, r.created_at ORDER BY r.zona, r.baris, r.level';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$daftar = $stmt->fetchAll();
$zonaList = $pdo->query('SELECT DISTINCT zona FROM rak ORDER BY zona')->fetchAll(PDO::FETCH_COLUMN);

$isEdit = $form['id'] !== '';
$page_title = 'Data Rak';
$page_css   = 'data_rak';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Data Rak</h1>
      <p>Kode rak dibuat otomatis: <code>A-02-3</code> = zona A, baris 02, level 3.</p>
    </div>
    <a href="cetak_label.php?jenis=rak&amp;semua=1&amp;ukuran=besar" class="btn btn-light" target="_blank">Cetak label semua rak</a>
  </header>

  <?php render_flash(); ?>

  <?php if ($lihat): ?>
    <section class="card" id="isi-rak">
      <div class="card-head">
        <h2>Isi rak <code><?= e($lihat['kode_rak']) ?></code></h2>
        <a href="data_rak.php" class="btn btn-light btn-sm">Tutup</a>
      </div>
      <p class="muted small">Zona <?= e($lihat['zona']) ?>, baris <?= e($lihat['baris']) ?>, level <?= e($lihat['level']) ?><?= $lihat['keterangan'] ? ' · ' . e($lihat['keterangan']) : '' ?></p>
      <?php if (!$isiRak): ?>
        <p class="muted">Rak ini kosong.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="table stack">
            <thead><tr><th>Barang</th><th>Kode barcode</th><th class="num">Jumlah</th></tr></thead>
            <tbody>
              <?php foreach ($isiRak as $i): ?>
                <tr>
                  <td data-label="Barang"><?= e($i['nama_barang']) ?></td>
                  <td data-label="Kode"><code><?= e($i['kode_barcode']) ?></code></td>
                  <td data-label="Jumlah" class="num"><?= angka($i['jumlah']) ?> <?= e($i['satuan']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

  <div class="grid-form">
    <section class="card" id="form-rak">
      <h2><?= $isEdit ? 'Edit rak' : 'Tambah rak' ?></h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= e($form['id']) ?>">
        <div class="rak-fields">
          <div class="field">
            <label for="zona">Zona</label>
            <input class="input" id="zona" name="zona" value="<?= e($form['zona']) ?>" maxlength="3" required placeholder="A">
          </div>
          <div class="field">
            <label for="baris">Baris</label>
            <input class="input" id="baris" name="baris" inputmode="numeric" value="<?= e($form['baris']) ?>" maxlength="3" required placeholder="2">
          </div>
          <div class="field">
            <label for="level">Level</label>
            <input class="input" id="level" name="level" inputmode="numeric" value="<?= e($form['level']) ?>" maxlength="2" required placeholder="1">
          </div>
        </div>
        <p class="kode-preview">Kode rak: <code id="kode-preview">-</code></p>
        <div class="field">
          <label for="keterangan">Keterangan</label>
          <input class="input" id="keterangan" name="keterangan" value="<?= e($form['keterangan']) ?>" maxlength="255" placeholder="Misal: barang berat, dekat pintu">
        </div>
        <div class="btn-group">
          <button type="submit" class="btn"><?= $isEdit ? 'Simpan perubahan' : 'Tambah rak' ?></button>
          <?php if ($isEdit): ?><a href="data_rak.php" class="btn btn-light">Batal</a><?php endif; ?>
        </div>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get">
        <div class="field">
          <label for="zona-filter">Zona</label>
          <select class="select" id="zona-filter" name="zona" onchange="this.form.submit()">
            <option value="">Semua zona</option>
            <?php foreach ($zonaList as $z): ?>
              <option value="<?= e($z) ?>"<?= $z === $zonaFilter ? ' selected' : '' ?>>Zona <?= e($z) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <noscript><button type="submit" class="btn btn-light">Tampilkan</button></noscript>
      </form>

      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Kode rak</th><th>Keterangan</th><th class="num">Isi</th><th class="actions">Aksi</th></tr></thead>
          <tbody>
            <?php if (!$daftar): ?>
              <tr><td colspan="4" class="table-empty">Belum ada rak.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar as $r): ?>
              <tr>
                <td data-label="Kode rak"><code><?= e($r['kode_rak']) ?></code></td>
                <td data-label="Keterangan"><?= e($r['keterangan'] ?? '-') ?></td>
                <td data-label="Isi" class="num">
                  <?php if ((int)$r['total'] > 0): ?>
                    <?= angka($r['jenis']) ?> jenis · <?= angka($r['total']) ?> unit
                  <?php else: ?>
                    <span class="badge badge-gray">Kosong</span>
                  <?php endif; ?>
                </td>
                <td class="actions">
                  <a href="?lihat=<?= (int)$r['id'] ?>#isi-rak" class="btn btn-light btn-sm">Lihat isi</a>
                  <a href="?edit=<?= (int)$r['id'] ?>#form-rak" class="btn btn-light btn-sm">Edit</a>
                  <form method="post" data-confirm="Hapus rak <?= e($r['kode_rak']) ?>?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="aksi" value="hapus">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
