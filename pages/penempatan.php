<?php
// Page: Penempatan Barang
// Fungsi: atur dan pindahkan letak barang di rak (lihat PAGES.md no. 6)
$allowed_roles = ['admin', 'staf'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = ['barang_id' => '', 'dari_rak' => '', 'ke_rak' => '', 'jumlah' => ''];

/** Stok barang yang belum punya rak = stok total - jumlah di semua rak. */
function stok_belum_ditempatkan(PDO $pdo, int $barangId): int
{
    $stmt = $pdo->prepare('SELECT b.stok - COALESCE((SELECT SUM(jumlah) FROM penempatan WHERE barang_id = b.id), 0) FROM barang b WHERE b.id = ?');
    $stmt->execute([$barangId]);
    return max(0, (int)$stmt->fetchColumn());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form = [
        'barang_id' => trim((string)($_POST['barang_id'] ?? '')),
        'dari_rak'  => trim((string)($_POST['dari_rak'] ?? '')),
        'ke_rak'    => trim((string)($_POST['ke_rak'] ?? '')),
        'jumlah'    => trim((string)($_POST['jumlah'] ?? '')),
    ];
    $barangId = int_input($form['barang_id']);
    $dariRak  = int_input($form['dari_rak']);   // 0 = stok yang belum punya rak
    $keRak    = int_input($form['ke_rak']);
    $jumlah   = int_input($form['jumlah']);

    $stmt = $pdo->prepare('SELECT nama_barang, satuan FROM barang WHERE id = ?');
    $stmt->execute([$barangId]);
    $barang = $stmt->fetch();
    $stmt = $pdo->prepare('SELECT kode_rak FROM rak WHERE id = ?');
    $stmt->execute([$keRak]);
    $kodeKe = $stmt->fetchColumn();

    $tersedia = 0;
    $kodeDari = 'belum ditempatkan';
    if ($barang && $dariRak === 0) {
        $tersedia = stok_belum_ditempatkan($pdo, $barangId);
    } elseif ($barang && $dariRak) {
        $stmt = $pdo->prepare('SELECT p.jumlah, r.kode_rak FROM penempatan p JOIN rak r ON r.id = p.rak_id WHERE p.barang_id = ? AND p.rak_id = ?');
        $stmt->execute([$barangId, $dariRak]);
        if ($row = $stmt->fetch()) {
            $tersedia = (int)$row['jumlah'];
            $kodeDari = $row['kode_rak'];
        }
    }

    if (!$barang) $errors[] = 'Pilih barang.';
    elseif ($dariRak === null || $tersedia < 1) $errors[] = 'Pilih asal barang yang masih berisi.';
    if ($kodeKe === false) $errors[] = 'Pilih rak tujuan.';
    elseif ($dariRak !== null && $dariRak === $keRak) $errors[] = 'Rak tujuan harus berbeda dengan rak asal.';
    if (!$jumlah || $jumlah < 1) $errors[] = 'Jumlah minimal 1.';
    elseif ($tersedia > 0 && $jumlah > $tersedia) $errors[] = 'Jumlah melebihi yang tersedia (' . $tersedia . ').';

    if (!$errors) {
        $userId = (int)$_SESSION['user_id'];
        $now = now_db();
        try {
            $pdo->beginTransaction();
            if ($dariRak) {
                $upd = $pdo->prepare('UPDATE penempatan SET jumlah = jumlah - ?, updated_by = ?, updated_at = ? WHERE barang_id = ? AND rak_id = ? AND jumlah >= ?');
                $upd->execute([$jumlah, $userId, $now, $barangId, $dariRak, $jumlah]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Isi rak asal sudah berubah. Muat ulang lalu coba lagi.');
                }
                $pdo->prepare('DELETE FROM penempatan WHERE barang_id = ? AND rak_id = ? AND jumlah <= 0')->execute([$barangId, $dariRak]);
            } elseif (stok_belum_ditempatkan($pdo, $barangId) < $jumlah) {
                throw new RuntimeException('Stok yang belum ditempatkan sudah berubah. Muat ulang lalu coba lagi.');
            }
            $upd = $pdo->prepare('UPDATE penempatan SET jumlah = jumlah + ?, updated_by = ?, updated_at = ? WHERE barang_id = ? AND rak_id = ?');
            $upd->execute([$jumlah, $userId, $now, $barangId, $keRak]);
            if ($upd->rowCount() === 0) {
                $pdo->prepare('INSERT INTO penempatan (barang_id, rak_id, jumlah, updated_by, updated_at) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$barangId, $keRak, $jumlah, $userId, $now]);
            }
            $pdo->commit();
            flash('success', $jumlah . ' ' . $barang['satuan'] . ' ' . $barang['nama_barang'] . ' dipindahkan dari ' . $kodeDari . ' ke rak ' . $kodeKe . '.');
            redirect('penempatan.php');
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            $errors[] = $ex->getMessage();
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Gagal menyimpan. Coba lagi.';
        }
    }
}

// Data untuk form: semua barang + asal yang tersedia (rak berisi atau stok belum ditempatkan)
$barangList = $pdo->query(
    'SELECT b.id, b.nama_barang, b.satuan, b.stok, COALESCE(SUM(p.jumlah), 0) AS ditempatkan
     FROM barang b LEFT JOIN penempatan p ON p.barang_id = b.id
     GROUP BY b.id, b.nama_barang, b.satuan, b.stok
     ORDER BY b.nama_barang'
)->fetchAll();
$asal = [];
foreach ($barangList as $b) {
    $belum = (int)$b['stok'] - (int)$b['ditempatkan'];
    if ($belum > 0) {
        $asal[$b['id']][] = ['id' => 0, 'kode' => 'Belum ditempatkan', 'jumlah' => $belum];
    }
}
foreach ($pdo->query('SELECT p.barang_id, p.rak_id, p.jumlah, r.kode_rak FROM penempatan p JOIN rak r ON r.id = p.rak_id WHERE p.jumlah > 0 ORDER BY r.zona, r.baris, r.level') as $p) {
    $asal[$p['barang_id']][] = ['id' => (int)$p['rak_id'], 'kode' => $p['kode_rak'], 'jumlah' => (int)$p['jumlah']];
}
$rakList = $pdo->query('SELECT id, kode_rak, zona FROM rak ORDER BY zona, baris, level')->fetchAll();
$zonaList = array_values(array_unique(array_column($rakList, 'zona')));

// Daftar penempatan saat ini dengan filter
$zona  = strtoupper(trim((string)($_GET['zona'] ?? '')));
$rakF  = int_input($_GET['rak'] ?? '');
$q     = trim((string)($_GET['q'] ?? ''));
$where = ['p.jumlah > 0'];
$params = [];
if ($zona !== '') { $where[] = 'r.zona = :zona'; $params['zona'] = $zona; }
if ($rakF)        { $where[] = 'r.id = :rak';    $params['rak'] = $rakF; }
if ($q !== '')    { $where[] = "b.nama_barang LIKE :q ESCAPE '!'"; $params['q'] = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%'; }
$stmt = $pdo->prepare(
    'SELECT p.jumlah, p.updated_at, r.kode_rak, b.nama_barang, b.kode_barcode, b.satuan, u.nama AS diubah_oleh
     FROM penempatan p
     JOIN barang b ON b.id = p.barang_id
     JOIN rak r ON r.id = p.rak_id
     LEFT JOIN users u ON u.id = p.updated_by
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY r.zona, r.baris, r.level, b.nama_barang'
);
$stmt->execute($params);
$daftar = $stmt->fetchAll();

$page_title = 'Penempatan Barang';
$page_css   = 'penempatan';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <header class="page-header">
    <div>
      <h1>Penempatan Barang</h1>
      <p>Pindahkan barang antar rak supaya hasil pencarian selalu sesuai letak sebenarnya.</p>
    </div>
  </header>

  <?php render_flash(); ?>

  <?php render_cara_pakai('penempatan', [
      'Pilih barang yang dipindah.',
      'Pilih Dari (rak asal) dan Ke rak (rak tujuan).',
      'Isi jumlah yang dipindah, lalu tekan Pindahkan.',
      'Pindahkan barangnya secara fisik ke rak tujuan supaya sesuai catatan.',
    ]); ?>

  <div class="grid-form">
    <section class="card">
      <h2>Pindahkan barang</h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?>
        <div class="field">
          <label for="barang_id">Barang</label>
          <select class="select" id="barang_id" name="barang_id" required>
            <option value="">Pilih barang</option>
            <?php foreach ($barangList as $b): ?>
              <?php if (!empty($asal[$b['id']])): ?>
                <option value="<?= (int)$b['id'] ?>" data-satuan="<?= e($b['satuan']) ?>"<?= (string)$b['id'] === $form['barang_id'] ? ' selected' : '' ?>><?= e($b['nama_barang']) ?></option>
              <?php endif; ?>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="dari_rak">Dari</label>
          <select class="select" id="dari_rak" name="dari_rak" required data-selected="<?= e($form['dari_rak']) ?>">
            <option value="">Pilih barang dulu</option>
          </select>
        </div>
        <div class="field">
          <label for="ke_rak">Ke rak</label>
          <select class="select" id="ke_rak" name="ke_rak" required>
            <option value="">Pilih rak tujuan</option>
            <?php foreach ($rakList as $r): ?>
              <option value="<?= (int)$r['id'] ?>"<?= (string)$r['id'] === $form['ke_rak'] ? ' selected' : '' ?>><?= e($r['kode_rak']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="jumlah">Jumlah <span class="muted" id="satuan-label"></span></label>
          <input class="input" id="jumlah" name="jumlah" type="number" min="1" step="1" value="<?= e($form['jumlah']) ?>" required>
          <span class="hint" id="sisa-hint"></span>
        </div>
        <p class="small muted">Perubahan dicatat atas nama <strong><?= e($_SESSION['nama'] ?? '') ?></strong> beserta waktunya.</p>
        <button type="submit" class="btn">Pindahkan</button>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get">
        <div class="field">
          <label for="f-zona">Zona</label>
          <select class="select" id="f-zona" name="zona">
            <option value="">Semua</option>
            <?php foreach ($zonaList as $z): ?>
              <option value="<?= e($z) ?>"<?= $z === $zona ? ' selected' : '' ?>>Zona <?= e($z) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="f-rak">Rak</label>
          <select class="select" id="f-rak" name="rak">
            <option value="">Semua</option>
            <?php foreach ($rakList as $r): ?>
              <option value="<?= (int)$r['id'] ?>"<?= (int)$r['id'] === $rakF ? ' selected' : '' ?>><?= e($r['kode_rak']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="f-q">Barang</label>
          <input class="input" type="search" id="f-q" name="q" value="<?= e($q) ?>" placeholder="Nama barang">
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
      </form>
      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Rak</th><th>Barang</th><th class="num">Jumlah</th><th>Terakhir diubah</th></tr></thead>
          <tbody>
            <?php if (!$daftar): ?>
              <tr><td colspan="4" class="table-empty">Tidak ada penempatan yang cocok.</td></tr>
            <?php endif; ?>
            <?php foreach ($daftar as $d): ?>
              <tr>
                <td data-label="Rak"><code><?= e($d['kode_rak']) ?></code></td>
                <td data-label="Barang"><?= e($d['nama_barang']) ?><br><span class="small muted"><?= e($d['kode_barcode']) ?></span></td>
                <td data-label="Jumlah" class="num"><?= angka($d['jumlah']) ?> <?= e($d['satuan']) ?></td>
                <td data-label="Terakhir diubah" class="small"><?= e(format_waktu($d['updated_at'])) ?><br><span class="muted"><?= e($d['diubah_oleh'] ?? '-') ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</main>

<script type="application/json" id="asal-data"><?= json_encode($asal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
