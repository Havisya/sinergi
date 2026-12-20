<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\KaryawanController;
use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\ScheduleShiftController;
use App\Http\Controllers\LeaveController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\OvertimeController;
use App\Http\Controllers\KunjunganDinasController;
use App\Http\Controllers\AttendanceRequestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AdminProfileController;
use App\Http\Controllers\Api\AuditLogController;
use App\Http\Controllers\Api\CompanySettingController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\PasswordOtpController;
use App\Http\Controllers\Api\PasswordResetController;

/*
|--------------------------------------------------------------------------
| RUTE PUBLIK (TANPA LOGIN)
|--------------------------------------------------------------------------
*/
Route::get('test-json', function () {
    return response()->json(['status' => 'success', 'message' => 'API is working']);
});

Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('api.login.post');
Route::get('/login', function () {
    return response()->json(['status' => 'error', 'message' => 'Unauthenticated.'], 401);
})->name('login');

Route::post('forgot-password/send-link', [PasswordResetController::class, 'sendResetLink']);
Route::post('forgot-password/reset', [PasswordResetController::class, 'reset']);

// Lupa password di aplikasi mobile (kode OTP lewat email)
Route::post('password-otp/request', [PasswordOtpController::class, 'send'])->middleware('throttle:password-otp-request');
Route::middleware('throttle:password-otp-check')->group(function () {
    Route::post('password-otp/verify', [PasswordOtpController::class, 'verify']);
    Route::post('password-otp/reset', [PasswordOtpController::class, 'reset']);
});

// Fallback API
Route::get('/', function () {
    return response()->json(['status' => 'success', 'message' => 'API is working']);
});


/*
|--------------------------------------------------------------------------
| 🔐 RUTE TERLINDUNGI (WAJIB LOGIN DENGAN SANCTUM)
|--------------------------------------------------------------------------
*/
Route::middleware('auth:sanctum')->group(function () {

    // =====================================================================
    // RUTE UJI COBA SEMENTARA (DEBUGGING RBAC)
    // =====================================================================
    Route::get('/tes-rbac-admin', function (Request $request) {
        return response()->json([
            'status' => 'success',
            'pesan' => 'Anda berhasil masuk ke area Admin!',
            'role_anda' => $request->user()->role
        ]);
    })->middleware('role:admin');
    // =====================================================================

    // =====================================================================
    // 1. SEMUA ROLE BISA AKSES (Pekerja, Pengawas Fungsi, Manajer, Admin)
    // =====================================================================
    Route::post('/logout', [LoginController::class, 'logout']);
    Route::get('/me', [LoginController::class, 'me']);
    Route::post('clockin', [AbsensiController::class, 'clockIn']);
    Route::post('clockout', [AbsensiController::class, 'clockOut']);
    Route::get('attendance/today', [AbsensiController::class, 'today']);
    Route::get('attendance/history', [AbsensiController::class, 'myHistory']);
    Route::get('attendance/{id}/photo/{type}', [AbsensiController::class, 'evidencePhoto'])
        ->whereNumber('id')->whereIn('type', ['in', 'out']);
    Route::middleware('role:pekerja,pengawas,manager')->group(function () {
        Route::post('attendance/check-in', [AbsensiController::class, 'checkIn']);
        Route::post('attendance/check-out', [AbsensiController::class, 'checkOut']);
    });
    // Sama dengan role yang boleh mengirim pengajuan (lihat approval-requests).
    Route::middleware('role:pekerja,pengawas,admin,super admin')->group(function () {
        Route::get('leave-requests', [AttendanceRequestController::class, 'mine']);
        Route::get('leave-requests/{id}', [AttendanceRequestController::class, 'showMine'])->whereNumber('id');
    });
    Route::get('leave-requests/{id}/attachment', [AttendanceRequestController::class, 'attachment'])->whereNumber('id');
    Route::get('dashboard/summary', [DashboardController::class, 'mySummary']);
    // Koreksi langsung mengubah jam absen, jadi hanya untuk akun admin.
    Route::post('absensi/koreksi', [AbsensiController::class, 'ajukanKoreksi'])
        ->middleware('role:admin,super admin,hr admin,lokasi admin');
    Route::get('absensi/roster-statuses', [AbsensiController::class, 'getRosterStatuses']);
    Route::post('/support/submit-ticket', [SupportController::class, 'submitTicket']);
    Route::get('/dashboard/stats', [DashboardController::class, 'getDashboardStats']);
    Route::get('/absensi/active-shifts', [AbsensiController::class, 'getActiveShifts']);

    // Data Karyawan (Hanya untuk list nama)
    Route::get('karyawan/names-list', [KaryawanController::class, 'getNamesList']);

    // =====================================================================
    // 2. PEKERJA, PENGAWAS FUNGSI, ADMIN (Pengajuan Cuti/Izin)
    // =====================================================================
    Route::middleware(['role:pekerja,pengawas,admin,super admin'])->group(function () {
        Route::resource('absensi/approval-requests', AttendanceRequestController::class)->except(['show']);
    });

    // =====================================================================
    // 3. PENGAWAS FUNGSI, MANAJER, ADMIN (Approval / Validasi)
    // =====================================================================
    Route::middleware(['role:pengawas,manager,admin,super admin'])->group(function () {
        Route::post('absensi/approve/{id}', [AttendanceRequestController::class, 'approve']);
        Route::post('absensi/reject/{id}', [AttendanceRequestController::class, 'reject']);
        Route::get('absensi/history', [AttendanceRequestController::class, 'indexHistory']);
    });

    // =====================================================================
    // 4. ADMIN AREA (Hanya Admin / Super Admin)
    // =====================================================================
    Route::middleware(['role:admin,super admin'])->group(function () {
        // Master Data
        Route::apiResource('karyawan', KaryawanController::class);
        Route::apiResource('schedules', ScheduleController::class);
        Route::post('schedules/daily-update', [ScheduleController::class, 'updateDailyShift']);
        Route::post('/schedules/bulk-import', [ScheduleController::class, 'bulkImport']);
        Route::apiResource('overtimes', OvertimeController::class);
        Route::apiResource('kunjungan-dinas', KunjunganDinasController::class);

        // Konfigurasi Shift
        Route::prefix('shifts')->group(function () {
            Route::get('schedules', [ScheduleShiftController::class, 'index']);
            Route::post('schedules', [ScheduleShiftController::class, 'storeOrUpdate']);
            Route::delete('schedules/{id}', [ScheduleShiftController::class, 'destroy']);
        });

        // Absensi Admin & Report
        Route::prefix('absensi')->group(function () {
            Route::get('/', [AbsensiController::class, 'index']);
            Route::get('/fingerprint-logs', [AbsensiController::class, 'getFingerprintLogs']);
            Route::prefix('reports')->group(function () {
                Route::get('recap', [AbsensiController::class, 'recapReport']);
                Route::get('daily-matrix', [AbsensiController::class, 'dailyMatrixReport']);
                Route::get('export-excel', [AbsensiController::class, 'exportExcel']);
                Route::get('export-daily-matrix', [AbsensiController::class, 'exportDailyMatrix']);
            });
        });

        // Cuti & Izin
        Route::prefix('leave')->group(function () {
            Route::get('quotas', [LeaveController::class, 'indexQuotas']);
            Route::post('quotas', [LeaveController::class, 'storeOrUpdateQuota']);
            Route::delete('quotas/{nopek}', [LeaveController::class, 'destroyQuota']);
            Route::get('permits', [LeaveController::class, 'indexPermits']);
            Route::post('permits', [LeaveController::class, 'storeOrUpdatePermit']);
            Route::delete('permits/{nopek}', [LeaveController::class, 'destroyPermit']);
        });

        // Setting & Audit
        Route::prefix('settings')->group(function () {
            Route::get('company', [CompanySettingController::class, 'index']);
            Route::put('company', [CompanySettingController::class, 'update']);
            Route::get('admins', [AdminController::class, 'index']);
            Route::get('locations', [LocationController::class, 'index']);
            Route::resource('admins', AdminController::class)->only(['store', 'update', 'destroy']);
            Route::resource('locations', LocationController::class)->only(['store', 'update', 'destroy']);
        });

        Route::prefix('audit-logs')->group(function () {
            Route::get('/', [AuditLogController::class, 'index']);
            Route::get('/categories', [AuditLogController::class, 'getCategories']);
        });

        // Admin Profile
        Route::prefix('admin')->group(function () {
            Route::get('/debug-auth-check', function (Request $request) {
                return response()->json(['message' => 'Autentikasi Berhasil.', 'user' => $request->user()]);
            });
            Route::get('/profile', [AdminProfileController::class, 'getProfile']);
            Route::post('/broadcast', [AdminProfileController::class, 'broadcastMessage']);
        });
    });
});
