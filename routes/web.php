<?php

use App\Modules\Activity\ActivityController;
use App\Modules\Admin\AnalyticsController;
use App\Modules\Auth\AuthController;
use App\Modules\Booking\BookingController;
use App\Modules\Catalog\CatalogController;
use App\Modules\Finance\FinanceController;
use App\Modules\Notification\NotificationController;
use App\Modules\Recap\RecapController;
use App\Modules\Settings\SettingsController;
use Illuminate\Support\Facades\Route;

// Public Invoice URL (dapat dibuka langsung oleh penyewa & dikirim via wa.me)
Route::get('/invoice/{token}', [BookingController::class, 'publicInvoice'])->name('invoice.public');

// Authentication
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware(['auth', 'branch.active'])->group(function () {
    Route::get('/', fn () => redirect()->route('bookings.index'));

    // Menu 1: Pesanan & Kalender
    Route::get('/pesanan', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/pesanan', [BookingController::class, 'store'])->name('bookings.store');
    Route::patch('/pesanan/{booking}/status', [BookingController::class, 'updateStatus'])->name('bookings.status');
    Route::delete('/pesanan/{booking}', [BookingController::class, 'destroy'])->name('bookings.destroy');
    Route::get('/pesanan/{booking}/bayar', [BookingController::class, 'pay'])->name('bookings.pay');
    Route::post('/pesanan/{booking}/bayar/ajukan', [BookingController::class, 'requestPayment'])->name('bookings.pay.request');

    // Menu 2: Unit & Voucher Promo
    Route::get('/unit-voucher', [CatalogController::class, 'index'])->name('catalog.index');
    Route::post('/units', [CatalogController::class, 'storeUnit'])->name('units.store');
    Route::put('/units/{unit}', [CatalogController::class, 'updateUnit'])->name('units.update');
    Route::patch('/units/{unit}/toggle', [CatalogController::class, 'toggleUnitStatus'])->name('units.toggle');
    Route::delete('/units/{unit}', [CatalogController::class, 'destroyUnit'])->name('units.destroy');

    Route::post('/vouchers', [CatalogController::class, 'storeVoucher'])->name('vouchers.store');
    Route::put('/vouchers/{voucher}', [CatalogController::class, 'updateVoucher'])->name('vouchers.update');
    Route::patch('/vouchers/{voucher}/toggle', [CatalogController::class, 'toggleVoucher'])->name('vouchers.toggle');
    Route::delete('/vouchers/{voucher}', [CatalogController::class, 'destroyVoucher'])->name('vouchers.destroy');

    // Menu 3: Catatan Keuangan (Money Notes)
    Route::get('/keuangan', [FinanceController::class, 'index'])->name('finance.index');
    Route::post('/keuangan', [FinanceController::class, 'store'])->name('finance.store');
    Route::delete('/keuangan/{moneyNote}', [FinanceController::class, 'destroy'])->name('finance.destroy');

    // Menu 4: Rekap
    Route::get('/rekap', [RecapController::class, 'index'])->name('recap.index');

    // Menu 5: Aktivitas
    Route::get('/aktivitas', [ActivityController::class, 'index'])->name('activity.index');

    // Menu Pengaturan (Unit, Voucher Promo, serta khusus Owner: Cabang/Akun & QRIS)
    Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');

    // In-Web Notification Endpoint
    Route::get('/notifications/due', [NotificationController::class, 'due'])->name('notifications.due');

    // Owner-only Branch Switcher & Master Management
    Route::middleware('owner')->group(function () {
        Route::post('/switch-branch', [AuthController::class, 'switchBranch'])->name('owner.switch-branch');
        Route::put('/branches/{branch}', [AuthController::class, 'updateBranch'])->name('branches.update');
        Route::post('/users', [AuthController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [AuthController::class, 'updateUser'])->name('users.update');
        Route::delete('/users/{user}', [AuthController::class, 'destroyUser'])->name('users.destroy');

        // ACC / tolak pembayaran QRIS (hanya Owner / Administrator)
        Route::post('/pesanan/{booking}/bayar/acc', [BookingController::class, 'approvePayment'])->name('bookings.pay.approve');
        Route::post('/pesanan/{booking}/bayar/tolak', [BookingController::class, 'rejectPayment'])->name('bookings.pay.reject');

        // Simpan / hapus QRIS statis (hanya Owner / Administrator)
        Route::post('/pengaturan/qris', [SettingsController::class, 'saveQris'])->name('settings.qris');
        Route::delete('/pengaturan/qris/{branch}', [SettingsController::class, 'deleteQris'])->name('settings.qris.destroy');
    });

    // Administrator-only Platform Management, Analytics & CRM Profiling
    Route::middleware('administrator')->group(function () {
        Route::post('/branches', [AuthController::class, 'storeBranch'])->name('branches.store');
        Route::patch('/branches/{branch}/toggle', [AuthController::class, 'toggleBranch'])->name('branches.toggle');
        Route::delete('/branches/{branch}', [AuthController::class, 'destroyBranch'])->name('branches.destroy');

        Route::get('/analisis', [AnalyticsController::class, 'index'])->name('admin.analytics');
        Route::put('/analisis/cabang/{branch}/crm', [AnalyticsController::class, 'updateBranchCrm'])->name('admin.branch.crm');
        Route::post('/analisis/cabang/{branch}/perpanjang', [AnalyticsController::class, 'renewBranch'])->name('admin.branch.renew');
        Route::put('/analisis/penyewa', [AnalyticsController::class, 'upsertCustomerProfile'])->name('admin.customer.upsert');
    });
});
