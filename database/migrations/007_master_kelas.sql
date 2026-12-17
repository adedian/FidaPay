-- ============================================================================
--  Migrasi 007 — Master Kelas
--  classrooms: data tiap kelas (wali kelas, kapasitas, catatan, aktif/nonaktif) di atas aturan kelas dari Master Jenjang.
--  Kelas yang dibentuk aturan jenjang (mis. 1A..6C, TK A) tetap tampil walau belum punya baris di sini;
--  baris dibuat saat kelas diatur atau didaftarkan. Data santri tidak diubah. Aman dijalankan ulang.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `classrooms` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jenjang`    VARCHAR(10)  NOT NULL COMMENT 'kode jenjang (levels.code)',
  `kelas`      VARCHAR(20)  NOT NULL COMMENT 'nama kelas, huruf besar (mis. 4A, TK A)',
  `homeroom`   VARCHAR(100) NULL COMMENT 'wali kelas',
  `capacity`   SMALLINT UNSIGNED NULL COMMENT 'kapasitas santri; NULL = tanpa batas',
  `note`       VARCHAR(150) NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0 = tidak dapat dipilih untuk santri baru/pindah kelas',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classrooms_class` (`jenjang`,`kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
