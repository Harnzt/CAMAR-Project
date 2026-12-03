<?php

use App\Http\Controllers\Admin\AdminManagementController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ProjectManagementController;
use App\Http\Controllers\Admin\ProjectVerificationController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\TransactionManagementController;
use App\Http\Controllers\Admin\UserVerificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BuyerDashboardController;
use App\Http\Controllers\CalculatorController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectPreferenceController;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// ========================================
// 1. AUTHENTICATION ROUTES
// ========================================

Route::middleware(['guest', 'throttle:10,1'])->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.process');
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.process');
});
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// ========================================
// 2. PUBLIC PAGES
// ========================================

// Landing Page
Route::get('/', [LandingController::class, 'index'])->name('home');

// Calculator Page
Route::get('/kalkulator', [CalculatorController::class, 'show'])->name('calculator');

// Education Page
Route::get('/edukasi', [LandingController::class, 'Education'])->name('edukasi');

// About Page
Route::get('/tentang', [LandingController::class, 'AboutUs'])->name('about');

// Verifikasi keaslian sertifikat (tujuan kode QR pada sertifikat)
Route::get('/verifikasi-sertifikat/{certificateNumber?}', [CertificateVerificationController::class, 'show'])
    ->where('certificateNumber', '[A-Za-z0-9\-]+')
    ->middleware('throttle:60,1')
    ->name('certificates.verify');

// Projects Page
Route::get('/proyek', [ProjectController::class, 'index'])->name('projects.index');
Route::get('/projects/{id}', [ProjectController::class, 'show'])->name('projects.show');

// Cart actions
Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
Route::get('/cart/count', [CartController::class, 'count'])->name('cart.count');
Route::post('/cart/add', [CartController::class, 'add'])->name('cart.add');
Route::post('/cart/update', [CartController::class, 'update'])->name('cart.update');
Route::post('/cart/remove', [CartController::class, 'remove'])->name('cart.remove');
Route::post('/cart/clear', [CartController::class, 'clear'])->name('cart.clear');

// ========================================
// 3. PROTECTED ROUTES (Wajib Login)
// ========================================
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', function () {
        /** @var User $user */
        $user = Auth::user();

        if ($user->isAdministrator()) {
            return redirect()->route('admin.dashboard');
        }

        return app(BuyerDashboardController::class)->index();
    })->name('dashboard');

    // DashboardsBuyer
    Route::get('/buyer/transactions', [BuyerDashboardController::class, 'transactions'])
        ->middleware('role:buyer')
        ->name('buyer.transactions');
    Route::get('/buyer/certificates/{order}', [BuyerDashboardController::class, 'certificate'])
        ->middleware('role:buyer')
        ->name('buyer.certificates.show');
    Route::get('/buyer/certificates/{order}/pdf', [BuyerDashboardController::class, 'downloadCertificate'])
        ->middleware('role:buyer')
        ->name('buyer.certificates.download');

    // Simpan Perhitungan
    Route::post('/calculator/store', [CalculatorController::class, 'store'])->middleware('role:buyer');
    Route::delete('/calculator/clear', [CalculatorController::class, 'clear'])->middleware('role:buyer')->name('calculator.clear');

    // Preferensi kriteria rekomendasi SAW (khusus buyer)
    Route::post('/recommendation/preferences', [ProjectPreferenceController::class, 'update'])
        ->middleware('role:buyer')
        ->name('recommendation.preferences.update');
    // Order (khusus buyer)
    Route::middleware('role:buyer')->group(function () {
        Route::post('/orders/store', [OrderController::class, 'store'])->middleware('buyer.verified')->name('orders.store');
        Route::post('/orders/confirm', [OrderController::class, 'confirm'])->middleware('buyer.verified')->name('orders.confirm');
        Route::post('/orders/checkout/confirm', [OrderController::class, 'confirm'])
            ->middleware('buyer.verified')
            ->name('orders.checkout.confirm.submit');

        Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/checkout/confirm', [OrderController::class, 'checkoutConfirm'])
            ->middleware('buyer.verified')
            ->name('orders.checkout.confirm');
        Route::get('/orders/success/multi', [OrderController::class, 'successMulti'])
            ->name('orders.success.multi');

        // Midtrans callback routes (redirect dari payment popup)
        Route::get('/orders/midtrans/finish', [OrderController::class, 'midtransFinish'])
            ->name('orders.midtrans.finish');
        Route::get('/orders/midtrans/error', [OrderController::class, 'midtransError'])
            ->name('orders.midtrans.error');
        Route::get('/orders/midtrans/pending', [OrderController::class, 'midtransPending'])
            ->name('orders.midtrans.pending');

        Route::get('/orders/{id}/success', [OrderController::class, 'success'])->name('orders.success');
        Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
    });

});

Route::middleware(['auth', 'role:admin,auditor,super_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])
            ->middleware('permission:admin.dashboard')
            ->name('dashboard');

        Route::middleware('permission:users.verify')->group(function () {
            Route::get('/users', [UserVerificationController::class, 'index'])->name('users.index');
            Route::get('/users/{user}', [UserVerificationController::class, 'show'])->name('users.show');
            Route::patch('/users/{user}/status', [UserVerificationController::class, 'updateStatus'])
                ->name('users.status');
        });

        Route::patch('/documents/{document}', [UserVerificationController::class, 'updateDocument'])
            ->middleware('permission:documents.verify')
            ->name('documents.update');

        // Akses per jenis dokumen (akun vs proyek) diperiksa lagi di controller.
        Route::middleware('permission:documents.verify|users.verify|projects.verify')->group(function () {
            Route::get('/documents/{document}/download', [UserVerificationController::class, 'download'])
                ->name('documents.download');
            Route::get('/documents/{document}/preview', [UserVerificationController::class, 'preview'])
                ->name('documents.preview');
        });

        Route::middleware('permission:projects.verify')->group(function () {
            Route::get('/projects', [ProjectVerificationController::class, 'index'])->name('projects.index');
            Route::middleware('role:admin,super_admin')->group(function () {
                Route::get('/projects/create', [ProjectManagementController::class, 'create'])->name('projects.create');
                Route::post('/projects', [ProjectManagementController::class, 'store'])->name('projects.store');
                Route::get('/projects/{project}/edit', [ProjectManagementController::class, 'edit'])->name('projects.edit');
                Route::put('/projects/{project}', [ProjectManagementController::class, 'update'])->name('projects.manage.update');
                Route::delete('/projects/{project}', [ProjectManagementController::class, 'destroy'])->name('projects.destroy');
            });
            Route::get('/projects/{project}', [ProjectVerificationController::class, 'show'])->name('projects.show');
            // Auditor memutuskan proyek boleh tayang; admin tidak menyetujui proyeknya sendiri.
            Route::patch('/projects/{project}', [ProjectVerificationController::class, 'update'])
                ->middleware('role:auditor,super_admin')
                ->name('projects.update');
        });

        // Read-only: status pembayaran dari Midtrans, sertifikat terbit otomatis oleh sistem.
        Route::get('/transactions', [TransactionManagementController::class, 'index'])
            ->middleware('permission:transactions.view')
            ->name('transactions.index');

        Route::middleware(['role:admin,super_admin', 'permission:admins.manage'])->group(function () {
            Route::get('/administrators', [AdminManagementController::class, 'index'])
                ->name('admins.index');
            Route::post('/administrators', [AdminManagementController::class, 'store'])
                ->name('admins.store');
            Route::patch('/administrators/{admin}', [AdminManagementController::class, 'update'])
                ->name('admins.update');
            Route::patch('/administrators/{admin}/status', [AdminManagementController::class, 'updateStatus'])
                ->name('admins.status');
            Route::patch('/administrators/{admin}/password', [AdminManagementController::class, 'updatePassword'])
                ->name('admins.password');
            Route::get('/administrators/{admin}/login-logs', [AdminManagementController::class, 'loginLogs'])
                ->name('admins.login-logs');
            Route::delete('/administrators/{admin}', [AdminManagementController::class, 'destroy'])
                ->name('admins.destroy');
        });

        Route::middleware(['role:super_admin', 'permission:permissions.manage'])->group(function () {
            Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
            Route::put('/roles/{role}/permissions', [RolePermissionController::class, 'update'])
                ->name('roles.update');
        });

        Route::middleware('permission:audit.view')->group(function () {
            Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit.index');
            Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit.export');
        });
    });

Route::post('/chatbot/send', [ChatbotController::class, 'send'])
    ->name('chatbot.send')
    ->middleware('throttle:30,1');

// ========================================
// 4. MIDTRANS WEBHOOK (tanpa auth — harus public)
// ========================================
// Daftarkan URL ini di: Midtrans Dashboard → Settings → Payment → Notification URL
// Contoh: https://yourdomain.com/orders/midtrans/notification
Route::post('/orders/midtrans/notification', [OrderController::class, 'midtransNotification'])
    ->name('orders.midtrans.notification');
