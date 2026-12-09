<?php
// Page: Data Barang
// Fungsi: CRUD master data barang + foto, kode barcode otomatis, import CSV/Excel,
//         pilih barang untuk cetak label (lihat PAGES.md no. 4)
$allowed_roles = ['admin'];
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/barcode.php';

const FOTO_DIR      = __DIR__ . '/../assets/uploads/barang/';
const FOTO_MAX_BYTE = 2 * 1024 * 1024;
const IMPORT_MAX    = 1000;

// Endpoint AJAX: kode barcode baru yang belum dipakai
if (($_GET['ajax'] ?? '') === 'kode_baru') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['kode' => generate_kode_barang($pdo)]);
    exit;
}

/**
 * Validasi satu barang (dari form atau baris CSV).
 * Mengembalikan [daftar error, data siap simpan].
 */
function validasi_barang(array $in): array
{
    $err = [];
    $kode    = trim((string)($in['kode_barcode'] ?? ''));
    $nama    = trim((string)($in['nama_barang'] ?? ''));
    $kat     = trim((string)($in['kategori'] ?? ''));
    $satuan  = trim((string)($in['satuan'] ?? ''));
    $beratS  = trim((string)($in['berat_standar'] ?? ''));
    $minS    = trim((string)($in['stok_minimum'] ?? ''));
    $berat   = $beratS === '' ? null : decimal_input($beratS);
    $minimum = $minS === '' ? 0 : int_input($minS);

    if (!preg_match('/^[A-Za-z0-9\-]{3,50}$/', $kode)) {
        $err[] = 'Kode barcode wajib 3-50 karakter (huruf, angka, atau tanda -).';
    }
    if ($nama === '' || mb_strlen($nama) > 150) {
        $err[] = 'Nama barang wajib diisi (maksimal 150 karakter).';
    }
    if ($satuan === '' || mb_strlen($satuan) > 20) {
        $err[] = 'Satuan wajib diisi, misalnya pcs, karung, atau box.';
    }
    if (mb_strlen($kat) > 50) {
        $err[] = 'Kategori maksimal 50 karakter.';
    }
    if ($beratS !== '' && ($berat === null || $berat > MAX_BERAT)) {
        $err[] = 'Berat per satuan harus angka, misalnya 25 atau 1,5.';
    }
    if ($minimum === null || $minimum > MAX_JUMLAH) {
        $err[] = 'Stok minimum harus angka bulat 0 atau lebih.';
    }
    return [$err, [
        'kode'     => $kode,
        'nama'     => $nama,
        'kategori' => $kat === '' ? null : $kat,
        'satuan'   => $satuan,
        'berat'    => $berat,
        'minimum'  => $minimum ?? 0,
    ]];
}

/**
 * Simpan foto upload dengan aman: cek ukuran & isi file (bukan hanya nama),
 * nama file acak, dan bila GD tersedia gambar dibuat ulang + diperkecil maks 800px
 * (membuang data tersembunyi di dalam file).
 * Mengembalikan [nama file atau null, pesan error atau null].
 */
function simpan_foto(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null];
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'Foto gagal diupload. Coba lagi.'];
    }
    if ($file['size'] > FOTO_MAX_BYTE) {
        return [null, 'Ukuran foto maksimal 2 MB.'];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null || @getimagesize($file['tmp_name']) === false) {
        return [null, 'Foto harus berupa gambar JPG, PNG, atau WEBP.'];
    }
    if (!is_dir(FOTO_DIR) && !mkdir(FOTO_DIR, 0755, true)) {
        return [null, 'Folder foto tidak bisa dibuat.'];
    }

    $nama = bin2hex(random_bytes(16));
    if (function_exists('imagecreatefromstring')) {
        $img = @imagecreatefromstring((string)file_get_contents($file['tmp_name']));
        if ($img === false) {
            return [null, 'File foto rusak atau tidak dikenali.'];
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 800 / max($w, $h));
        if ($scale < 1) {
            $resized = imagescale($img, (int)round($w * $scale), (int)round($h * $scale));
            imagedestroy($img);
            $img = $resized;
        }
        $nama .= '.jpg';
        $canvas = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255)); // latar putih untuk PNG transparan
        imagecopy($canvas, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        $ok = imagejpeg($canvas, FOTO_DIR . $nama, 85);
        imagedestroy($img);
        imagedestroy($canvas);
        if (!$ok) {
            return [null, 'Foto gagal disimpan.'];
        }
    } else {
        $nama .= '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], FOTO_DIR . $nama)) {
            return [null, 'Foto gagal disimpan.'];
        }
    }
    return [$nama, null];
}

function hapus_foto(?string $nama): void
{
    if ($nama && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nama) && is_file(FOTO_DIR . $nama)) {
        @unlink(FOTO_DIR . $nama);
    }
}

/**
 * Baca file CSV (dari Excel: Simpan Sebagai CSV). Pemisah ; atau , dideteksi otomatis.
 * Mengembalikan [baris data, error].
 */
function baca_csv(string $path): array
{
    $fh = fopen($path, 'r');
    if (!$fh) {
        return [[], ['File tidak bisa dibaca.']];
    }
    $first = (string)fgets($fh);
    $first = preg_replace('/^\xEF\xBB\xBF/', '', $first); // buang BOM dari Excel
    $delim = substr_count($first, ';') >= substr_count($first, ',') ? ';' : ',';
    $header = array_map(fn($h) => strtolower(trim(str_replace(' ', '_', (string)$h))), str_getcsv($first, $delim));
    foreach (['nama_barang', 'satuan'] as $wajib) {
        if (!in_array($wajib, $header, true)) {
            fclose($fh);
            return [[], ['Kolom "' . $wajib . '" tidak ada di baris pertama. Pakai template yang disediakan.']];
        }
    }
    $rows = [];
    $line = 1;
    while (($cols = fgetcsv($fh, 0, $delim)) !== false) {
        $line++;
        if (count(array_filter($cols, fn($c) => trim((string)$c) !== '')) === 0) {
            continue; // baris kosong
        }
        $row = ['_baris' => $line];
        foreach ($header as $i => $h) {
            $row[$h] = (string)($cols[$i] ?? '');
        }
        $rows[] = $row;
        if (count($rows) > IMPORT_MAX) {
            fclose($fh);
            return [[], ['Maksimal ' . IMPORT_MAX . ' barang sekali import. Pecah file menjadi beberapa bagian.']];
        }
    }
    fclose($fh);
    return [$rows, $rows ? [] : ['File tidak berisi data barang.']];
}

$errors = [];
$importErrors = [];
$form = ['id' => '', 'kode_barcode' => '', 'nama_barang' => '', 'kategori' => '', 'satuan' => 'pcs', 'berat_standar' => '', 'stok_minimum' => '5', 'foto' => null];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'hapus') {
        $id = int_input($_POST['id'] ?? '');
        $stmt = $pdo->prepare('SELECT nama_barang, stok, foto FROM barang WHERE id = ?');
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
            hapus_foto($barang['foto']);
            flash('success', 'Barang "' . $barang['nama_barang'] . '" dihapus.');
        }
        redirect('data_barang.php');
    }

    if ($aksi === 'import') {
        $file = $_FILES['file_csv'] ?? null;
        $perbarui = ($_POST['perbarui'] ?? '') === '1';
        $rows = [];
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            $importErrors[] = 'Pilih file CSV terlebih dahulu.';
        } elseif ($file['size'] > 2 * 1024 * 1024) {
            $importErrors[] = 'Ukuran file maksimal 2 MB.';
        } elseif (!preg_match('/\.(csv|txt)$/i', (string)$file['name'])) {
            $importErrors[] = 'File harus berformat .csv. Di Excel: File > Save As > CSV.';
        } else {
            [$rows, $importErrors] = baca_csv($file['tmp_name']);
        }

        $siap = [];
        $kodeDiFile = [];
        $cariNama = $pdo->prepare('SELECT kode_barcode FROM barang WHERE LOWER(nama_barang) = LOWER(?) ORDER BY id LIMIT 1');
        if (!$importErrors) {
            foreach ($rows as $row) {
                if (trim($row['kode_barcode'] ?? '') === '') {
                    // Kode kosong: pakai kode barang yang namanya persis sama (supaya import ulang tidak dobel),
                    // kalau belum ada dibuatkan kode baru otomatis.
                    $cariNama->execute([trim($row['nama_barang'] ?? '')]);
                    $row['kode_barcode'] = $cariNama->fetchColumn() ?: generate_kode_barang($pdo);
                }
                [$err, $data] = validasi_barang($row);
                $kodeKey = strtolower($data['kode']);
                if (isset($kodeDiFile[$kodeKey])) {
                    $err[] = 'Kode ' . $data['kode'] . ' dipakai dua kali di file (baris ' . $kodeDiFile[$kodeKey] . ').';
                }
                $kodeDiFile[$kodeKey] = $row['_baris'];
                foreach ($err as $e) {
                    $importErrors[] = 'Baris ' . $row['_baris'] . ': ' . $e;
                }
                $siap[] = $data;
            }
        }

        if (!$importErrors) {
            $cari = $pdo->prepare('SELECT id FROM barang WHERE kode_barcode = ?');
            $ins = $pdo->prepare('INSERT INTO barang (kode_barcode, nama_barang, kategori, satuan, berat_standar, stok_minimum, stok) VALUES (?, ?, ?, ?, ?, ?, 0)');
            $upd = $pdo->prepare('UPDATE barang SET nama_barang = ?, kategori = ?, satuan = ?, berat_standar = ?, stok_minimum = ? WHERE id = ?');
            $baru = $diperbarui = $dilewati = 0;
            $pdo->beginTransaction();
            try {
                foreach ($siap as $d) {
                    $cari->execute([$d['kode']]);
                    $adaId = $cari->fetchColumn();
                    if ($adaId === false) {
                        $ins->execute([$d['kode'], $d['nama'], $d['kategori'], $d['satuan'], $d['berat'], $d['minimum']]);
                        $baru++;
                    } elseif ($perbarui) {
                        $upd->execute([$d['nama'], $d['kategori'], $d['satuan'], $d['berat'], $d['minimum'], $adaId]);
                        $diperbarui++;
                    } else {
                        $dilewati++;
                    }
                }
                $pdo->commit();
            } catch (PDOException $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            $pesan = 'Import selesai: ' . $baru . ' barang baru';
            if ($perbarui) {
                $pesan .= ', ' . $diperbarui . ' diperbarui';
            } elseif ($dilewati) {
                $pesan .= ', ' . $dilewati . ' dilewati karena kodenya sudah ada';
            }
            flash('success', $pesan . '. Stok diisi lewat Barang Masuk.');
            redirect('data_barang.php');
        }
    }

    if ($aksi === 'simpan') {
        foreach (['id', 'kode_barcode', 'nama_barang', 'kategori', 'satuan', 'berat_standar', 'stok_minimum'] as $k) {
            $form[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
        }
        $id = $form['id'] === '' ? null : int_input($form['id']);
        [$errors, $data] = validasi_barang($form);

        $fotoLama = null;
        if ($id) {
            $stmt = $pdo->prepare('SELECT foto FROM barang WHERE id = ?');
            $stmt->execute([$id]);
            $fotoLama = $stmt->fetchColumn() ?: null;
            $form['foto'] = $fotoLama;
        }

        if (!$errors) {
            $stmt = $pdo->prepare('SELECT id FROM barang WHERE kode_barcode = ? AND id <> ?');
            $stmt->execute([$data['kode'], $id ?? 0]);
            if ($stmt->fetch()) {
                $errors[] = 'Kode barcode ' . $data['kode'] . ' sudah dipakai barang lain.';
            }
        }

        $fotoBaru = null;
        if (!$errors) {
            [$fotoBaru, $fotoErr] = simpan_foto($_FILES['foto'] ?? []);
            if ($fotoErr) {
                $errors[] = $fotoErr;
            }
        }

        if (!$errors) {
            $foto = $fotoLama;
            if ($fotoBaru) {
                $foto = $fotoBaru;
            } elseif (($_POST['hapus_foto'] ?? '') === '1') {
                $foto = null;
            }
            $data['foto'] = $foto;
            if ($id) {
                $data['id'] = $id;
                $pdo->prepare(
                    'UPDATE barang SET kode_barcode = :kode, nama_barang = :nama, kategori = :kategori,
                            satuan = :satuan, berat_standar = :berat, stok_minimum = :minimum, foto = :foto
                     WHERE id = :id'
                )->execute($data);
                flash('success', 'Barang "' . $data['nama'] . '" diperbarui.');
            } else {
                $pdo->prepare(
                    'INSERT INTO barang (kode_barcode, nama_barang, kategori, satuan, berat_standar, stok_minimum, foto, stok)
                     VALUES (:kode, :nama, :kategori, :satuan, :berat, :minimum, :foto, 0)'
                )->execute($data);
                flash('success', 'Barang "' . $data['nama'] . '" ditambahkan. Stok diisi lewat halaman Barang Masuk.');
            }
            if ($foto !== $fotoLama) {
                hapus_foto($fotoLama);
            }
            redirect('data_barang.php');
        }
        hapus_foto($fotoBaru);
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
            'foto'          => $row['foto'],
        ];
    }
}

// Daftar barang: pencarian, filter kategori, urutan, pagination
$q = trim((string)($_GET['q'] ?? ''));
$katF = trim((string)($_GET['kategori'] ?? ''));
$urutan = [
    'nama'      => ['Nama A-Z', 'nama_barang ASC'],
    'stok'      => ['Stok paling sedikit', 'stok ASC, nama_barang ASC'],
    'stok_desc' => ['Stok paling banyak', 'stok DESC, nama_barang ASC'],
    'kategori'  => ['Kategori', 'kategori ASC, nama_barang ASC'],
    'terbaru'   => ['Terbaru ditambahkan', 'id DESC'],
];
$urut = array_key_exists($_GET['urut'] ?? '', $urutan) ? $_GET['urut'] : 'nama';

$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(nama_barang LIKE :q1 ESCAPE '!' OR kode_barcode LIKE :q2 ESCAPE '!')";
    $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $q) . '%';
    $params['q1'] = $like;
    $params['q2'] = $like;
}
if ($katF !== '') {
    $where[] = 'kategori = :kat';
    $params['kat'] = $katF;
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare("SELECT COUNT(*) FROM barang $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
[$page, $offset, $pages] = paginate($total, 10);

// Urutan diambil dari daftar tetap di atas (bukan dari input), jadi aman disisipkan
$stmt = $pdo->prepare("SELECT * FROM barang $whereSql ORDER BY {$urutan[$urut][1]} LIMIT :limit OFFSET :offset");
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
      <p><?= angka($total) ?> barang<?= $q !== '' || $katF !== '' ? ' cocok dengan filter' : ' terdaftar' ?>. Stok bertambah lewat Barang Masuk dan berkurang lewat Barang Keluar.</p>
    </div>
    <div class="btn-group">
      <a href="#import" class="btn btn-light">Import Excel/CSV</a>
      <a href="cetak_label.php?semua=1" class="btn btn-light" target="_blank">Cetak semua label</a>
    </div>
  </header>

  <?php render_flash(); ?>

  <div class="grid-form">
    <section class="card" id="form-barang">
      <h2><?= $isEdit ? 'Edit barang' : 'Tambah barang' ?></h2>
      <?php if ($errors): ?>
        <div class="alert alert-error" role="alert"><?= implode('<br>', array_map('e', $errors)) ?></div>
      <?php endif; ?>
      <form method="post" class="form" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="aksi" value="simpan">
        <input type="hidden" name="id" value="<?= e($form['id']) ?>">
        <div class="field">
          <label for="kode_barcode">Kode barcode</label>
          <div class="input-row">
            <input class="input" id="kode_barcode" name="kode_barcode" value="<?= e($form['kode_barcode']) ?>" maxlength="50" required placeholder="Scan atau ketik kode">
            <button type="button" class="btn btn-light" id="btn-kode-otomatis">Buat otomatis</button>
          </div>
          <span class="hint" id="kode-hint">Barang tanpa barcode pabrik? Tekan "Buat otomatis", lalu cetak labelnya.</span>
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
        <div class="field">
          <label for="foto">Foto barang</label>
          <div class="foto-field">
            <img id="foto-preview" class="foto-preview" alt="" <?= $form['foto'] ? 'src="../assets/uploads/barang/' . e($form['foto']) . '"' : 'hidden' ?>>
            <input class="input" type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp">
          </div>
          <span class="hint">JPG, PNG, atau WEBP, maksimal 2 MB. Di HP bisa langsung ambil foto dari kamera.</span>
          <?php if ($isEdit && $form['foto']): ?>
            <label class="check"><input type="checkbox" name="hapus_foto" value="1"> Hapus foto ini</label>
          <?php endif; ?>
        </div>
        <div class="btn-group">
          <button type="submit" class="btn"><?= $isEdit ? 'Simpan perubahan' : 'Tambah barang' ?></button>
          <?php if ($isEdit): ?>
            <a href="data_barang.php" class="btn btn-light">Batal</a>
            <a href="barang_detail.php?id=<?= (int)$form['id'] ?>" class="btn btn-light">Lihat detail</a>
          <?php endif; ?>
        </div>
      </form>
    </section>

    <section class="card">
      <form class="toolbar" method="get" role="search">
        <div class="field">
          <label for="q">Cari</label>
          <input class="input" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama atau kode">
        </div>
        <div class="field">
          <label for="f-kategori">Kategori</label>
          <select class="select" id="f-kategori" name="kategori">
            <option value="">Semua</option>
            <?php foreach ($kategoriList as $k): ?>
              <option value="<?= e($k) ?>"<?= $k === $katF ? ' selected' : '' ?>><?= e($k) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="urut">Urutkan</label>
          <select class="select" id="urut" name="urut">
            <?php foreach ($urutan as $key => [$label]): ?>
              <option value="<?= e($key) ?>"<?= $key === $urut ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="btn btn-light">Tampilkan</button>
        <?php if ($q !== '' || $katF !== '' || $urut !== 'nama'): ?><a href="data_barang.php" class="btn btn-light">Reset</a><?php endif; ?>
      </form>

      <form method="get" action="cetak_label.php" id="form-label" target="_blank">
        <div class="label-bar">
          <label class="check"><input type="checkbox" id="pilih-semua"> Pilih semua di halaman ini</label>
          <button type="submit" class="btn btn-sm" id="btn-cetak-terpilih" disabled><span>Cetak label terpilih (<span id="jml-terpilih">0</span>)</span></button>
        </div>
      </form>

      <div class="table-wrap">
        <table class="table stack">
          <thead>
            <tr><th class="col-pilih"><span class="sr-only">Pilih</span></th><th>Barang</th><th>Kategori</th><th class="num">Stok</th><th class="actions">Aksi</th></tr>
          </thead>
          <tbody>
            <?php if (!$daftar): ?>
              <tr><td colspan="5" class="table-empty"><?= $q !== '' || $katF !== '' ? 'Tidak ada barang yang cocok dengan filter.' : 'Belum ada barang. Tambahkan lewat form di samping, atau import dari Excel.' ?></td></tr>
            <?php endif; ?>
            <?php foreach ($daftar as $b): ?>
              <?php $menipis = (int)$b['stok'] <= (int)$b['stok_minimum']; ?>
              <tr>
                <td class="col-pilih" data-label="Cetak label"><input type="checkbox" name="id[]" value="<?= (int)$b['id'] ?>" form="form-label" class="pilih-barang" aria-label="Pilih <?= e($b['nama_barang']) ?> untuk cetak label"></td>
                <td data-label="Barang">
                  <a class="barang-cell" href="barang_detail.php?id=<?= (int)$b['id'] ?>">
                    <?php if ($b['foto']): ?>
                      <img class="thumb" src="../assets/uploads/barang/<?= e($b['foto']) ?>" alt="" loading="lazy">
                    <?php else: ?>
                      <span class="thumb thumb-empty" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($b['nama_barang'], 0, 1))) ?></span>
                    <?php endif; ?>
                    <span><strong><?= e($b['nama_barang']) ?></strong><br><code><?= e($b['kode_barcode']) ?></code></span>
                  </a>
                </td>
                <td data-label="Kategori"><?= e($b['kategori'] ?? '-') ?></td>
                <td data-label="Stok" class="num">
                  <span class="badge <?= $menipis ? 'badge-amber' : 'badge-gray' ?>"><?= angka($b['stok']) ?> <?= e($b['satuan']) ?></span>
                </td>
                <td class="actions">
                  <a href="barang_detail.php?id=<?= (int)$b['id'] ?>" class="btn btn-light btn-sm">Detail</a>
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

  <section class="card" id="import">
    <h2>Import banyak barang dari Excel/CSV</h2>
    <?php if ($importErrors): ?>
      <div class="alert alert-error" role="alert">
        <strong>Belum ada yang diimport.</strong> Perbaiki dulu di file lalu upload lagi:
        <ul class="import-errors">
          <?php foreach (array_slice($importErrors, 0, 20) as $ie): ?><li><?= e($ie) ?></li><?php endforeach; ?>
          <?php if (count($importErrors) > 20): ?><li>... dan <?= count($importErrors) - 20 ?> kesalahan lain.</li><?php endif; ?>
        </ul>
      </div>
    <?php endif; ?>
    <ol class="import-steps">
      <li>Download <a href="../assets/template_import_barang.csv" download>template CSV</a>, lalu buka di Excel.</li>
      <li>Isi satu barang per baris. Kolom <strong>kode_barcode</strong> boleh dikosongkan, nanti dibuatkan otomatis.</li>
      <li>Simpan di Excel: <strong>File &rarr; Save As &rarr; CSV</strong>, lalu upload di bawah.</li>
    </ol>
    <form method="post" enctype="multipart/form-data" class="import-form">
      <?= csrf_field() ?>
      <input type="hidden" name="aksi" value="import">
      <div class="field">
        <label for="file_csv">File CSV</label>
        <input class="input" type="file" id="file_csv" name="file_csv" accept=".csv,text/csv" required>
      </div>
      <label class="check"><input type="checkbox" name="perbarui" value="1"> Perbarui barang yang kodenya sudah ada (kalau tidak dicentang, dilewati)</label>
      <button type="submit" class="btn">Import</button>
    </form>
    <p class="small muted">Stok tidak ikut diimport. Isi stok lewat Barang Masuk supaya tercatat di rak mana barang disimpan.</p>
  </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
