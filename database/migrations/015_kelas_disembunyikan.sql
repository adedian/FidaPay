-- ============================================================================
--  Migrasi 015 — Hapus kelas bentukan aturan jenjang (Master Data > Kelas)
--  Kelas yang dibentuk aturan jenjang (mis. TK A, 4A) tidak punya baris sendiri, jadi "dihapus" dengan menandainya
--  tersembunyi. Hanya MENAMBAH kolom; tidak ada data yang diubah atau dihapus. Aplikasi juga membuat kolom ini sendiri
--  saat pertama kali dibutuhkan, jadi berkas ini hanya untuk instalasi/pembaruan lewat tools/migrate.php.
-- ============================================================================
ALTER TABLE `classrooms` ADD COLUMN `is_hidden` TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = kelas dihapus dari daftar (aturan jenjang tidak diubah)' AFTER `is_active`;
