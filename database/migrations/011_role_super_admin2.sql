-- ============================================================================
--  Migrasi 011 — Peran baru "Super Admin 2"
--  Hak aksesnya sama dengan Super Admin, kecuali tombol ON/OFF Menu Tabungan di Pengaturan.
--  Hanya MELEBARKAN ENUM users.role (nilai lama tidak berubah, tidak ada data yang dihapus). Aman dijalankan ulang.
-- ============================================================================
ALTER TABLE `users` MODIFY COLUMN `role` ENUM('super_admin','super_admin2','admin','operator') NOT NULL DEFAULT 'operator';
INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('011_role_super_admin2');
