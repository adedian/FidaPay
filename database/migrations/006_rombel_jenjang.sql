-- ============================================================================
--  Migrasi 006 — Rombel (paralel) per jenjang
--  levels.sections: daftar rombel yang sah untuk jenjang bernomor, dipisah koma ("A,B,C").
--  Kosong = bebas (perilaku lama). Data santri tidak diubah. Aman dijalankan ulang.
-- ============================================================================

ALTER TABLE `levels` ADD COLUMN `sections` VARCHAR(100) NOT NULL DEFAULT '' COMMENT 'jenjang bernomor: rombel yang sah, mis. A,B,C (kosong = bebas)' AFTER `grades`;
