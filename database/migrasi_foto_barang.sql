-- Migrasi: tambah kolom foto barang.
-- Jalankan SEKALI kalau database kamu dibuat sebelum fitur foto ada
-- (data lama tetap aman, tidak perlu import ulang schema.sql):
--   mysql -u root gudang_locator < database/migrasi_foto_barang.sql
ALTER TABLE barang ADD COLUMN foto VARCHAR(255) NULL AFTER berat_standar;
