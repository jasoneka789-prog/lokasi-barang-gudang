<?php
// Page: Detail Barang
// Fungsi: foto & data barang, peta lokasi di gudang (zona, baris, level), dan riwayat masuk/keluar.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/barcode.php';

$id = int_input($_GET['id'] ?? '');
$stmt = $pdo->prepare('SELECT * FROM barang WHERE id = ?');
$stmt->execute([$id]);
$barang = $stmt->fetch();
if (!$barang) {
    flash('error', 'Barang tidak ditemukan.');
    redirect(has_role('admin') ? 'data_barang.php' : 'cari_barang.php');
}

// Semua rak, beserta isi barang ini di rak tersebut (0 kalau tidak ada)
$stmt = $pdo->prepare(
    'SELECT r.id, r.kode_rak, r.zona, r.baris, r.level, r.keterangan, COALESCE(p.jumlah, 0) AS jumlah
     FROM rak r
     LEFT JOIN penempatan p ON p.rak_id = r.id AND p.barang_id = ?
     ORDER BY r.zona, r.baris, r.level'
);
$stmt->execute([$barang['id']]);
$semuaRak = $stmt->fetchAll();

// Kelompokkan per zona -> baris (kolom) -> level (susun)
$peta = [];
$lokasi = [];
$maxLevel = [];
foreach ($semuaRak as $r) {
    $peta[$r['zona']][$r['baris']][$r['level']] = $r;
    $maxLevel[$r['zona']] = max($maxLevel[$r['zona']] ?? 0, (int)$r['level']);
    if ((int)$r['jumlah'] > 0) {
        $lokasi[] = $r;
    }
}
$diRak = array_sum(array_map(fn($r) => (int)$r['jumlah'], $lokasi));
$belumDitempatkan = max(0, (int)$barang['stok'] - $diRak);
$zonaAda = array_values(array_unique(array_column($lokasi, 'zona')));

$stmt = $pdo->prepare(
    'SELECT t.tipe, t.jumlah, t.berat, t.waktu, t.keterangan, r.kode_rak, u.nama
     FROM transaksi t
     JOIN users u ON u.id = t.user_id
     LEFT JOIN rak r ON r.id = t.rak_id
     WHERE t.barang_id = ?
     ORDER BY t.waktu DESC, t.id DESC
     LIMIT 20'
);
$stmt->execute([$barang['id']]);
$riwayat = $stmt->fetchAll();

$menipis = (int)$barang['stok'] <= (int)$barang['stok_minimum'];
$bolehTransaksi = has_role('admin', 'staf');

$page_title = $barang['nama_barang'];
$page_css   = 'barang_detail';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page">
  <nav class="breadcrumb small" aria-label="Navigasi">
    <a href="<?= has_role('admin') ? 'data_barang.php' : 'cari_barang.php' ?>"><?= has_role('admin') ? 'Data Barang' : 'Cari Barang' ?></a> / Detail
  </nav>

  <?php render_flash(); ?>

  <section class="card detail-head">
    <div class="detail-foto">
      <?php if ($barang['foto']): ?>
        <img src="../assets/uploads/barang/<?= e($barang['foto']) ?>" alt="Foto <?= e($barang['nama_barang']) ?>">
      <?php else: ?>
        <div class="foto-kosong">
          <span aria-hidden="true"><?= e(mb_strtoupper(mb_substr($barang['nama_barang'], 0, 1))) ?></span>
          <small>Belum ada foto</small>
        </div>
      <?php endif; ?>
    </div>
    <div class="detail-info">
      <h1><?= e($barang['nama_barang']) ?></h1>
      <p class="detail-meta">
        <code><?= e($barang['kode_barcode']) ?></code>
        <?php if ($barang['kategori']): ?><span class="badge badge-blue"><?= e($barang['kategori']) ?></span><?php endif; ?>
        <span class="badge <?= $menipis ? 'badge-amber' : 'badge-green' ?>"><?= $menipis ? 'Stok menipis' : 'Stok aman' ?></span>
      </p>
      <dl class="detail-angka">
        <div><dt>Stok total</dt><dd><?= angka($barang['stok']) ?> <?= e($barang['satuan']) ?></dd></div>
        <div><dt>Stok minimum</dt><dd><?= angka($barang['stok_minimum']) ?> <?= e($barang['satuan']) ?></dd></div>
        <div><dt>Berat per <?= e($barang['satuan']) ?></dt><dd><?= $barang['berat_standar'] === null ? '-' : angka($barang['berat_standar'], 2) . ' kg' ?></dd></div>
        <div><dt>Disimpan di</dt><dd><?= count($lokasi) ?> rak</dd></div>
      </dl>
      <div class="btn-group">
        <?php if ($bolehTransaksi): ?>
          <a class="btn" href="barang_keluar.php?barang_id=<?= (int)$barang['id'] ?>">Ambil barang</a>
          <a class="btn btn-light" href="barang_masuk.php?barang_id=<?= (int)$barang['id'] ?>">Catat barang masuk</a>
          <a class="btn btn-light" href="cetak_label.php?id[]=<?= (int)$barang['id'] ?>" target="_blank">Cetak label</a>
        <?php endif; ?>
        <?php if (has_role('admin')): ?>
          <a class="btn btn-light" href="data_barang.php?edit=<?= (int)$barang['id'] ?>#form-barang">Edit</a>
        <?php endif; ?>
      </div>
    </div>
    <div class="detail-barcode" aria-label="Barcode barang">
      <?= barcode_svg($barang['kode_barcode'], 50, 1.6) ?>
    </div>
  </section>

  <section class="card">
    <div class="card-head">
      <h2>Lokasi di gudang</h2>
      <?php if ($lokasi): ?>
        <span class="small muted">Ada di zona <?= e(implode(', ', $zonaAda)) ?></span>
      <?php endif; ?>
    </div>

    <?php if (!$lokasi): ?>
      <p class="alert alert-info">Barang ini belum ditempatkan di rak mana pun.<?= $bolehTransaksi ? ' Catat lewat Barang Masuk atau Penempatan Barang.' : '' ?></p>
    <?php else: ?>
      <ul class="lokasi-ringkas">
        <?php foreach ($lokasi as $l): ?>
          <li>
            <span class="rak-kode"><?= e($l['kode_rak']) ?></span>
            <span><?= e(jelaskan_rak($l['zona'], $l['baris'], $l['level'])) ?></span>
            <strong><?= angka($l['jumlah']) ?> <?= e($barang['satuan']) ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($belumDitempatkan > 0): ?>
        <p class="alert alert-info small"><?= angka($belumDitempatkan) ?> <?= e($barang['satuan']) ?> belum dicatat di rak mana pun.</p>
      <?php endif; ?>
    <?php endif; ?>

    <?php if ($peta): ?>
      <h3 class="peta-judul">Peta rak</h3>
      <p class="small muted peta-legend">
        <span class="legend legend-ada"></span> ada barang ini
        <span class="legend legend-kosong"></span> rak lain
        · Tiap kotak zona: kolom = baris rak, atas = level paling tinggi
      </p>
      <div class="peta">
        <?php foreach ($peta as $zona => $barisList): ?>
          <?php $adaDiZona = in_array($zona, $zonaAda, true); ?>
          <div class="peta-zona<?= $adaDiZona ? ' is-ada' : '' ?>">
            <div class="peta-zona-head">
              <span class="peta-zona-nama">Zona <?= e($zona) ?></span>
              <?php if ($adaDiZona): ?><span class="badge badge-blue">Di sini</span><?php endif; ?>
            </div>
            <div class="peta-grid" style="--kolom: <?= count($barisList) ?>">
              <?php foreach ($barisList as $baris => $levels): ?>
                <div class="peta-kolom">
                  <?php for ($lv = $maxLevel[$zona]; $lv >= 1; $lv--): ?>
                    <?php $sel = $levels[(string)$lv] ?? null; ?>
                    <?php if ($sel === null): ?>
                      <div class="peta-sel is-none" aria-hidden="true"></div>
                    <?php elseif ((int)$sel['jumlah'] > 0): ?>
                      <div class="peta-sel is-ada" title="<?= e($sel['kode_rak']) ?>: <?= angka($sel['jumlah']) ?> <?= e($barang['satuan']) ?>">
                        <span class="peta-kode"><?= e($sel['kode_rak']) ?></span>
                        <span class="peta-isi"><?= angka($sel['jumlah']) ?></span>
                      </div>
                    <?php else: ?>
                      <div class="peta-sel" title="<?= e($sel['kode_rak']) ?>"><span class="peta-kode"><?= e($sel['kode_rak']) ?></span></div>
                    <?php endif; ?>
                  <?php endfor; ?>
                  <div class="peta-baris">Baris <?= e($baris) ?></div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <section class="card">
    <h2>Riwayat masuk &amp; keluar</h2>
    <?php if (!$riwayat): ?>
      <p class="muted">Belum ada transaksi untuk barang ini.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="table stack">
          <thead><tr><th>Waktu</th><th>Tipe</th><th class="num">Jumlah</th><th>Rak</th><th>Oleh</th><th>Keterangan</th></tr></thead>
          <tbody>
            <?php foreach ($riwayat as $t): ?>
              <tr>
                <td data-label="Waktu"><?= e(format_waktu($t['waktu'])) ?></td>
                <td data-label="Tipe"><span class="badge <?= $t['tipe'] === 'masuk' ? 'badge-green' : 'badge-amber' ?>"><?= $t['tipe'] === 'masuk' ? 'Masuk' : 'Keluar' ?></span></td>
                <td data-label="Jumlah" class="num"><?= angka($t['jumlah']) ?> <?= e($barang['satuan']) ?><?= $t['berat'] !== null ? '<br><span class="small muted">' . angka($t['berat'], 2) . ' kg</span>' : '' ?></td>
                <td data-label="Rak"><?= $t['kode_rak'] ? '<code>' . e($t['kode_rak']) . '</code>' : '-' ?></td>
                <td data-label="Oleh"><?= e($t['nama']) ?></td>
                <td data-label="Keterangan"><?= e($t['keterangan'] ?? '-') ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if (has_role('admin', 'atasan')): ?>
        <p class="small"><a href="laporan.php?jenis=transaksi&amp;barang=<?= (int)$barang['id'] ?>&amp;dari=2000-01-01">Lihat semua riwayat di Laporan</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
