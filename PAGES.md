# Daftar Page & Fungsinya

Total: **11 page**, masing-masing dikerjakan **1 orang**.
Isi kolom "Penanggung Jawab" dengan nama anggota tim.

| No | Page | File | Penanggung Jawab | Role Akses |
|----|------|------|------------------|------------|
| 1 | Login | `pages/login.php` | _(isi nama)_ | Semua |
| 2 | Dashboard | `pages/dashboard.php` | _(isi nama)_ | Semua |
| 3 | Cari Barang | `pages/cari_barang.php` | _(isi nama)_ | Semua |
| 4 | Data Barang | `pages/data_barang.php` | _(isi nama)_ | Admin |
| 5 | Data Rak | `pages/data_rak.php` | _(isi nama)_ | Admin |
| 6 | Penempatan Barang | `pages/penempatan.php` | _(isi nama)_ | Admin, Staf |
| 7 | Scan Barcode | `pages/scan_barcode.php` | _(isi nama)_ | Semua |
| 8 | Barang Masuk | `pages/barang_masuk.php` | _(isi nama)_ | Admin, Staf |
| 9 | Barang Keluar | `pages/barang_keluar.php` | _(isi nama)_ | Admin, Staf |
| 10 | Laporan | `pages/laporan.php` | _(isi nama)_ | Admin, Atasan |
| 11 | Manajemen Pengguna | `pages/pengguna.php` | _(isi nama)_ | Admin |
| 12 | Panduan Pemakaian | `pages/panduan.php` | Lead | Semua |
| 13 | Detail Barang | `pages/barang_detail.php` | Lead | Semua |
| 14 | Cetak Label | `pages/cetak_label.php` | Lead | Admin, Staf |

**Peran pengguna** (sesuai Design Thinking Canvas) dan role di kode:

| Peran di canvas | Role di kode |
|---|---|
| Karyawan gudang | `staf` |
| Karyawan baru | `staf` (aksesnya sama dengan karyawan gudang) |
| Admin gudang | `admin` |
| Atasan / manajer | `atasan` |

Akun contoh dari `database/schema.sql`: `admin`/`admin123`, `staf`/`staf123`, `atasan`/`atasan123`.

---

## 1. Login: `pages/login.php`

**Tujuan:** Pintu masuk aplikasi, memastikan hanya pengguna terdaftar yang bisa mengakses.

**Fungsi:**
- Form username dan password
- Verifikasi dengan `password_verify()` terhadap tabel `users`
- Simpan session (`user_id`, `nama`, `role`)
- Redirect ke `dashboard.php` jika berhasil, tampilkan pesan error jika gagal
- Logout (hapus session)

**Tabel:** `users`

---

## 2. Dashboard: `pages/dashboard.php`

**Tujuan:** Ringkasan kondisi gudang begitu pengguna masuk.

**Fungsi:**
- Kartu statistik: total jenis barang, total rak, barang masuk hari ini, barang keluar hari ini
- Daftar 5 aktivitas terakhir (siapa mengambil apa, kapan)
- Peringatan stok menipis
- Kotak pencarian cepat yang mengarah ke `cari_barang.php`
- Menu navigasi sesuai role

**Tabel:** `barang`, `rak`, `transaksi`

---

## 3. Cari Barang: `pages/cari_barang.php` (FITUR UTAMA)

**Tujuan:** Karyawan mengetik nama barang dan langsung melihat lokasi rak-nya.

**Fungsi:**
- Input pencarian dengan live search (AJAX): nama barang, kode barcode, atau kategori
- Hasil menampilkan: nama barang, kode rak, zona, baris/level, jumlah di rak tersebut
- Jika satu barang ada di beberapa rak, semua lokasi ditampilkan
- Detail barang (modal/panel): foto, satuan, stok total, riwayat singkat
- Tampilan mobile-friendly (dipakai sambil berjalan di gudang)
- Pesan jelas jika barang tidak ditemukan

**Tabel:** `barang`, `rak`, `penempatan`

---

## 4. Data Barang: `pages/data_barang.php`

**Tujuan:** Mengelola master data barang.

**Fungsi:**
- Tabel daftar barang dengan search dan pagination
- Tambah, edit, hapus barang (CRUD)
- Field: kode barcode, nama, kategori, satuan, berat standar, foto, stok minimum
- Validasi kode barcode unik
- Hapus ditolak jika barang masih punya stok atau riwayat transaksi

**Tabel:** `barang`

---

## 5. Data Rak: `pages/data_rak.php`

**Tujuan:** Mengelola master data rak dan lokasinya di gudang.

**Fungsi:**
- CRUD rak: kode rak, zona, baris, level, keterangan
- Format kode rak yang konsisten (contoh: `A-02-3` = zona A, baris 2, level 3)
- Lihat isi rak: barang apa saja yang ada di rak tersebut
- Hapus ditolak jika rak masih berisi barang

**Tabel:** `rak`, `penempatan`

---

## 6. Penempatan Barang: `pages/penempatan.php`

**Tujuan:** Mencatat dan memperbarui letak barang di rak (agar hasil pencarian selalu akurat).

**Fungsi:**
- Pilih barang, lalu pilih rak, lalu isi jumlah
- Pindahkan barang dari rak A ke rak B
- Satu barang boleh di banyak rak
- Tampilan daftar penempatan saat ini dengan filter per rak/zona
- Mencatat siapa dan kapan melakukan perubahan

**Tabel:** `penempatan`, `barang`, `rak`

---

## 7. Scan Barcode: `pages/scan_barcode.php`

**Tujuan:** Mencari barang lewat scan barcode (scanner USB atau kamera HP).

**Fungsi:**
- Mendukung scanner USB (input otomatis berakhir Enter) dan kamera lewat library JS (contoh: html5-qrcode)
- Hasil scan langsung menampilkan nama barang dan lokasi rak
- Tombol lanjut ke Barang Keluar atau lihat detail
- Notifikasi jika barcode tidak terdaftar

**Tabel:** `barang`, `penempatan`, `rak`

---

## 8. Barang Masuk: `pages/barang_masuk.php`

**Tujuan:** Mencatat barang yang datang ke gudang.

**Fungsi:**
- Form: pilih/scan barang, jumlah, berat, tanggal, keterangan/supplier
- Setelah disimpan, stok bertambah dan pengguna diarahkan memilih rak penempatan
- Riwayat barang masuk dengan filter tanggal
- Dicatat otomatis: siapa penerima dan waktunya

**Tabel:** `transaksi` (tipe = masuk), `barang`, `penempatan`

---

## 9. Barang Keluar: `pages/barang_keluar.php`

**Tujuan:** Mencatat pengambilan barang dari rak (mengatasi masalah "tidak ada catatan siapa mengambil").

**Fungsi:**
- Form: pilih/scan barang, jumlah, berat, rak asal
- Pengambil otomatis terisi dari session login, waktu otomatis
- Validasi: jumlah tidak boleh melebihi stok di rak
- Stok dan penempatan otomatis berkurang
- Riwayat barang keluar dengan filter tanggal dan pengambil

**Tabel:** `transaksi` (tipe = keluar), `barang`, `penempatan`

---

## 10. Laporan: `pages/laporan.php`

**Tujuan:** Atasan memantau stok dan aktivitas gudang.

**Fungsi:**
- Laporan stok per barang dan per rak
- Laporan transaksi masuk/keluar per periode (filter tanggal, barang, pengambil)
- Deteksi selisih stok
- Export ke CSV/Excel dan cetak (print-friendly)
- Ringkasan bulanan untuk evaluasi

**Tabel:** `transaksi`, `barang`, `penempatan`, `users`

---

## 11. Manajemen Pengguna: `pages/pengguna.php`

**Tujuan:** Admin mengatur siapa saja yang boleh memakai aplikasi.

**Fungsi:**
- CRUD pengguna: nama, username, password (di-hash), role
- Role: `admin`, `staf`, `atasan`
- Reset password
- Aktifkan/nonaktifkan akun (tanpa hapus, agar riwayat transaksi tetap utuh)

**Tabel:** `users`

---

## 12. Panduan Pemakaian: `pages/panduan.php`

**Tujuan:** Membantu karyawan baru memakai aplikasi tanpa harus banyak bertanya.

**Fungsi:**
- Cara membaca kode rak (zona, baris, level) dengan gambar rak
- Langkah setiap pekerjaan, hanya yang sesuai role pengguna
- Aturan penting dan arti istilah (stok, penempatan, selisih)
- Kotak "Cara pakai halaman ini" di Cari Barang, Scan, Barang Masuk, Barang Keluar, dan Penempatan (fungsi `render_cara_pakai()` di `includes/functions.php`)
- Pengingat "Karyawan baru?" dan tombol pintas "Mau melakukan apa?" di Dashboard

---

## 13. Detail Barang: `pages/barang_detail.php`

**Tujuan:** Satu halaman berisi semua info satu barang.

**Fungsi:**
- Foto, kode, kategori, stok, stok minimum, berat per satuan, gambar barcode
- Daftar rak tempat barang disimpan + **peta rak per zona** (A, B, C, ...) dengan rak yang berisi barang diberi warna
- 20 riwayat masuk/keluar terakhir
- Dibuka dari Data Barang, Cari Barang, Scan Barcode, dan Dashboard

---

## 14. Cetak Label: `pages/cetak_label.php`

**Tujuan:** Barang/rak yang belum punya barcode bisa ditempeli label yang bisa di-scan.

**Fungsi:**
- Label barang (pilih di Data Barang) atau label rak (tombol di Data Rak)
- Ukuran kecil/sedang/besar dan jumlah salinan, siap cetak A4
- Barcode Code 128 / EAN-13 dibuat di `includes/barcode.php` tanpa library tambahan

**Data Barang juga ditambah:** foto barang (`assets/uploads/barang/`, kolom `barang.foto`), tombol kode barcode otomatis, filter kategori & urutan, serta import dari Excel/CSV (template di `assets/template_import_barang.csv`).

---

## Aturan Bersama

- Setiap page diawali: `require '../includes/auth.php';` lalu cek role yang diizinkan
- Semua query memakai **PDO prepared statement** (cegah SQL injection)
- Semua output dibungkus `htmlspecialchars()` (cegah XSS)
- Password memakai `password_hash()` dan `password_verify()`
- Pakai `header.php`, `sidebar.php`, `footer.php` dari `includes/`, jangan menyalin layout sendiri
- CSS dan JS khusus page ditaruh di `assets/css/<page>.css` dan `assets/js/<page>.js`
- Jika butuh perubahan di `includes/`, `config/`, atau `database/schema.sql`, buat issue dan minta Lead
