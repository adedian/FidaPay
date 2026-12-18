-- ============================================================================
--  Migrasi 009 — Tarif Massal: keterangan pada jenis/nama item
--  Hanya MENAMBAH satu kolom opsional; data lama tidak diubah atau dihapus. Aman dijalankan ulang.
--
--  payment_presets.note = keterangan singkat jenis (mis. "Rute dalam kota") yang tampil di daftar Tarif Massal.
--  Nominal tarif tetap di payment_presets.amount; tagihan/pembayaran lama tidak ikut berubah saat tarif diubah
--  (tagihan menyimpan nominalnya sendiri di payment_items.amount_due).
-- ============================================================================

ALTER TABLE `payment_presets` ADD COLUMN `note` VARCHAR(150) NULL COMMENT 'keterangan singkat (opsional)' AFTER `amount`;
