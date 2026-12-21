-- ============================================================================
--  FIDAPAY — Database schema
--  Engine   : InnoDB, utf8mb4
--  Target   : MariaDB 10.4+ / MySQL 8+ (membutuhkan window function & CHECK)
--  Import   : phpMyAdmin > Import, atau  mysql -u root < database/schema.sql
--  Aman dijalankan ulang (CREATE ... IF NOT EXISTS), tidak menghapus data.
-- ============================================================================

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `fidapay`
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `fidapay`;

-- ----------------------------------------------------------------------------
-- users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(100) NOT NULL,
  `username`      VARCHAR(50)  NOT NULL,
  `email`         VARCHAR(150) NULL,
  `password`      VARCHAR(255) NOT NULL COMMENT 'password_hash()',
  `role`          ENUM('super_admin','super_admin2','admin','operator') NOT NULL DEFAULT 'operator',
  `status`        ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `last_login_at` DATETIME NULL,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_status` (`role`,`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- students  (master santri)
--   no_urut    : "NO. URUT" pada cetakan rekap
--   dawis_blok : TIDAK DIPAKAI lagi oleh aplikasi (field Dawis/Blok dihapus dari form & tampilan). Kolom dipertahankan agar data lama aman.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `students` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_code` VARCHAR(20)  NOT NULL,
  `nis`          VARCHAR(30)  NULL,
  `no_urut`      INT UNSIGNED NULL,
  `name`         VARCHAR(100) NOT NULL,
  `jenjang`      VARCHAR(10) NOT NULL,
  `kelas`        VARCHAR(20)  NOT NULL,
  `dawis_blok`   VARCHAR(100) NULL COMMENT 'tidak dipakai lagi; dipertahankan untuk data lama',
  `status`       ENUM('aktif','nonaktif','alumni') NOT NULL DEFAULT 'aktif',
  `graduated_at` DATE NULL,
  `graduation_year` SMALLINT UNSIGNED NULL,
  `graduation_academic_year` VARCHAR(9) NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME NULL COMMENT 'arsip (soft delete)',
  `deleted_by`   INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_code` (`student_code`),
  UNIQUE KEY `uq_students_nis` (`nis`),
  KEY `idx_students_name` (`name`),
  KEY `idx_students_jenjang_kelas` (`jenjang`,`kelas`),
  KEY `idx_students_status` (`status`),
  KEY `idx_students_graduation` (`graduation_year`),
  KEY `idx_students_deleted` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- savings_transactions  (ledger — sumber kebenaran saldo)
--   jenjang & kelas  : snapshot saat transaksi dibuat
--   period_*         : periode tabungan (bisa berbeda dari bulan transaction_date)
--   deleted_at       : soft delete. SEMUA query wajib memfilter deleted_at IS NULL
--                      (gunakan Database::STUDENT_BALANCES / model untuk konsistensi)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `savings_transactions` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `transaction_code` VARCHAR(25) NOT NULL COMMENT 'TAB-YYYYMMDD-NNNN',
  `student_id`       INT UNSIGNED NOT NULL,
  `transaction_date` DATE NOT NULL,
  `period_month`     TINYINT UNSIGNED NOT NULL,
  `period_year`      SMALLINT UNSIGNED NOT NULL,
  `jenjang`          VARCHAR(10) NOT NULL,
  `kelas`            VARCHAR(20) NOT NULL,
  `mutation_type`    ENUM('masuk','keluar') NOT NULL,
  `amount`           BIGINT UNSIGNED NOT NULL COMMENT 'rupiah, integer',
  `description`      VARCHAR(255) NOT NULL,
  `created_by`       INT UNSIGNED NOT NULL,
  `updated_by`       INT UNSIGNED NULL,
  `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`       DATETIME NULL,
  `deleted_by`       INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tx_code` (`transaction_code`),
  KEY `idx_tx_student_date` (`student_id`,`transaction_date`,`id`),
  KEY `idx_tx_date` (`transaction_date`),
  KEY `idx_tx_jenjang` (`jenjang`),
  KEY `idx_tx_kelas` (`kelas`),
  KEY `idx_tx_mutation` (`mutation_type`),
  KEY `idx_tx_period` (`period_year`,`period_month`),
  KEY `idx_tx_deleted` (`deleted_at`),
  KEY `idx_tx_created_by` (`created_by`),
  KEY `idx_tx_date_class` (`transaction_date`,`jenjang`,`kelas`),
  CONSTRAINT `chk_tx_amount` CHECK (`amount` > 0),
  CONSTRAINT `chk_tx_month`  CHECK (`period_month` BETWEEN 1 AND 12),
  CONSTRAINT `fk_tx_student`    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_tx_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_tx_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- transaction_sequences  (penomoran TAB-YYYYMMDD-NNNN yang atomik)
--   Dipakai:  INSERT INTO transaction_sequences (seq_date,last_no) VALUES (?,LAST_INSERT_ID(1))
--             ON DUPLICATE KEY UPDATE last_no = LAST_INSERT_ID(last_no + 1);
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transaction_sequences` (
  `seq_date` DATE NOT NULL,
  `last_no`  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`seq_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- sync_state  (penghitung revisi untuk polling realtime — 1 baris per scope)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sync_state` (
  `scope`      VARCHAR(30) NOT NULL,
  `revision`   BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`scope`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- audit_logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id`      INT UNSIGNED NULL,
  `user_name`    VARCHAR(100) NOT NULL COMMENT 'snapshot nama saat aksi terjadi',
  `action`       VARCHAR(100) NOT NULL,
  `module`       VARCHAR(50)  NOT NULL,
  `reference_id` VARCHAR(50)  NULL,
  `description`  VARCHAR(500) NULL,
  `ip_address`   VARCHAR(45)  NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_module_date` (`module`,`created_at`),
  KEY `idx_audit_user` (`user_id`),
  KEY `idx_audit_reference` (`reference_id`),
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- login_attempts  (pembatasan percobaan login)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `identifier`   VARCHAR(150) NOT NULL,
  `ip_address`   VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_login_identifier` (`identifier`,`attempted_at`),
  KEY `idx_login_ip` (`ip_address`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- settings  (key/value)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `settings` (
  `setting_key`   VARCHAR(60) NOT NULL,
  `setting_value` TEXT NULL,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Kenaikan kelas & riwayat kelas (Revisi 1)
-- ----------------------------------------------------------------------------
-- satu baris per proses kenaikan satu kelas pada satu tahun ajaran
CREATE TABLE IF NOT EXISTS `class_promotions` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `from_year`     VARCHAR(9)  NOT NULL COMMENT 'tahun ajaran asal, mis. 2025/2026',
  `to_year`       VARCHAR(9)  NOT NULL COMMENT 'tahun ajaran tujuan, mis. 2026/2027',
  `jenjang_asal`  VARCHAR(10) NOT NULL,
  `kelas_asal`    VARCHAR(20) NOT NULL,
  `jenjang_tujuan` VARCHAR(10) NULL COMMENT 'NULL = lulus',
  `kelas_tujuan`  VARCHAR(20) NULL COMMENT 'NULL = lulus',
  `count_naik`    INT UNSIGNED NOT NULL DEFAULT 0,
  `count_tinggal` INT UNSIGNED NOT NULL DEFAULT 0,
  `count_lulus`   INT UNSIGNED NOT NULL DEFAULT 0,
  `processed_by`  INT UNSIGNED NOT NULL,
  `processed_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_promotion_class_year` (`from_year`,`jenjang_asal`,`kelas_asal`),
  KEY `idx_promotion_processed` (`processed_at`),
  CONSTRAINT `fk_promotion_user` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- riwayat kelas per santri (tidak pernah diubah/dihapus aplikasi)
CREATE TABLE IF NOT EXISTS `student_class_history` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `student_id`       INT UNSIGNED NOT NULL,
  `promotion_id`     INT UNSIGNED NOT NULL,
  `from_year`        VARCHAR(9)  NOT NULL,
  `academic_year`    VARCHAR(9)  NOT NULL COMMENT 'tahun ajaran tujuan',
  `previous_jenjang` VARCHAR(10) NOT NULL,
  `previous_class`   VARCHAR(20) NOT NULL,
  `new_jenjang`      VARCHAR(10) NULL COMMENT 'NULL = lulus',
  `new_class`        VARCHAR(20) NULL COMMENT 'NULL = lulus',
  `promotion_status` ENUM('naik','tidak_naik','lulus') NOT NULL,
  `processed_by`     INT UNSIGNED NOT NULL,
  `processed_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_history_student_year` (`student_id`,`from_year`),
  KEY `idx_history_promotion` (`promotion_id`),
  KEY `idx_history_student_date` (`student_id`,`processed_at`),
  CONSTRAINT `fk_history_student`   FOREIGN KEY (`student_id`)   REFERENCES `students` (`id`)          ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_history_promotion` FOREIGN KEY (`promotion_id`) REFERENCES `class_promotions` (`id`)  ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_history_user`      FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`)             ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Pembayaran (Migrasi 003): payments > payment_items > payment_installments
--   Nominal dibayar selalu dihitung dari payment_installments (riwayat cicilan), tidak disimpan sebagai kolom.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_code` VARCHAR(25) NOT NULL COMMENT 'PAY-YYYYMMDD-NNNN',
  `student_id`   INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `jenjang`      VARCHAR(10) NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `kelas`        VARCHAR(20) NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `notes`        VARCHAR(255) NULL,
  `created_by`   INT UNSIGNED NOT NULL,
  `updated_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME NULL COMMENT 'soft delete',
  `deleted_by`   INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_code` (`payment_code`),
  KEY `idx_pay_student_date` (`student_id`,`payment_date`,`id`),
  KEY `idx_pay_date` (`payment_date`),
  KEY `idx_pay_deleted` (`deleted_at`),
  KEY `idx_pay_created_by` (`created_by`),
  CONSTRAINT `fk_pay_student`    FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pay_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_items` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payment_id`   BIGINT UNSIGNED NOT NULL,
  `category`     VARCHAR(24) NOT NULL COMMENT 'kode dari payment_categories',
  `period_month` TINYINT UNSIGNED NULL COMMENT 'SPP & antar jemput',
  `period_year`  SMALLINT UNSIGNED NULL COMMENT 'SPP & antar jemput',
  `description`  VARCHAR(150) NULL COMMENT 'jenis antar jemput / nama pembayaran lain-lain',
  `notes`        VARCHAR(255) NULL,
  `amount_due`   BIGINT UNSIGNED NOT NULL COMMENT 'nominal tagihan (rupiah)',
  `due_date`     DATE NULL COMMENT 'jatuh tempo tagihan',
  `dup_key`      VARCHAR(100) NULL COMMENT 'kunci anti-duplikasi tagihan (SPP/antar jemput); NULL bila dihapus atau kategori lain-lain',
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pitem_dup` (`dup_key`),
  KEY `idx_pitem_payment` (`payment_id`,`deleted_at`),
  KEY `idx_pitem_period` (`category`,`period_year`,`period_month`),
  CONSTRAINT `chk_pitem_due`   CHECK (`amount_due` > 0),
  CONSTRAINT `chk_pitem_month` CHECK (`period_month` IS NULL OR `period_month` BETWEEN 1 AND 12),
  CONSTRAINT `fk_pitem_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Pembayaran & Master Rekening (Migrasi 008): transaksi pembayaran memuat detail (payment_installments.receipt_id)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bank_accounts` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(80)  NOT NULL COMMENT 'nama rekening / label yang dipilih di form (mis. BSI Operasional)',
  `account_type`   ENUM('bank','kas') NOT NULL DEFAULT 'bank' COMMENT 'kas = uang tunai, bank = rekening bank (migrasi 010)',
  `bank_name`      VARCHAR(60)  NULL,
  `account_number` VARCHAR(40)  NULL,
  `account_holder` VARCHAR(100) NULL,
  `opening_balance` BIGINT NOT NULL DEFAULT 0 COMMENT 'saldo awal (rupiah) sebelum ada mutasi tercatat (migrasi 014)',
  `opening_date`   DATE NULL COMMENT 'tanggal saldo awal',
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Penyesuaian saldo Kas/Rekening (Migrasi 012)
CREATE TABLE IF NOT EXISTS `account_adjustments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `account_id` INT UNSIGNED NOT NULL,
  `amount`     BIGINT NOT NULL COMMENT 'bertanda: + tambah saldo, - kurangi saldo',
  `kind`       ENUM('atur','tambah','kurang') NOT NULL DEFAULT 'tambah' COMMENT 'cara pengisian di layar: atur saldo menjadi / tambah / kurangi',
  `adj_date`   DATE NOT NULL,
  `note`       VARCHAR(150) NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_adj_account` (`account_id`, `adj_date`),
  CONSTRAINT `chk_adj_amount` CHECK (`amount` <> 0),
  CONSTRAINT `fk_adj_account` FOREIGN KEY (`account_id`) REFERENCES `bank_accounts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mutasi Kas & Bank: pemasukan/pengeluaran manual (Migrasi 014)
CREATE TABLE IF NOT EXISTS `account_mutations` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `voucher_code` VARCHAR(25)  NOT NULL COMMENT 'BM-YYYYMM-NNN (masuk) / BK-YYYYMM-NNN (keluar)',
  `account_id`   INT UNSIGNED NOT NULL,
  `direction`    ENUM('in','out') NOT NULL COMMENT 'in = pemasukan, out = pengeluaran',
  `mut_date`     DATE NOT NULL,
  `amount`       BIGINT UNSIGNED NOT NULL,
  `category`     VARCHAR(60)  NULL COMMENT 'mis. Donasi, Gaji, Listrik, ATK',
  `party`        VARCHAR(120) NULL COMMENT 'pihak: sumber (masuk) atau penerima (keluar)',
  `description`  VARCHAR(255) NOT NULL,
  `ref_no`       VARCHAR(60)  NULL COMMENT 'nomor referensi / lampiran',
  `note`         VARCHAR(255) NULL,
  `request_key`  VARCHAR(64)  NULL COMMENT 'token sekali pakai dari form: mencegah catatan ganda saat klik dua kali',
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_by`   INT UNSIGNED NULL,
  `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `voided_at`    DATETIME NULL COMMENT 'terisi = dibatalkan (riwayat tetap ada, tidak dihitung ke saldo)',
  `voided_by`    INT UNSIGNED NULL,
  `void_reason`  VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mut_code` (`voucher_code`),
  UNIQUE KEY `uq_mut_key` (`request_key`),
  KEY `idx_mut_account_date` (`account_id`, `mut_date`),
  KEY `idx_mut_date` (`mut_date`),
  KEY `idx_mut_voided` (`voided_at`),
  CONSTRAINT `chk_mut_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_mut_account` FOREIGN KEY (`account_id`) REFERENCES `bank_accounts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `mutation_sequences` (
  `prefix`  CHAR(2) NOT NULL COMMENT 'BM / BK',
  `ym`      CHAR(6) NOT NULL COMMENT 'YYYYMM',
  `last_no` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`prefix`, `ym`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_receipts` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `receipt_code`    VARCHAR(25) NOT NULL COMMENT 'BYR-YYYYMMDD-NNNN',
  `student_id`      INT UNSIGNED NOT NULL,
  `bank_account_id` INT UNSIGNED NULL COMMENT 'rekening sumber (informasi saja); NULL = pembayaran lama sebelum ada rekening',
  `receipt_date`    DATE NOT NULL,
  `total_amount`    BIGINT UNSIGNED NOT NULL COMMENT 'jumlah seluruh detail (rupiah)',
  `jenjang`         VARCHAR(10) NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `kelas`           VARCHAR(20) NOT NULL COMMENT 'snapshot saat transaksi dibuat',
  `notes`           VARCHAR(255) NULL,
  `request_key`     VARCHAR(64) NULL COMMENT 'token sekali pakai dari form: mencegah transaksi ganda saat klik dua kali',
  `created_by`      INT UNSIGNED NOT NULL,
  `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `voided_at`       DATETIME NULL COMMENT 'terisi = dibatalkan (detailnya ikut dibatalkan, riwayat tetap ada)',
  `voided_by`       INT UNSIGNED NULL,
  `void_reason`     VARCHAR(255) NULL,
  `deleted_at`      DATETIME NULL COMMENT 'terisi = transaksi dihapus (disembunyikan dari aplikasi; migrasi 013)',
  `deleted_by`      INT UNSIGNED NULL,
  `delete_reason`   VARCHAR(255) NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipt_code` (`receipt_code`),
  UNIQUE KEY `uq_receipt_key` (`request_key`),
  KEY `idx_receipt_student` (`student_id`,`receipt_date`,`id`),
  KEY `idx_receipt_date` (`receipt_date`),
  KEY `idx_receipt_bank` (`bank_account_id`),
  KEY `idx_receipt_voided` (`voided_at`),
  KEY `idx_receipt_deleted` (`deleted_at`),
  CONSTRAINT `chk_receipt_total` CHECK (`total_amount` > 0),
  CONSTRAINT `fk_receipt_student`    FOREIGN KEY (`student_id`)      REFERENCES `students` (`id`)      ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_receipt_bank`       FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_receipt_created_by` FOREIGN KEY (`created_by`)      REFERENCES `users` (`id`)         ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `receipt_sequences` (
  `seq_date` DATE NOT NULL,
  `last_no`  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`seq_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_installments` (
  `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `item_id`    BIGINT UNSIGNED NOT NULL,
  `receipt_id` BIGINT UNSIGNED NULL COMMENT 'transaksi pembayaran pemilik detail ini',
  `paid_at`    DATE NOT NULL,
  `amount`     BIGINT UNSIGNED NOT NULL COMMENT 'rupiah, integer',
  `note`       VARCHAR(255) NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `deleted_at` DATETIME NULL,
  `deleted_by` INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pinst_item` (`item_id`,`deleted_at`),
  KEY `idx_pinst_date` (`paid_at`),
  KEY `idx_pinst_receipt` (`receipt_id`),
  CONSTRAINT `chk_pinst_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_pinst_item`       FOREIGN KEY (`item_id`)    REFERENCES `payment_items` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pinst_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)         ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_pinst_receipt`    FOREIGN KEY (`receipt_id`) REFERENCES `payment_receipts` (`id`)  ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_sequences` (
  `seq_date` DATE NOT NULL,
  `last_no`  INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`seq_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Master Data (Migrasi 004): kategori pembayaran, jenis/nama item, dan tarif tagihan per santri
-- ----------------------------------------------------------------------------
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
  `note`          VARCHAR(150) NULL COMMENT 'keterangan singkat (opsional)',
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

-- ----------------------------------------------------------------------------
-- Master Jenjang & Tahun Ajaran (Migrasi 005)
--   levels          jenjang + aturan kelas (kind angka/label) + jenjang tujuan saat kelas terakhir naik (NULL = lulus)
--   academic_years  daftar tahun ajaran; satu aktif
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `levels` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code`       VARCHAR(10)  NOT NULL COMMENT 'kode jenjang, dirujuk santri & transaksi (tidak berubah)',
  `name`       VARCHAR(60)  NOT NULL,
  `kind`       VARCHAR(8)   NOT NULL DEFAULT 'angka' COMMENT 'angka = kelas 1..N + rombel (1A); label = daftar nama kelas (TK A, TK B)',
  `grades`     VARCHAR(255) NOT NULL COMMENT 'angka: jumlah tingkat; label: daftar dipisah koma',
  `sections`   VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'jenjang bernomor: rombel yang sah, mis. A,B,C (kosong = bebas)',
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

CREATE TABLE IF NOT EXISTS `classrooms` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jenjang`    VARCHAR(10)  NOT NULL COMMENT 'kode jenjang (levels.code)',
  `kelas`      VARCHAR(20)  NOT NULL COMMENT 'nama kelas, huruf besar (mis. 4A, TK A)',
  `homeroom`   VARCHAR(100) NULL COMMENT 'wali kelas',
  `capacity`   SMALLINT UNSIGNED NULL COMMENT 'kapasitas santri; NULL = tanpa batas',
  `note`       VARCHAR(150) NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1 COMMENT '0 = tidak dapat dipilih untuk santri baru/pindah kelas',
  `is_hidden`  TINYINT(1)   NOT NULL DEFAULT 0 COMMENT '1 = kelas dihapus dari daftar (aturan jenjang tidak diubah)',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classrooms_class` (`jenjang`,`kelas`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- schema_migrations: instalasi baru dari berkas ini sudah mencakup migrasi 001 s/d 015
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(100) NOT NULL PRIMARY KEY,
  `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO `schema_migrations` (`version`) VALUES ('001_revisi1_kenaikan_alumni'), ('002_revisi2_indeks_dashboard'), ('003_pembayaran'), ('004_master_data'), ('005_jenjang_tahun_ajaran'), ('006_rombel_jenjang'), ('007_master_kelas'), ('008_tagihan_pembayaran_rekening'), ('009_tarif_massal'), ('010_tipe_kas_bank'), ('011_role_super_admin2'), ('012_penyesuaian_saldo'), ('013_hapus_transaksi'), ('014_mutasi_kas_bank'), ('015_kelas_disembunyikan');

-- Saldo per santri: subkueri Database::STUDENT_BALANCES (bukan VIEW; hosting gratis menolak CREATE VIEW)

-- ----------------------------------------------------------------------------
-- Data awal sistem (bukan data dummy)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `sync_state` (`scope`,`revision`) VALUES ('savings',1),('students',1),('payments',1),('master',1),('accounts',1),('settings',1);

INSERT IGNORE INTO `levels` (`code`,`name`,`kind`,`grades`,`next_code`,`print_name`,`sort_order`) VALUES
  ('TK','Taman Kanak-kanak','label','TK A,TK B','SD','TK / KB',10),
  ('SD','Sekolah Dasar','angka','6',NULL,NULL,20);

INSERT IGNORE INTO `academic_years` (`label`,`start_year`,`start_date`,`end_date`,`is_active`)
SELECT CONCAT(t.y,'/',t.y+1), t.y, CONCAT(t.y,'-07-01'), CONCAT(t.y+1,'-06-30'),
       (t.y = IF(MONTH(CURDATE()) >= 7, YEAR(CURDATE()), YEAR(CURDATE()) - 1))
  FROM (SELECT 2024 AS y UNION ALL SELECT 2025 UNION ALL SELECT 2026 UNION ALL SELECT 2027) t;

INSERT IGNORE INTO `settings` (`setting_key`,`setting_value`) VALUES
  ('school_name','Nama Lembaga'),
  ('allow_negative_balance','0'),
  ('menu_tabungan','1');
