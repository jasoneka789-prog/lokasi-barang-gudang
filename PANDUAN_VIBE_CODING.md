# Panduan Vibe Coding untuk Pemula

Proyek: **Pencarian Lokasi Barang di Rak Gudang** (PHP native, kerja tim 11 orang lewat Git)

---

## 1. Apa itu Vibe Coding?

Vibe coding adalah cara membuat aplikasi dengan **menjelaskan apa yang Anda mau dalam bahasa sehari-hari**, lalu AI (seperti Claude) yang menulis kodenya.

Tugas Anda berubah:

| Cara lama | Vibe coding |
|---|---|
| Menghafal sintaks PHP | Menjelaskan fitur yang diinginkan |
| Mengetik kode baris demi baris | Memberi arahan ke AI |
| Mencari error sendiri | Menyalin pesan error ke AI |

**Analogi:** Anda pemilik rumah, AI adalah tukangnya. Anda tidak perlu tahu cara memasang bata, tapi Anda harus bisa bilang "dapurnya di sini, ukurannya segini", lalu memeriksa hasilnya.

> Vibe coding **bukan berarti tidak perlu berpikir**. Anda tetap harus tahu apa yang mau dibuat, mengujinya, dan bertanggung jawab atas hasilnya.

---

## 2. Persiapan Alat (Sekali Saja)

| Alat | Fungsi |
|---|---|
| **XAMPP** atau **Laragon** | Membuat komputer bisa menjalankan PHP dan MySQL |
| **VS Code** | Tempat membuka dan melihat file proyek |
| **Git** | Menyimpan riwayat perubahan dan kerja tim |
| **Akun GitHub** | Tempat repo bersama |
| **Browser** (Chrome/Edge) | Melihat hasil aplikasi |

**Langkah awal:**
1. Pasang semua alat di atas.
2. Ekstrak `gudang-locator.zip` ke folder `htdocs` (XAMPP) atau `www` (Laragon).
3. Salin `config/database.example.php` menjadi `config/database.php`, lalu isi data database lokal Anda.
4. Nyalakan **Apache** dan **MySQL** di XAMPP/Laragon.
5. Buka `http://localhost/gudang-locator/` di browser.

---

## 3. Alur Kerja Vibe Coding (6 Langkah)

```
Tulis prompt -> AI membuat kode -> Jalankan di browser -> Cek hasil
      ^                                                      |
      |______ Perbaiki lewat percakapan <____________________|
                                  |
                          Kalau sudah benar: commit ke Git
```

### Langkah 1: Tulis prompt yang jelas

Prompt adalah perintah yang Anda ketik ke AI. Ini bagian paling menentukan.

**Prompt buruk:**
> Buatkan halaman cari barang

**Prompt baik:**
> Saya mengerjakan `pages/cari_barang.php`. Buat kotak pencarian. Saat saya mengetik nama barang, tampilkan daftar barang beserta kode rak dan jumlahnya, tanpa reload halaman. Datanya dari tabel `barang`, `rak`, dan `penempatan`. Tampilan harus enak dibuka di HP. Pakai PHP native dan PDO.

**Rumus prompt yang baik, isi 5 hal ini:**

1. **File mana** yang dikerjakan
2. **Apa yang harus terjadi** (dari sisi pengguna)
3. **Data dari mana** (tabel apa)
4. **Aturan teknis** (PHP native, PDO, mobile-friendly)
5. **Batasan** (contoh: "jangan ubah file lain")

Tips: tempel isi bagian page Anda dari `PAGES.md` ke prompt. Penjelasan fungsinya sudah tersedia di sana.

### Langkah 2: Taruh kode di file yang benar

Salin hasil dari AI ke file milik Anda saja:
- `pages/<nama_page>.php`
- `assets/css/<nama_page>.css`
- `assets/js/<nama_page>.js`

### Langkah 3: Jalankan di browser

Buka `http://localhost/gudang-locator/pages/<nama_page>.php`.

### Langkah 4: Uji seperti pengguna sungguhan

Jangan hanya mencoba yang normal. Coba juga:
- Form dikosongkan lalu disubmit
- Mengetik tanda petik `'` atau simbol aneh
- Angka negatif atau huruf di kolom jumlah
- Dibuka lewat HP

### Langkah 5: Perbaiki lewat percakapan

Jangan ubah kodenya sendiri. Sampaikan apa yang salah, contoh:

- "Tombol cari tidak melakukan apa-apa."
- "Muncul tulisan *Fatal error: Call to undefined function ...*" (salin pesan error **persis seperti tampil**)
- "Hasilnya ganda kalau barang ada di dua rak."
- "Ubah warna tombol jadi hijau."

### Langkah 6: Simpan ke Git

Setelah satu bagian berhasil, simpan:

```bash
git add pages/cari_barang.php assets/css/cari_barang.css assets/js/cari_barang.js
git commit -m "feat(cari-barang): pencarian nama barang berfungsi"
git push origin feature/cari-barang
```

Lalu buka **Pull Request** ke branch `develop` di GitHub. Kalau nanti AI merusak sesuatu, Anda bisa kembali ke versi yang masih jalan.

---

## 4. Kerjakan Sedikit-Sedikit

Jangan minta "buatkan semuanya sekaligus". Pecah jadi tahap kecil.

**Contoh urutan prompt untuk page Cari Barang:**

1. "Ini struktur proyek saya [tempel README]. Saya mengerjakan page Cari Barang. Jelaskan dulu rencana langkahnya, jangan tulis kode."
2. "Oke, buat form pencariannya saja dulu."
3. "Sekarang sambungkan ke database dan tampilkan hasilnya."
4. "Tambahkan live search tanpa reload halaman."
5. "Tambahkan pesan kalau barang tidak ditemukan."
6. "Percantik tampilannya untuk layar HP."
7. "Periksa kodenya: adakah bug atau celah keamanan?"

Kalau satu tahap error, Anda tahu persis di tahap mana masalahnya.

---

## 5. Hal yang Wajib Diperhatikan

### Jangan percaya buta
Kode yang tampil jalan belum tentu benar. Selalu uji dengan data aneh (lihat Langkah 4).

### Keamanan dasar
Minta AI memastikan:
- Query database memakai **PDO prepared statement** (mencegah SQL injection)
- Semua tulisan yang ditampilkan memakai `e()` atau `htmlspecialchars()` (mencegah XSS)
- Password disimpan dengan `password_hash()`, dicek dengan `password_verify()`

### Jangan tempel data rahasia ke AI
- Password database asli
- Data pribadi karyawan sungguhan
- Isi file `config/database.php`

### Aturan kerja tim
- Hanya edit **3 file milik page Anda**.
- Perlu perubahan di `includes/`, `config/`, atau `database/schema.sql`? Minta ke **Lead**.
- Jangan push langsung ke `main` atau `develop`. Selalu lewat Pull Request.
- Sebelum mulai kerja: `git pull origin develop`.

### Kalau AI mulai muter-muter
- Mulai percakapan baru.
- Tempel isi file yang bermasalah.
- Jelaskan masalahnya dari awal dengan singkat.

### Tetap pahami kodenya
Minta AI menjelaskan: *"Jelaskan kode ini baris per baris seperti ke pemula."* Anda yang akan ditanya saat presentasi atau evaluasi, bukan AI.

---

## 6. Kamus Istilah Singkat

| Istilah | Artinya |
|---|---|
| **Prompt** | Perintah yang Anda ketik ke AI |
| **Repo** | Folder proyek yang disimpan di Git/GitHub |
| **Branch** | Cabang kerja pribadi supaya tidak mengganggu kode orang lain |
| **Commit** | "Simpan" perubahan beserta catatannya |
| **Push** | Mengirim hasil commit ke GitHub |
| **Pull Request (PR)** | Permintaan agar kode Anda digabung ke kode utama |
| **Merge** | Menggabungkan kode dari satu branch ke branch lain |
| **PDO** | Cara aman PHP berbicara dengan database |
| **Query** | Perintah ke database (cari, tambah, ubah, hapus data) |
| **Localhost** | Alamat untuk membuka aplikasi di komputer sendiri |
| **Bug** | Kesalahan pada program |

---

## 7. Daftar Periksa Sebelum Membuat Pull Request

- [ ] Page berjalan di browser tanpa pesan error
- [ ] Sudah diuji dengan data kosong dan data aneh
- [ ] Tampilan sudah dicoba di layar HP
- [ ] Query memakai PDO prepared statement
- [ ] Output memakai `e()` / `htmlspecialchars()`
- [ ] Hanya file milik page saya yang berubah
- [ ] Tidak ada password atau data rahasia di kode
- [ ] Pesan commit jelas, contoh: `feat(cari-barang): ...`
- [ ] Sudah `git pull origin develop` sebelum push
