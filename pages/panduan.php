<?php
// Page: Panduan Pemakaian
// Fungsi: panduan untuk karyawan baru: cara membaca kode rak dan langkah tiap pekerjaan.
require_once __DIR__ . '/../includes/auth.php';

// Setiap tugas: [judul, kapan dipakai, langkah-langkah, halaman, role yang boleh]
$tugas = [
    [
        'Mencari letak barang',
        'Saat kamu perlu tahu barang ada di rak mana.',
        [
            'Buka menu Cari Barang.',
            'Ketik nama barang, misalnya "gula". Hasil langsung muncul tanpa menekan tombol.',
            'Lihat kolom Lokasi Rak, misalnya A-01-2. Cara membacanya ada di bagian atas halaman ini.',
            'Kalau barang ada di beberapa rak, semua rak ditampilkan beserta isinya.',
        ],
        'cari_barang.php', ['admin', 'staf', 'atasan'],
    ],
    [
        'Scan barcode barang',
        'Saat barang ada di tanganmu dan kamu ingin tahu datanya atau letaknya.',
        [
            'Buka menu Scan Barcode.',
            'Arahkan scanner ke barcode, atau tekan "Pakai kamera" di HP.',
            'Nama barang, stok, dan semua rak tempat barang itu disimpan langsung tampil.',
            'Tekan tombol Ambil di rak yang kamu tuju untuk langsung mencatat barang keluar.',
        ],
        'scan_barcode.php', ['admin', 'staf', 'atasan'],
    ],
    [
        'Mengambil barang dari rak',
        'Setiap kali kamu mengambil barang. Wajib dicatat supaya stok tidak selisih.',
        [
            'Buka menu Barang Keluar.',
            'Scan barcode atau pilih barangnya.',
            'Pilih rak tempat kamu mengambil. Hanya rak yang berisi barang itu yang muncul.',
            'Isi jumlah dan keperluan, misalnya "kirim ke toko". Berat terisi otomatis, ubah kalau ditimbang.',
            'Tekan Simpan. Namamu dan jamnya tercatat otomatis.',
        ],
        'barang_keluar.php', ['admin', 'staf'],
    ],
    [
        'Menerima barang yang datang',
        'Saat ada kiriman barang masuk ke gudang.',
        [
            'Buka menu Barang Masuk.',
            'Scan barcode atau pilih barangnya. Kalau barang belum terdaftar, minta admin menambahkannya.',
            'Isi jumlah, lalu pilih rak tempat barang akan disimpan.',
            'Tulis nomor surat jalan atau nama supplier di keterangan.',
            'Tekan Simpan, lalu letakkan barang di rak yang kamu pilih.',
        ],
        'barang_masuk.php', ['admin', 'staf'],
    ],
    [
        'Memindahkan barang ke rak lain',
        'Saat barang dipindah letaknya, supaya hasil pencarian tetap benar.',
        [
            'Buka menu Penempatan Barang.',
            'Pilih barang, lalu pilih rak asal dan rak tujuan.',
            'Isi jumlah yang dipindah, lalu tekan Pindahkan.',
            'Pindahkan barangnya secara fisik ke rak tujuan.',
        ],
        'penempatan.php', ['admin', 'staf'],
    ],
    [
        'Menambah barang atau rak baru',
        'Saat ada jenis barang baru atau rak baru di gudang.',
        [
            'Barang baru: buka Data Barang, isi kode barcode (atau tekan Buat otomatis), nama, satuan, dan foto, lalu Tambah barang. Stok diisi lewat Barang Masuk.',
            'Banyak barang sekaligus: pakai Import Excel/CSV di bagian bawah Data Barang.',
            'Barang tanpa barcode: centang barangnya lalu Cetak label terpilih, tempel labelnya di barang.',
            'Rak baru: buka Data Rak, isi zona, baris, dan level. Kode rak dibuat otomatis.',
        ],
        'data_barang.php', ['admin'],
    ],
    [
        'Membuat akun karyawan baru',
        'Saat ada karyawan baru yang perlu memakai aplikasi.',
        [
            'Buka Manajemen Pengguna.',
            'Isi nama, username, password awal, dan pilih role Staf Gudang.',
            'Berikan username dan password itu kepada karyawan baru.',
            'Kalau karyawan berhenti, tekan Nonaktifkan. Riwayatnya tetap tersimpan.',
        ],
        'pengguna.php', ['admin'],
    ],
    [
        'Melihat laporan',
        'Untuk memantau stok dan siapa mengambil apa.',
        [
            'Buka menu Laporan.',
            'Pilih jenis laporan: stok per barang, stok per rak, transaksi, atau ringkasan bulanan.',
            'Status "Selisih" berarti catatan stok berbeda dengan isi rak. Periksa langsung ke gudang.',
            'Tekan Export CSV untuk dibuka di Excel, atau Cetak untuk dicetak.',
        ],
        'laporan.php', ['admin', 'atasan'],
    ],
];
$tugasSaya = array_values(array_filter($tugas, fn($t) => in_array(current_role(), $t[4], true)));

$page_title = 'Panduan Pemakaian';
$page_css   = 'panduan';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../includes/sidebar.php';
?>

<main class="page panduan">
  <header class="page-header">
    <div>
      <h1>Panduan Pemakaian</h1>
      <p>Baru pertama kali memakai Gudang Locator? Baca halaman ini dulu, kurang dari 5 menit.</p>
    </div>
  </header>

  <section class="card">
    <h2>1. Cara membaca kode rak</h2>
    <p>Setiap rak punya kode seperti <code class="kode-besar">A-02-3</code>. Kode ini dibaca dari kiri ke kanan:</p>
    <div class="kode-rak">
      <div class="kode-part"><span class="kode-huruf">A</span><span class="kode-arti"><strong>Zona</strong>Area besar di gudang. Lihat papan huruf di ujung lorong.</span></div>
      <div class="kode-part"><span class="kode-huruf">02</span><span class="kode-arti"><strong>Baris</strong>Rak ke-2 di zona itu, dihitung dari depan.</span></div>
      <div class="kode-part"><span class="kode-huruf">3</span><span class="kode-arti"><strong>Level</strong>Susun ke-3 dari bawah. Level 1 = paling bawah.</span></div>
    </div>
    <div class="rak-gambar" aria-hidden="true">
      <svg viewBox="0 0 320 200" role="img">
        <rect x="70" y="20" width="180" height="170" rx="6" fill="none" stroke="currentColor" stroke-width="3"/>
        <line x1="70" y1="76" x2="250" y2="76" stroke="currentColor" stroke-width="3"/>
        <line x1="70" y1="133" x2="250" y2="133" stroke="currentColor" stroke-width="3"/>
        <rect x="76" y="26" width="168" height="44" rx="4" class="rak-target"/>
        <rect x="90" y="40" width="40" height="30" rx="3" class="rak-box"/>
        <rect x="140" y="88" width="50" height="45" rx="3" class="rak-box"/>
        <rect x="95" y="150" width="60" height="40" rx="3" class="rak-box"/>
        <text x="30" y="54" class="rak-lbl">Level 3</text>
        <text x="30" y="110" class="rak-lbl">Level 2</text>
        <text x="30" y="166" class="rak-lbl">Level 1</text>
        <text x="262" y="54" class="rak-lbl rak-lbl-strong">A-02-3</text>
      </svg>
      <p class="small muted">Contoh: barang di <code>A-02-3</code> ada di zona A, rak baris ke-2, susun paling atas (level 3).</p>
    </div>
  </section>

  <section class="card">
    <h2>2. Pekerjaan sehari-hari</h2>
    <p class="muted">Yang ditampilkan hanya pekerjaan untuk akunmu (<?= e(role_label(current_role())) ?>).</p>
    <div class="tugas-list">
      <?php foreach ($tugasSaya as [$judul, $kapan, $langkah, $halaman]): ?>
        <article class="tugas">
          <h3><?= e($judul) ?></h3>
          <p class="tugas-kapan"><?= e($kapan) ?></p>
          <ol>
            <?php foreach ($langkah as $l): ?><li><?= e($l) ?></li><?php endforeach; ?>
          </ol>
          <a class="btn btn-light btn-sm" href="<?= e($halaman) ?>">Buka halaman</a>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="grid-2">
    <section class="card">
      <h2>3. Aturan penting</h2>
      <ul class="aturan">
        <li><strong>Setiap ambil barang, catat di Barang Keluar.</strong> Tanpa dicatat, stok di aplikasi jadi tidak sesuai.</li>
        <li><strong>Kembalikan barang ke rak yang sama</strong>, atau catat di Penempatan Barang kalau dipindah.</li>
        <li><strong>Barang tidak ada di rak yang tertulis?</strong> Lapor ke admin supaya datanya dibetulkan.</li>
        <li>Jangan pinjamkan akunmu. Semua catatan memakai namamu.</li>
      </ul>
    </section>
    <section class="card">
      <h2>4. Istilah</h2>
      <dl class="istilah">
        <dt>Stok</dt><dd>Jumlah total barang di seluruh gudang.</dd>
        <dt>Penempatan</dt><dd>Barang mana disimpan di rak mana, dan berapa isinya.</dd>
        <dt>Stok menipis</dt><dd>Stok sudah sama atau di bawah batas minimum. Perlu dipesan lagi.</dd>
        <dt>Selisih</dt><dd>Catatan stok berbeda dengan total isi rak. Perlu dicek ke gudang.</dd>
        <dt>Belum ditempatkan</dt><dd>Barang tercatat ada, tapi belum dicatat di rak mana.</dd>
      </dl>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
