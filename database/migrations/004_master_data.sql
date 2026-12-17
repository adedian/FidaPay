-- ============================================================================
--  Migrasi 004 — Master Data & tarif tagihan per santri
--  Menambah tabel baru dan melonggarkan kolom kategori; data lama (santri, tabungan, pembayaran) tidak diubah.
--  Aman dijalankan ulang (CREATE TABLE IF NOT EXISTS, INSERT IGNORE).
--
--  payment_categories  kategori pembayaran (SPP, Antar Jemput, Lain-lain + kategori buatan Super Admin)
--  payment_presets     daftar jenis/nama item beserta nominal bakunya (mis. "Antar saja", "Biaya kegiatan")
--  student_fees        tarif tagihan tiap santri per kategori (nominal yang terisi otomatis di form Pembayaran)
-- ============================================================================

CREATE TABLE IF NOT EXISTS `payment_categories` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`           VARCHAR(24)  NOT NULL COMMENT 'kunci tetap; dipakai payment_items.category',
  `name`           VARCHAR(60)  NOT NULL,
  `form_type`      ENUM('spp','antar_jemput','lainnya') NOT NULL COMMENT 'bentuk isian di form: spp = periode saja; antar_jemput = periode + jenis; lainnya = nama saja',
  `default_amount` BIGINT UNSIGNED NULL COMMENT 'nominal baku bila santri belum punya tarif',
  `hint`           VARCHAR(80)  NULL,
  `sort_order`     SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `is_system`      TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = bawaan sistem, tidak dapat dihapus/dinonaktifkan',
  `is_active`      TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pcat_code` (`code`),
  UNIQUE KEY `uq_pcat_name` (`name`),
  KEY `idx_pcat_order` (`sort_order`,`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `payment_categories` (`code`,`name`,`form_type`,`hint`,`sort_order`,`is_system`) VALUES
  ('spp','SPP','spp','Tagihan bulanan',10,1),
  ('antar_jemput','Antar Jemput','antar_jemput','Layanan transport',20,1),
  ('lainnya','Lain-lain','lainnya','Seragam, buku, dll.',30,1);

CREATE TABLE IF NOT EXISTS `payment_presets` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_code` VARCHAR(24)  NOT NULL,
  `name`          VARCHAR(150) NOT NULL,
  `amount`        BIGINT UNSIGNED NULL COMMENT 'nominal baku (opsional)',
  `sort_order`    SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  `is_active`     TINYINT(1) NOT NULL DEFAULT 1,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_preset` (`category_code`,`name`),
  CONSTRAINT `fk_preset_category` FOREIGN KEY (`category_code`) REFERENCES `payment_categories` (`code`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `payment_presets` (`category_code`,`name`,`sort_order`) VALUES
  ('antar_jemput','Antar-Jemput',10),
  ('antar_jemput','Antar saja',20),
  ('antar_jemput','Jemput saja',30),
  ('lainnya','Biaya kegiatan',10),
  ('lainnya','Biaya perlengkapan',20),
  ('lainnya','Biaya pendaftaran',30),
  ('lainnya','Biaya administrasi',40),
  ('lainnya','Biaya lainnya',50);

CREATE TABLE IF NOT EXISTS `student_fees` (
  `student_id`    INT UNSIGNED NOT NULL,
  `category_code` VARCHAR(24)  NOT NULL,
  `amount`        BIGINT UNSIGNED NOT NULL COMMENT 'tarif tagihan (rupiah)',
  `description`   VARCHAR(150) NULL COMMENT 'jenis antar jemput / nama pembayaran bawaan santri ini',
  `updated_by`    INT UNSIGNED NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`student_id`,`category_code`),
  KEY `idx_sfee_category` (`category_code`),
  CONSTRAINT `chk_sfee_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_sfee_student`  FOREIGN KEY (`student_id`)    REFERENCES `students` (`id`)            ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_sfee_category` FOREIGN KEY (`category_code`) REFERENCES `payment_categories` (`code`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Kategori kini bisa dibuat Super Admin, jadi tidak lagi dibatasi tiga nilai ENUM (nilai lama tetap utuh)
ALTER TABLE `payment_items` MODIFY `category` VARCHAR(24) NOT NULL;

INSERT IGNORE INTO `sync_state` (`scope`,`revision`) VALUES ('master',1);
