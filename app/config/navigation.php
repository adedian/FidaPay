<?php
declare(strict_types=1);

/**
 * Menu sidebar. 'perm' = izin yang dibutuhkan, 'ready' = halaman sudah dibangun, 'children' = submenu (menu induk).
 * Item yang belum ready tampil redup "Segera" selama app.show_planned_menu = true
 * (hanya penanda progres pengembangan; matikan di Phase 17).
 */
return [
    ['label' => null, 'items' => [
        ['label' => 'Dashboard', 'icon' => 'layout-dashboard', 'path' => '/dashboard', 'perm' => 'dashboard.view', 'ready' => true],
    ]],
    ['label' => 'Keuangan', 'items' => [
        // Menu induk (expand/collapse): 'children' = submenu; tampil bila minimal satu submenu boleh diakses.
        // 'feature' = menu dapat dimatikan Super Admin lewat Pengaturan (berlaku global, semua peran)
        ['label' => 'Tabungan', 'icon' => 'wallet', 'id' => 'tabungan', 'feature' => 'tabungan', 'children' => [
            ['label' => 'Tambah Tabungan',  'icon' => 'circle-plus',    'path' => '/tabungan/tambah', 'perm' => 'savings.create', 'ready' => true],
            ['label' => 'Riwayat Tabungan', 'icon' => 'history',        'path' => '/tabungan',        'perm' => 'savings.view',   'ready' => true],
            ['label' => 'Tabungan Alumni',  'icon' => 'graduation-cap', 'path' => '/tabungan/alumni', 'perm' => 'alumni.view',    'ready' => true],
        ]],
        // Tagihan = kewajiban yang dibuat; Pembayaran = uang yang diterima untuk mengurangi sisa tagihan
        ['label' => 'Pembayaran', 'icon' => 'receipt', 'id' => 'pembayaran', 'children' => [
            ['label' => 'Pembayaran', 'icon' => 'banknote',  'path' => '/pembayaran', 'perm' => 'payments.view', 'ready' => true],
            ['label' => 'Tagihan',    'icon' => 'file-text', 'path' => '/tagihan',    'perm' => 'payments.view', 'ready' => true],
            ['label' => 'Mutasi Kas & Bank', 'icon' => 'arrow-left-right', 'path' => '/mutasi', 'perm' => 'payments.view', 'ready' => true],
        ]],
    ]],
    ['label' => 'Santri', 'items' => [
        ['label' => 'Data Santri',     'icon' => 'users',          'path' => '/santri',           'perm' => 'students.view',    'ready' => true],
        ['label' => 'Kenaikan Kelas',  'icon' => 'trending-up',    'path' => '/santri/kenaikan',  'perm' => 'promotions.manage', 'ready' => true],
    ]],
    ['label' => 'Laporan', 'items' => [
        ['label' => 'Rekap Tarif Transaksi', 'icon' => 'tag',         'path' => '/rekap/tarif',   'perm' => 'payments.view', 'ready' => true],
        ['label' => 'Rekap Tagihan Santri',  'icon' => 'list-checks', 'path' => '/rekap/tagihan', 'perm' => 'payments.view', 'ready' => true],
        ['label' => 'Laporan Tabungan', 'icon' => 'file-chart', 'path' => '/laporan', 'perm' => 'reports.view', 'ready' => true, 'feature' => 'tabungan'],
        ['label' => 'Rekap Alumni',     'icon' => 'graduation-cap', 'path' => '/laporan/alumni', 'perm' => 'alumni.view', 'ready' => true, 'feature' => 'tabungan'],
    ]],
    ['label' => 'Sistem', 'items' => [
        ['label' => 'Master Data',      'icon' => 'database',    'path' => '/master-data', 'perm' => 'master.manage',   'ready' => true],
        ['label' => 'Pengguna',         'icon' => 'user-round',  'path' => '/pengguna',   'perm' => 'users.manage',    'ready' => true],
        ['label' => 'Pengaturan',       'icon' => 'settings',    'path' => '/pengaturan', 'perm' => 'settings.manage', 'ready' => true],
        ['label' => 'Audit Log',        'icon' => 'scroll-text', 'path' => '/audit',      'perm' => 'audit.view',      'ready' => true],
    ]],
];
