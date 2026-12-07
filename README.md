# Pencarian Lokasi Barang di Rak Gudang

Aplikasi web (PHP native + MySQL) untuk mencari lokasi rak sebuah barang di gudang. Karyawan cukup mengetik nama barang atau scan barcode, lalu lokasi rak langsung muncul.

## Alasan Pembuatan

1. **Menghemat waktu kerja.** Karyawan tidak perlu keliling gudang. Ketik nama barang, lokasi rak langsung muncul.
2. **Mengurangi salah ambil barang.** Lokasi setiap barang tercatat jelas, sehingga barang yang mirip tidak tertukar.
3. **Membantu karyawan baru.** Karyawan baru yang belum hafal letak barang bisa langsung bekerja tanpa selalu bertanya.

## Tech Stack

- PHP native (tanpa framework), PHP 8.x
- MySQL / MariaDB (PDO)
- HTML, CSS, JavaScript biasa
- Git + GitHub (kolaborasi 11 developer)

## Struktur Folder

```
gudang-locator/
├── index.php                  # redirect ke login / dashboard
├── .gitignore
├── README.md
├── PAGES.md                   # fungsi tiap page + pembagian tugas
│
├── config/
│   ├── database.example.php   # template (di-commit)
│   └── database.php           # koneksi asli (DI-IGNORE)
│
├── includes/                  # file bersama (hanya diubah via PR + review lead)
│   ├── auth.php               # cek session & role
│   ├── functions.php          # helper umum (escape, flash message, dll)
│   ├── header.php
│   ├── sidebar.php
│   └── footer.php
│
├── pages/                     # 1 orang = 1 file page
│   ├── login.php
│   ├── dashboard.php
│   ├── cari_barang.php
│   ├── data_barang.php
│   ├── data_rak.php
│   ├── penempatan.php
│   ├── scan_barcode.php
│   ├── barang_masuk.php
│   ├── barang_keluar.php
│   ├── laporan.php
│   └── pengguna.php
│
├── assets/
│   ├── css/
│   │   ├── main.css           # style global (lead)
│   │   └── <nama_page>.css    # style khusus tiap page
│   ├── js/
│   │   └── <nama_page>.js     # script khusus tiap page
│   └── img/
│
├── database/
│   └── schema.sql             # struktur tabel (di-commit)
│
├── uploads/.gitkeep           # isi folder di-ignore
├── exports/.gitkeep
└── logs/.gitkeep
```

**Prinsip pembagian:** tiap developer hanya mengerjakan `pages/<page>.php`, `assets/css/<page>.css`, dan `assets/js/<page>.js` miliknya. Dengan begitu konflik merge hampir tidak terjadi. File di `includes/`, `config/`, dan `database/schema.sql` dipegang oleh Lead.

## Setup Lokal

```bash
git clone <url-repo>
cd gudang-locator
cp config/database.example.php config/database.php   # lalu isi kredensial DB lokal
# import database/schema.sql ke MySQL lokal
# jalankan lewat XAMPP/Laragon, atau:
php -S localhost:8000
```

## Alur Git (Git Collab)

**Branch**

- `main` : stabil, hanya menerima merge dari `develop` (oleh Lead)
- `develop` : hasil gabungan semua fitur
- `feature/<nama-page>` : branch tiap developer, contoh `feature/cari-barang`

**Langkah kerja**

```bash
git checkout develop
git pull origin develop
git checkout -b feature/cari-barang

# ... coding ...

git add pages/cari_barang.php assets/css/cari_barang.css assets/js/cari_barang.js
git commit -m "feat(cari-barang): tambah pencarian nama barang"
git push origin feature/cari-barang
# buka Pull Request ke develop, minta review 1 orang
```

**Aturan**

1. Dilarang push langsung ke `main` dan `develop`. Selalu lewat Pull Request.
2. Satu PR minimal di-review 1 orang sebelum merge.
3. Jangan edit file milik page orang lain. Jika perlu, minta lewat issue/chat.
4. Jangan commit `config/database.php` atau data sensitif lain.
5. Sebelum mulai kerja: `git pull origin develop`.

**Format commit**

```
feat(page): fitur baru
fix(page): perbaikan bug
style(page): perubahan tampilan
docs: perubahan dokumentasi
```

## Tabel Database (Ringkas)

| Tabel | Isi utama |
|---|---|
| `users` | id, nama, username, password_hash, role (admin/staf/atasan) |
| `barang` | id, kode_barcode, nama_barang, kategori, satuan, stok |
| `rak` | id, kode_rak, zona, baris, level, keterangan |
| `penempatan` | id, barang_id, rak_id, jumlah, updated_at |
| `transaksi` | id, barang_id, tipe (masuk/keluar), jumlah, berat, user_id, waktu |

Detail kolom ditentukan Lead di `database/schema.sql`.
