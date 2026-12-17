-- ============================================================================
--  Migrasi 005 — Master Jenjang & Tahun Ajaran
--  - levels          jenjang pendidikan (TK, SD, ... bisa ditambah Super Admin) beserta aturan kelas & kenaikannya
--  - academic_years  daftar tahun ajaran; satu di antaranya "aktif"
--  Kolom jenjang di tabel lama diubah dari ENUM('TK','SD') menjadi VARCHAR(10) agar jenjang baru dapat dipakai.
--  Data lama (santri, tabungan, pembayaran, kenaikan kelas) tidak diubah. Aman dijalankan ulang.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `levels` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(10)  NOT NULL COMMENT 'kode jenjang, dirujuk santri & transaksi (tidak berubah)',
  `name`       VARCHAR(60)  NOT NULL,
  `kind`       VARCHAR(8)   NOT NULL DEFAULT 'angka' COMMENT 'angka = kelas 1..N + rombel (1A); label = daftar nama kelas (TK A, TK B)',
  `grades`     VARCHAR(255) NOT NULL COMMENT 'angka: jumlah tingkat; label: daftar dipisah koma',
  `next_code`  VARCHAR(10)  NULL COMMENT 'jenjang tujuan setelah kelas terakhir; NULL = lulus (alumni)',
  `print_name` VARCHAR(60)  NULL COMMENT 'nama pada judul cetak rekap, mis. TK / KB',
  `sort_order` SMALLINT UNSIGNED NOT NULL DEFAULT 10,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_levels_code` (`code`),
  UNIQUE KEY `uq_levels_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `levels` (`code`, `name`, `kind`, `grades`, `next_code`, `print_name`, `sort_order`) VALUES
  ('TK', 'Taman Kanak-kanak', 'label', 'TK A,TK B', 'SD', 'TK / KB', 10),
  ('SD', 'Sekolah Dasar',     'angka', '6',         NULL, NULL,      20);

CREATE TABLE IF NOT EXISTS `academic_years` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `label`      VARCHAR(9)   NOT NULL COMMENT 'mis. 2025/2026',
  `start_year` SMALLINT UNSIGNED NOT NULL,
  `start_date` DATE NULL,
  `end_date`   DATE NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT 'tahun ajaran berjalan (hanya satu)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_label` (`label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `academic_years` (`label`, `start_year`, `start_date`, `end_date`, `is_active`)
SELECT CONCAT(t.y, '/', t.y + 1), t.y, CONCAT(t.y, '-07-01'), CONCAT(t.y + 1, '-06-30'),
       (t.y = IF(MONTH(CURDATE()) >= 7, YEAR(CURDATE()), YEAR(CURDATE()) - 1))
  FROM (SELECT 2024 AS y UNION ALL SELECT 2025 UNION ALL SELECT 2026 UNION ALL SELECT 2027) t;

ALTER TABLE `students`              MODIFY `jenjang` VARCHAR(10) NOT NULL;
ALTER TABLE `savings_transactions`  MODIFY `jenjang` VARCHAR(10) NOT NULL;
ALTER TABLE `payments`              MODIFY `jenjang` VARCHAR(10) NOT NULL COMMENT 'snapshot saat transaksi dibuat';
ALTER TABLE `class_promotions`      MODIFY `jenjang_asal` VARCHAR(10) NOT NULL, MODIFY `jenjang_tujuan` VARCHAR(10) NULL COMMENT 'NULL = lulus';
ALTER TABLE `student_class_history` MODIFY `previous_jenjang` VARCHAR(10) NOT NULL, MODIFY `new_jenjang` VARCHAR(10) NULL COMMENT 'NULL = lulus';
