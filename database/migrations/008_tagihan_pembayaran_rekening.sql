-- ============================================================================
--  Migrasi 008 — Pemisahan Tagihan & Pembayaran, Master Rekening, pengaturan Menu Tabungan
--  Hanya MENAMBAH tabel/kolom; tabel & data lama (santri, tabungan, tagihan, cicilan) tidak diubah atau dihapus.
--  Aman dijalankan ulang.
--
--  TAGIHAN    = payments (kepala) + payment_items (satu tagihan per baris); kolom baru due_date = jatuh tempo.
--  PEMBAYARAN = payment_receipts (satu transaksi: santri, rekening sumber, tanggal) yang memuat banyak
--               payment_installments (detail: tagihan mana, berapa). Sisa tagihan = tagihan - SUM(detail aktif).
--  bank_accounts = Master Rekening; rekening sumber HANYA informasi pencatatan (tidak ada saldo/mutasi).
--  Cicilan lama (receipt_id kosong) dibungkus otomatis menjadi satu transaksi pembayaran per cicilan.
-- ============================================================================

CREATE TABLE IF NOT EXISTS `bank_accounts` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(80)  NOT NULL COMMENT 'nama rekening / label yang dipilih di form (mis. BSI Operasional)',
  `bank_name`      VARCHAR(60)  NULL,
  `account_number` VARCHAR(40)  NULL,
  `account_holder` VARCHAR(100) NULL,
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `payment_items` ADD COLUMN `due_date` DATE NULL COMMENT 'jatuh tempo tagihan' AFTER `amount_due`;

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
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_receipt_code` (`receipt_code`),
  UNIQUE KEY `uq_receipt_key` (`request_key`),
  KEY `idx_receipt_student` (`student_id`,`receipt_date`,`id`),
  KEY `idx_receipt_date` (`receipt_date`),
  KEY `idx_receipt_bank` (`bank_account_id`),
  KEY `idx_receipt_voided` (`voided_at`),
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

ALTER TABLE `payment_installments` ADD COLUMN `receipt_id` BIGINT UNSIGNED NULL COMMENT 'transaksi pembayaran pemilik detail ini' AFTER `item_id`;

ALTER TABLE `payment_installments` ADD KEY `idx_pinst_receipt` (`receipt_id`);

ALTER TABLE `payment_installments` ADD CONSTRAINT `fk_pinst_receipt` FOREIGN KEY (`receipt_id`) REFERENCES `payment_receipts` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT;

-- Cicilan lama (aktif, tagihannya aktif) -> satu transaksi pembayaran per cicilan
INSERT IGNORE INTO `payment_receipts` (`receipt_code`,`student_id`,`bank_account_id`,`receipt_date`,`total_amount`,`jenjang`,`kelas`,`notes`,`created_by`,`created_at`)
SELECT CONCAT('BYR-', DATE_FORMAT(n.paid_at,'%Y%m%d'), '-L', LPAD(n.id,5,'0')), p.student_id, NULL, n.paid_at, n.amount, p.jenjang, p.kelas, n.note, n.created_by, n.created_at
  FROM `payment_installments` n
  JOIN `payment_items` i ON i.id = n.item_id AND i.deleted_at IS NULL
  JOIN `payments` p ON p.id = i.payment_id AND p.deleted_at IS NULL
 WHERE n.receipt_id IS NULL AND n.deleted_at IS NULL;

UPDATE `payment_installments` n
  JOIN `payment_receipts` r ON r.receipt_code = CONCAT('BYR-', DATE_FORMAT(n.paid_at,'%Y%m%d'), '-L', LPAD(n.id,5,'0'))
   SET n.receipt_id = r.id
 WHERE n.receipt_id IS NULL AND n.deleted_at IS NULL;

INSERT IGNORE INTO `sync_state` (`scope`,`revision`) VALUES ('accounts',1),('settings',1);

-- Menu Tabungan: 1 = tampil & dapat diakses semua pengguna, 0 = disembunyikan & ditolak (data tidak dihapus)
INSERT IGNORE INTO `settings` (`setting_key`,`setting_value`) VALUES ('menu_tabungan','1');
