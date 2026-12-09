<?php
// Page: Penempatan Barang
// Fungsi: atur dan pindahkan letak barang di rak (lihat PAGES.md no. 6)
$allowed_roles = ['admin', 'staf'];
require_once __DIR__ . '/../includes/auth.php';

$errors = [];
$form = [
    'barang_id' => (string)(int_input($_GET['barang_id'] ?? '') ?? ''),
    'dari_rak'  => (string)(int_input($_GET['dari_rak'] ?? '') ?? ''),
    'ke_rak'    => '',
    'jumlah'    => '',
];

/** Stok barang yang belum punya rak = stok total - jumlah di semua rak. */
function stok_belum_ditempatkan(PDO $pdo, int $barangId): int
{
    $stmt = $pdo->prepare(
        'SELECT b.stok - COALESCE((SELECT SUM(jumlah) FROM penempatan WHERE barang_id = b.id), 0)
         FROM barang b
         WHERE b.id = ?'
    );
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
        $stmt = $pdo->prepare(
            'SELECT p.jumlah, r.kode_rak
             FROM penempatan p
             JOIN rak r ON r.id = p.rak_id
             WHERE p.barang_id = ? AND p.rak_id = ?'
        );
        $stmt->execute([$barangId, $dariRak]);
        if ($row = $stmt->fetch()) {
            $tersedia = (int)$row['jumlah'];
            $kodeDari = $row['kode_rak'];
        }
    }

    if (!$barang) {
        $errors[] = 'Pilih barang.';
    } elseif ($dariRak === null || $tersedia < 1) {
        $errors[] = 'Pilih asal barang yang masih berisi.';
    }
    if ($kodeKe === false) {
        $errors[] = 'Pilih rak tujuan.';
    } elseif ($dariRak !== null && $dariRak === $keRak) {
        $errors[] = 'Rak tujuan harus berbeda dengan rak asal.';
    }
    if (!$jumlah || $jumlah < 1) {
        $errors[] = 'Jumlah minimal 1.';
    } elseif ($jumlah > MAX_JUMLAH) {
        $errors[] = 'Jumlah terlalu besar.';
    } elseif ($tersedia > 0 && $jumlah > $tersedia) {
        $errors[] = 'Jumlah melebihi yang tersedia (' . $tersedia . ').';
    }

    if (!$errors) {
        $userId = (int)$_SESSION['user_id'];
        $now = now_db();
        try {
            $pdo->beginTransaction();
            if ($dariRak) {
                $upd = $pdo->prepare(
                    'UPDATE penempatan
                     SET jumlah = jumlah - ?, updated_by = ?, updated_at = ?
                     WHERE barang_id = ? AND rak_id = ? AND jumlah >= ?'
                );
                $upd->execute([$jumlah, $userId, $now, $barangId, $dariRak, $jumlah]);
                if ($upd->rowCount() !== 1) {
                    throw new RuntimeException('Isi rak asal sudah berubah. Muat ulang lalu coba lagi.');
                }
                $pdo->prepare('DELETE FROM penempatan WHERE barang_id = ? AND rak_id = ? AND jumlah <= 0')
                    ->execute([$barangId, $dariRak]);
            } else {
                $lock = $pdo->prepare('SELECT stok FROM barang WHERE id = ? FOR UPDATE');
                $lock->execute([$barangId]);
                $stokTotal = (int)$lock->fetchColumn();
                $sumStmt = $pdo->prepare('SELECT COALESCE(SUM(jumlah), 0) FROM penempatan WHERE barang_id = ? FOR UPDATE');
                $sumStmt->execute([$barangId]);
                $sudahDiRak = (int)$sumStmt->fetchColumn();
                if (($stokTotal - $sudahDiRak) < $jumlah) {
                    throw new RuntimeException('Stok yang belum ditempatkan sudah berubah. Muat ulang lalu coba lagi.');
                }
            }

            $pdo->prepare(
                'INSERT INTO penempatan (barang_id, rak_id, jumlah, updated_by, updated_at)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   jumlah = jumlah + VALUES(jumlah),
                   updated_by = VALUES(updated_by),
                   updated_at = VALUES(updated_at)'
            )->execute([$barangId, $keRak, $jumlah, $userId, $now]);

            $pdo->commit();
            $asalLabel = $dariRak ? 'rak ' . $kodeDari : $kodeDari;
            flash('success', $jumlah . ' ' . $barang['satuan'] . ' ' . $barang['nama_barang'] . ' dipindahkan dari ' . $asalLabel . ' ke rak ' . $kodeKe . '.');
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
    'SELECT b.id, b.kode_barcode, b.nama_barang, b.satuan, b.stok, COALESCE(SUM(p.jumlah), 0) AS ditempatkan
     FROM barang b LEFT JOIN penempatan p ON p.barang_id = b.id
     GROUP BY b.id, b.kode_barcode, b.nama_barang, b.satuan, b.stok
     ORDER BY b.nama_barang'
)->fetchAll();

$asal = [];
$belumJenis = 0;
$belumUnit = 0;
foreach ($barangList as $b) {
    $belum = (int)$b['stok'] - (int)$b['ditempatkan'];
    if ($belum > 0) {
        $asal[$b['id']][] = ['id' => 0, 'kode' => 'Belum ditempatkan', 'jumlah' => $belum];
        $belumJenis++;
        $belumUnit += $belum;
    }
}
foreach ($pdo->query(
    'SELECT p.barang_id, p.rak_id, p.jumlah, r.kode_rak
     FROM penempatan p
     JOIN rak r ON r.id = p.rak_id
     WHERE p.jumlah > 0
     ORDER BY r.zona, r.baris, r.level'
) as $p) {
    $asal[$p['barang_id']][] = ['id' => (int)$p['rak_id'], 'kode' => $p['kode_rak'], 'jumlah' => (int)$p['jumlah']];
}

$rakList = $pdo->query('SELECT id, kode_rak, zona, keterangan FROM rak ORDER BY zona, baris, level')->fetchAll();
$zonaList = array_values(array_unique(array_column($rakList, 'zona')));

// Daftar penempatan saat ini dengan filter + pagination
$zona   = strtoupper(trim((string)($_GET['zona'] ?? '')));
$rakF   = int_input($_GET['rak'] ?? '');
$q      = trim((string)($_GET['q'] ?? ''));
$where  = ['p.jumlah > 0'];
$params = [];

if ($zona !== '') {
    $where[] = 'r.zona = :zona';
    $params['zona'] = $zona;
}
if ($rakF) {
    $where[] = 'r.id = :rak';
    $params['rak'] = $rakF;
}
if ($q !== '') {
    $where[] = "(b.nama_barang LIKE :q1 ESCAPE '!' OR b.kode_barcode LIKE :q2 ESCAPE '!')";
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
}

$whereSql = implode(' AND ', $where);
$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM penempatan p
     JOIN barang b ON b.id = p.barang_id
     JOIN rak r ON r.id = p.rak_id
     WHERE $whereSql"
);
$countStmt->execute($params);
$total = (int)$countStmt->fetchColumn();
[$page, $offset, $pages] = paginate($total, 15);

$stmt = $pdo->prepare(
    "SELECT p.barang_id, p.rak_id, p.jumlah, p.updated_at,
            r.kode_rak, r.zona, r.baris, r.level,
            b.nama_barang, b.kode_barcode, b.satuan,
            u.nama AS diubah_oleh
     FROM penempatan p
     JOIN barang b ON b.id = p.barang_id
     JOIN rak r ON r.id = p.rak_id
     LEFT JOIN users u ON u.id = p.updated_by
     WHERE $whereSql
     ORDER BY r.zona, r.baris, r.level, b.nama_barang
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $k => $v) {
    $stmt->bindValue($k, $v);
}
$stmt->bindValue('limit', 15, PDO::PARAM_INT);
$stmt->bindValue('offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$daftar = $stmt->fetchAll();

$hasFilter = $zona !== '' || $rakF || $q !== '';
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

  <?php if ($belumJenis > 0): ?>
    <div class="alert alert-info" role="status">
      Ada <strong><?= angka($belumJenis) ?> jenis barang</strong> (<?= angka($belumUnit) ?> unit) yang belum ditempatkan di rak. Pilih <em>Belum ditempatkan</em> pada kolom <strong>Dari</strong> untuk menaruhnya ke rak.
    </div>
  <?php endif; ?>

  <?php render_cara_pakai('penempatan', [
      'Scan barcode atau pilih barang yang akan dipindah.',
      'Pilih Dari (rak asal atau stok yang belum ditempatkan) dan Ke rak (rak tujuan).',
      'Isi jumlah yang dipindah, lalu tekan Pindahkan.',
      'Pindahkan barangnya secara fisik ke rak tujuan supaya sesuai catatan.',
    ]); ?>

  <div class="grid-form">
    <section class="card" id="form-penempatan">
      <h2>Pindahkan barang</h2>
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
            <?php foreach ($barangList as $b): ?>
              <?php if (!empty($asal[$b['id']])): ?>
                <?php $belum = max(0, (int)$b['stok'] - (int)$b['ditempatkan']); ?>
                <option value="<?= (int)$b['id'] ?>" data-kode="<?= e($b['kode_barcode']) ?>" data-satuan="<?= e($b['satuan']) ?>"<?= (string)$b['id'] === $form['barang_id'] ? ' selected' : '' ?>>
                  <?= e($b['nama_barang']) ?> (stok <?= angka($b['stok']) ?> <?= e($b['satuan']) ?><?= $belum > 0 ? ', ' . angka($belum) . ' belum di rak' : '' ?>)
                </option>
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
              <option value="<?= (int)$r['id'] ?>"<?= (string)$r['id'] === $form['ke_rak'] ? ' selected' : '' ?>>
                <?= e($r['kode_rak']) ?><?= $r['keterangan'] ? ' · ' . e($r['keterangan']) : '' ?>
              </option>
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
      <div class="card-head">
        <h2>Daftar penempatan saat ini</h2>
        <span class="badge badge-gray"><?= angka($total) ?> posisi</span>
      </div>

      <form class="toolbar" method="get" role="search">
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
              <option value="<?= (int)$r['id'] ?>" data-zona="<?= e($r['zona']) ?>"<?= (int)$r['id'] === $rakF ? ' selected' : '' ?>><?= e($r['kode_rak']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="f-q">Barang</label>
          <input class="input" type="search" id="f-q" name="q" value="<?= e($q) ?>" placeholder="Nama atau barcode">
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
        <?php if ($hasFilter): ?>
          <a href="penempatan.php" class="btn btn-light">Reset</a>
        <?php endif; ?>
      </form>

      <div class="table-wrap">
        <table class="table stack">
          <thead>
            <tr>
              <th>Rak</th>
              <th>Barang</th>
              <th class="num">Jumlah</th>
              <th>Terakhir diubah</th>
              <th class="actions">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$daftar): ?>
              <tr><td colspan="5" class="table-empty"><?= $hasFilter ? 'Tidak ada penempatan yang cocok dengan filter.' : 'Belum ada barang yang ditempatkan di rak.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($daftar as $d): ?>
              <tr>
                <td data-label="Rak">
                  <div>
                    <code><?= e($d['kode_rak']) ?></code><br>
                    <span class="small muted">Zona <?= e($d['zona']) ?> · Baris <?= e($d['baris']) ?> · Lv <?= e($d['level']) ?></span>
                  </div>
                </td>
                <td data-label="Barang">
                  <div>
                    <strong><?= e($d['nama_barang']) ?></strong><br>
                    <code><?= e($d['kode_barcode']) ?></code>
                  </div>
                </td>
                <td data-label="Jumlah" class="num">
                  <span class="badge badge-gray"><?= angka($d['jumlah']) ?> <?= e($d['satuan']) ?></span>
                </td>
                <td data-label="Terakhir diubah" class="small">
                  <div>
                    <?= e(format_waktu($d['updated_at'])) ?><br>
                    <span class="muted"><?= e($d['diubah_oleh'] ?? '-') ?></span>
                  </div>
                </td>
                <td class="actions">
                  <a href="?barang_id=<?= (int)$d['barang_id'] ?>&amp;dari_rak=<?= (int)$d['rak_id'] ?>#form-penempatan"
                     class="btn btn-light btn-sm btn-pindah"
                     data-barang="<?= (int)$d['barang_id'] ?>"
                     data-rak="<?= (int)$d['rak_id'] ?>">Pindah</a>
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

<script type="application/json" id="asal-data"><?= json_encode($asal, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
