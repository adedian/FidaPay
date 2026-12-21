<?php
declare(strict_types=1);

use App\Controllers\AlumniController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BankAccountController;
use App\Controllers\MutationController;
use App\Controllers\DashboardController;
use App\Controllers\HomeController;
use App\Controllers\InvoiceController;
use App\Controllers\MasterDataController;
use App\Controllers\PaymentController;
use App\Controllers\PrintController;
use App\Controllers\PromotionController;
use App\Controllers\QuickAddController;
use App\Controllers\RecapController;
use App\Controllers\ReportController;
use App\Controllers\SavingsController;
use App\Controllers\SettingsController;
use App\Controllers\StudentController;
use App\Controllers\SyncController;
use App\Controllers\SystemController;
use App\Controllers\UserController;

/** @var App\Core\Router $router */

$router->get('/', [HomeController::class, 'index']);
$router->get('/health', [SystemController::class, 'health']);
$router->get('/brand/logo', [SettingsController::class, 'logo']); // publik: dipakai halaman login

// Tamu
$router->get('/login', [AuthController::class, 'showLogin'], ['guest']);
$router->post('/login', [AuthController::class, 'login'], ['guest']);

// Pengguna login
$router->group(['middleware' => ['auth']], function ($router) {
    $router->post('/logout', [AuthController::class, 'logout']);
    $router->get('/dashboard', [DashboardController::class, 'index'], ['can:dashboard.view']);
    $router->get('/api/dashboard/payments', [DashboardController::class, 'payments'], ['can:dashboard.view', 'can:payments.view']);
    // Komponen Tabungan di dashboard hanya tersedia bila menu Tabungan aktif.
    $router->get('/api/dashboard/summary', [DashboardController::class, 'summary'], ['feature:tabungan', 'can:dashboard.view']);
    $router->get('/api/dashboard/activity', [DashboardController::class, 'activity'], ['feature:tabungan', 'can:dashboard.view']);
    $router->get('/api/dashboard/classes', [DashboardController::class, 'classes'], ['feature:tabungan', 'can:dashboard.view']);
    $router->get('/api/sync', [SyncController::class, 'check']);
    $router->get('/api/nav', [SyncController::class, 'nav']); // sidebar terkini (mengikuti pengaturan fitur)

    // Audit log
    $router->get('/audit', [AuditController::class, 'index'], ['can:audit.view']);
    $router->get('/api/audit/list', [AuditController::class, 'list'], ['can:audit.view']);

    // Pengaturan (Super Admin)
    $router->get('/pengaturan', [SettingsController::class, 'index'], ['can:settings.manage']);
    $router->put('/api/settings', [SettingsController::class, 'update'], ['can:settings.manage']);
    $router->put('/api/settings/features/{feature}', [SettingsController::class, 'feature'], ['can:features.manage']); // ON/OFF fitur global (mis. Menu Tabungan)

    // Master Data (Super Admin): tarif santri, kategori pembayaran, jenis/nama item
    $router->get('/master-data', [MasterDataController::class, 'index'], ['can:master.manage']);
    // Tambah Cepat (dari form transaksi): sama dengan Master Data, jadi izin master.manage
    $router->post('/api/quick-add/preset', [QuickAddController::class, 'preset'], ['can:master.manage']);
    $router->post('/api/quick-add/category', [QuickAddController::class, 'category'], ['can:master.manage']);
    $router->post('/api/quick-add/account', [QuickAddController::class, 'account'], ['can:master.manage']);
    $router->get('/api/master/fees', [MasterDataController::class, 'fees'], ['can:master.manage']);
    $router->put('/api/master/fees', [MasterDataController::class, 'saveFees'], ['can:master.manage']);
    $router->post('/api/master/fees/apply', [MasterDataController::class, 'applyFees'], ['can:master.manage']);
    $router->put('/api/master/tariffs', [MasterDataController::class, 'saveTariffs'], ['can:master.manage']); // Tarif Massal: nominal jenis Antar Jemput & Lain-lain
    $router->post('/api/master/categories', [MasterDataController::class, 'storeCategory'], ['can:master.manage']);
    $router->put('/api/master/categories/{id:int}', [MasterDataController::class, 'updateCategory'], ['can:master.manage']);
    $router->put('/api/master/categories/{id:int}/status', [MasterDataController::class, 'categoryStatus'], ['can:master.manage']);
    $router->delete('/api/master/categories/{id:int}', [MasterDataController::class, 'destroyCategory'], ['can:master.manage']);
    $router->post('/api/master/presets', [MasterDataController::class, 'storePreset'], ['can:master.manage']);
    $router->put('/api/master/presets/{id:int}', [MasterDataController::class, 'updatePreset'], ['can:master.manage']);
    $router->delete('/api/master/presets/{id:int}', [MasterDataController::class, 'destroyPreset'], ['can:master.manage']);
    $router->post('/api/master/levels', [MasterDataController::class, 'storeLevel'], ['can:master.manage']);
    $router->put('/api/master/levels/{id:int}', [MasterDataController::class, 'updateLevel'], ['can:master.manage']);
    $router->delete('/api/master/levels/{id:int}', [MasterDataController::class, 'destroyLevel'], ['can:master.manage']);
    $router->post('/api/master/classes', [MasterDataController::class, 'saveClass'], ['can:master.manage']);
    $router->post('/api/master/classes/remove', [MasterDataController::class, 'removeClass'], ['can:master.manage']);
    $router->delete('/api/master/classes/{id:int}', [MasterDataController::class, 'destroyClass'], ['can:master.manage']);
    $router->post('/api/master/accounts', [BankAccountController::class, 'store'], ['can:master.manage']);
    $router->put('/api/master/accounts/{id:int}', [BankAccountController::class, 'update'], ['can:master.manage']);
    $router->delete('/api/master/accounts/{id:int}', [BankAccountController::class, 'destroy'], ['can:master.manage']);
    $router->get('/api/master/accounts/{id:int}/adjustments', [BankAccountController::class, 'adjustments'], ['can:master.manage']);
    $router->post('/api/master/accounts/{id:int}/adjust', [BankAccountController::class, 'adjust'], ['can:master.manage']); // atur saldo kas/rekening
    $router->post('/api/master/years', [MasterDataController::class, 'storeYear'], ['can:master.manage']);
    $router->put('/api/master/years/{id:int}', [MasterDataController::class, 'updateYear'], ['can:master.manage']);
    $router->put('/api/master/years/{id:int}/activate', [MasterDataController::class, 'activateYear'], ['can:master.manage']);
    $router->delete('/api/master/years/{id:int}', [MasterDataController::class, 'destroyYear'], ['can:master.manage']);

    // Pengguna (Super Admin)
    $router->get('/pengguna', [UserController::class, 'index'], ['can:users.manage']);
    $router->get('/api/users', [UserController::class, 'list'], ['can:users.manage']);
    $router->post('/api/users', [UserController::class, 'store'], ['can:users.manage']);
    $router->put('/api/users/{id:int}', [UserController::class, 'update'], ['can:users.manage']);
    $router->put('/api/users/{id:int}/status', [UserController::class, 'status'], ['can:users.manage']);
    $router->put('/api/users/{id:int}/password', [UserController::class, 'password'], ['can:users.manage']);

    // Cetak
    $router->get('/print/pembayaran/{id:int}', [PrintController::class, 'payment'], ['can:payments.view']);
    $router->get('/print/tagihan/{id:int}', [PrintController::class, 'invoice'], ['can:payments.view']);
    $router->get('/print/laporan-pembayaran', [PrintController::class, 'paymentsReport'], ['can:payments.view']);
    $router->get('/print/transaksi', [PrintController::class, 'mutations'], ['can:payments.view']);
    $router->get('/print/bukti-kas/{id:int}', [PrintController::class, 'voucher'], ['can:payments.view']);
    $router->get('/print/rekap-tarif', [RecapController::class, 'printTarif'], ['can:payments.view']);
    $router->get('/print/rekap-tagihan', [RecapController::class, 'printAll'], ['can:payments.view']);
    $router->get('/print/rekap-tagihan/{id:int}', [RecapController::class, 'printStudent'], ['can:payments.view']);
    $router->get('/print/kartu-tagihan', [RecapController::class, 'printCards'], ['can:payments.view']);
    $router->get('/print/kartu-tagihan/{id:int}', [RecapController::class, 'printCard'], ['can:payments.view']);
    $router->get('/print/rekap/{id:int}', [PrintController::class, 'rekap'], ['feature:tabungan', 'can:savings.view']);
    $router->get('/print/rekap', [PrintController::class, 'batch'], ['feature:tabungan', 'can:students.view', 'can:savings.view']);
    $router->get('/print/laporan', [PrintController::class, 'laporan'], ['feature:tabungan', 'can:reports.view']);
    $router->post('/api/print/log', [PrintController::class, 'log']); // izin diperiksa per jenis referensi di controller

    // Rekap tagihan & tarif (baca-saja)
    $router->get('/rekap/tarif', [RecapController::class, 'tarif'], ['can:payments.view']);
    $router->get('/rekap/tarif/export', [RecapController::class, 'exportTarif'], ['can:reports.export']);
    $router->get('/rekap/tagihan', [RecapController::class, 'santri'], ['can:payments.view']);
    $router->get('/rekap/tagihan/export', [RecapController::class, 'exportSantri'], ['can:reports.export']);
    $router->get('/rekap/tagihan/{id:int}', [RecapController::class, 'santriDetail'], ['can:payments.view']);

    // Laporan
    $router->get('/laporan', [ReportController::class, 'index'], ['feature:tabungan', 'can:reports.view']);
    $router->get('/laporan/export', [ReportController::class, 'export'], ['feature:tabungan', 'can:reports.export']);
    $router->get('/api/reports/summary', [ReportController::class, 'summary'], ['feature:tabungan', 'can:reports.view']);
    $router->get('/api/reports/students', [ReportController::class, 'students'], ['feature:tabungan', 'can:reports.view']);

    // Tabungan — seluruh rute dikunci oleh pengaturan "Menu Tabungan" (feature:tabungan): bila OFF, semua peran ditolak (403)
    $router->get('/tabungan/tambah', [SavingsController::class, 'create'], ['feature:tabungan', 'can:savings.create']);
    $router->post('/api/savings/create', [SavingsController::class, 'store'], ['feature:tabungan', 'can:savings.create']);
    $router->get('/tabungan', [SavingsController::class, 'index'], ['feature:tabungan', 'can:savings.view']);
    $router->get('/tabungan/santri/{id:int}', [SavingsController::class, 'student'], ['feature:tabungan', 'can:savings.view']);
    $router->get('/api/savings/student/{id:int}', [SavingsController::class, 'studentProfile'], ['feature:tabungan', 'can:savings.view']);
    $router->get('/api/savings/list', [SavingsController::class, 'list'], ['feature:tabungan', 'can:savings.view']);
    $router->put('/api/savings/{id:int}', [SavingsController::class, 'update'], ['feature:tabungan', 'can:savings.edit']);
    $router->delete('/api/savings/{id:int}', [SavingsController::class, 'destroy'], ['feature:tabungan', 'can:savings.delete']);
    $router->post('/api/savings/bulk-delete', [SavingsController::class, 'bulkDestroy'], ['feature:tabungan', 'can:savings.delete']);
    $router->get('/api/savings/balance', [SavingsController::class, 'balance'], ['feature:tabungan', 'can:savings.view']);
    $router->get('/api/savings/recent', [SavingsController::class, 'recent'], ['feature:tabungan', 'can:savings.view']);

    // Tagihan: kewajiban pembayaran santri (tidak ada mutasi uang di sini)
    $router->get('/tagihan', [InvoiceController::class, 'index'], ['can:payments.view']);
    $router->get('/tagihan/tambah', [InvoiceController::class, 'create'], ['can:payments.create']);
    $router->get('/tagihan/{id:int}', [InvoiceController::class, 'show'], ['can:payments.view']);
    $router->get('/tagihan/{id:int}/ubah', [InvoiceController::class, 'edit'], ['can:payments.edit']);
    $router->get('/api/invoices/list', [InvoiceController::class, 'list'], ['can:payments.view']);
    $router->get('/api/invoices/student/{id:int}', [InvoiceController::class, 'studentSnapshot'], ['can:payments.view']);
    $router->get('/api/invoices/{id:int}', [InvoiceController::class, 'get'], ['can:payments.view']);
    $router->post('/api/invoices', [InvoiceController::class, 'store'], ['can:payments.create']);
    $router->put('/api/invoices/{id:int}', [InvoiceController::class, 'update'], ['can:payments.edit']);
    $router->delete('/api/invoices/{id:int}', [InvoiceController::class, 'destroy'], ['can:payments.delete']);

    // Pembayaran: satu daftar transaksi uang masuk & keluar per kas/rekening (konsep Mutasi Bank Cashflow MRB).
    //  Pembayaran santri (BYR) mengurangi sisa tagihan; pemasukan lain (BM) & pengeluaran (BK) dicatat lewat /api/mutations.
    $router->get('/pembayaran', [PaymentController::class, 'index'], ['can:payments.view']);
    $router->get('/pembayaran/tambah', [PaymentController::class, 'create'], ['can:payments.create']);
    $router->get('/pembayaran/pengeluaran/tambah', [PaymentController::class, 'createExpense'], ['can:payments.create']);
    $router->get('/pembayaran/{id:int}',[PaymentController::class, 'show'], ['can:payments.view']);
    $router->get('/mutasi', [PaymentController::class, 'legacyMutations'], ['can:payments.view']); // alamat lama menu Mutasi -> Pembayaran
    $router->get('/api/payments/list', [PaymentController::class, 'list'], ['can:payments.view']);
    $router->get('/api/payments/export', [PaymentController::class, 'export'], ['can:reports.export']);
    $router->get('/api/payments/outstanding/{studentId:int}', [PaymentController::class, 'outstanding'], ['can:payments.view']);
    $router->get('/api/payments/{id:int}', [PaymentController::class, 'get'], ['can:payments.view']);
    $router->post('/api/payments', [PaymentController::class, 'store'], ['can:payments.create']);
    $router->post('/api/payments/{id:int}/void', [PaymentController::class, 'void'], ['can:payments.delete']);
    $router->delete('/api/payments/{id:int}', [PaymentController::class, 'destroy'], ['can:payments.delete']);
    $router->get('/api/mutations/{id:int}', [MutationController::class, 'get'], ['can:payments.view']);
    $router->post('/api/mutations', [MutationController::class, 'store'], ['can:payments.create']);
    $router->put('/api/mutations/{id:int}', [MutationController::class, 'update'], ['can:payments.edit']);
    $router->post('/api/mutations/{id:int}/void', [MutationController::class, 'void'], ['can:payments.delete']);

    // Kenaikan kelas (Admin ke atas)
    $router->get('/santri/kenaikan', [PromotionController::class, 'index'], ['can:promotions.manage']);
    $router->get('/api/promotions/candidates', [PromotionController::class, 'candidates'], ['can:promotions.manage']);
    $router->post('/api/promotions', [PromotionController::class, 'process'], ['can:promotions.manage']);

    // Tabungan alumni & rekap alumni
    $router->get('/tabungan/alumni', [AlumniController::class, 'index'], ['feature:tabungan', 'can:alumni.view']);
    $router->get('/tabungan/alumni/{id:int}', [AlumniController::class, 'show'], ['feature:tabungan', 'can:alumni.view', 'can:savings.view']);
    $router->get('/laporan/alumni', [AlumniController::class, 'rekap'], ['feature:tabungan', 'can:alumni.view']);
    $router->get('/api/alumni', [AlumniController::class, 'list'], ['feature:tabungan', 'can:alumni.view']);

    // Master santri
    $router->get('/santri', [StudentController::class, 'index'], ['can:students.view']);
    $router->get('/api/students', [StudentController::class, 'list'], ['can:students.view']);
    $router->get('/api/students/search', [StudentController::class, 'search'], ['can:students.view']);
    $router->post('/api/students', [StudentController::class, 'store'], ['can:students.manage']);
    $router->post('/api/students/bulk-delete', [StudentController::class, 'bulkDestroy'], ['can:students.manage']);
    $router->put('/api/students/{id:int}', [StudentController::class, 'update'], ['can:students.manage']);
    $router->put('/api/students/{id:int}/status', [StudentController::class, 'status'], ['can:students.manage']);
});
