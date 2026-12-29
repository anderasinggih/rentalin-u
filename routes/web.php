<?php

use App\Modules\Activity\ActivityController;
use App\Modules\Admin\AnalyticsController;
use App\Modules\Attendance\AttendanceController;
use App\Modules\Auth\AuthController;
use App\Modules\Blacklist\BlacklistController;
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

    // Menu 1: Pesanan & Kalender (Read)
    Route::get('/pesanan', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('/pesanan/{booking}/bayar', [BookingController::class, 'pay'])->name('bookings.pay');

    // Menu 2: Unit & Voucher Promo (Read redirect)
    Route::get('/unit-voucher', [CatalogController::class, 'index'])->name('catalog.index');

    // Menu 3: Catatan Keuangan (Read)
    Route::get('/keuangan', [FinanceController::class, 'index'])->name('finance.index');

    // Menu 4: Rekap (Read)
    Route::get('/rekap', [RecapController::class, 'index'])->name('recap.index');

    // Menu 5: Aktivitas (Read)
    Route::get('/aktivitas', [ActivityController::class, 'index'])->name('activity.index');

    // Menu 6: Feed Lintas Web (Semua role termasuk Supervisor bisa lihat, posting, komentar; hapus: Owner atau pembuat sendiri)
    Route::get('/feed', [BlacklistController::class, 'index'])->name('feed.index');
    Route::post('/feed', [BlacklistController::class, 'store'])->name('feed.store');
    Route::delete('/feed/{post}', [BlacklistController::class, 'destroy'])->name('feed.destroy');
    Route::post('/feed/{post}/komentar', [BlacklistController::class, 'storeComment'])->name('feed.comments.store');
    Route::delete('/feed/komentar/{comment}', [BlacklistController::class, 'destroyComment'])->name('feed.comments.destroy');
    Route::get('/feed/lampiran/{attachment}', [BlacklistController::class, 'downloadAttachment'])->name('feed.attachment');

    // Alias lama /blacklist agar tetap kompatibel
    Route::get('/blacklist', fn () => redirect()->route('feed.index'))->name('blacklist.index');
    Route::post('/blacklist', [BlacklistController::class, 'store'])->name('blacklist.store');
    Route::delete('/blacklist/{post}', [BlacklistController::class, 'destroy'])->name('blacklist.destroy');
    Route::post('/blacklist/{post}/komentar', [BlacklistController::class, 'storeComment'])->name('blacklist.comments.store');
    Route::delete('/blacklist/komentar/{comment}', [BlacklistController::class, 'destroyComment'])->name('blacklist.comments.destroy');
    Route::get('/blacklist/lampiran/{attachment}', [BlacklistController::class, 'downloadAttachment'])->name('blacklist.attachment');

    // Menu Pengaturan (Read; tab cabang & qris dikunci khusus Owner di controller)
    Route::get('/pengaturan', [SettingsController::class, 'index'])->name('settings.index');

    // Switch filter cabang aktif (Owner, Administrator, Supervisor)
    Route::post('/switch-branch', [AuthController::class, 'switchBranch'])->name('owner.switch-branch');

    // In-Web Notification Endpoint
    Route::get('/notifications/due', [NotificationController::class, 'due'])->name('notifications.due');

    // Absensi Kamera & GPS (Semua akun bisa absen; data + foto masuk ke Google Sheets via Apps Script)
    Route::get('/absensi', [AttendanceController::class, 'index'])->name('attendance.index');
    Route::post('/absensi', [AttendanceController::class, 'store'])->name('attendance.store');

    // Aksi tulis operasional (diblokir untuk role Supervisor read-only)
    Route::middleware('writable')->group(function () {
        Route::post('/pesanan', [BookingController::class, 'store'])->name('bookings.store');
        Route::patch('/pesanan/{booking}/status', [BookingController::class, 'updateStatus'])->name('bookings.status');
        Route::delete('/pesanan/{booking}', [BookingController::class, 'destroy'])->name('bookings.destroy');
        Route::post('/pesanan/{booking}/bayar/ajukan', [BookingController::class, 'requestPayment'])->name('bookings.pay.request');

        Route::post('/units', [CatalogController::class, 'storeUnit'])->name('units.store');
        Route::put('/units/{unit}', [CatalogController::class, 'updateUnit'])->name('units.update');
        Route::patch('/units/{unit}/toggle', [CatalogController::class, 'toggleUnitStatus'])->name('units.toggle');
        Route::delete('/units/{unit}', [CatalogController::class, 'destroyUnit'])->name('units.destroy');

        Route::post('/vouchers', [CatalogController::class, 'storeVoucher'])->name('vouchers.store');
        Route::put('/vouchers/{voucher}', [CatalogController::class, 'updateVoucher'])->name('vouchers.update');
        Route::patch('/vouchers/{voucher}/toggle', [CatalogController::class, 'toggleVoucher'])->name('vouchers.toggle');
        Route::delete('/vouchers/{voucher}', [CatalogController::class, 'destroyVoucher'])->name('vouchers.destroy');

        Route::post('/keuangan', [FinanceController::class, 'store'])->name('finance.store');
        Route::delete('/keuangan/{moneyNote}', [FinanceController::class, 'destroy'])->name('finance.destroy');
    });

    // Owner & Administrator Management
    Route::middleware('owner')->group(function () {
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

        // Pengaturan jam absensi & webhook Google Apps Script (hanya Owner / Administrator)
        Route::post('/pengaturan/absensi', [SettingsController::class, 'saveAttendance'])->name('settings.attendance');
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
