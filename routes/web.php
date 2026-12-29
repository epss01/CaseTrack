<?php

use App\Http\Controllers\AlertController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BackupStatusController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\CaseImportController;
use App\Http\Controllers\CaseTimelineController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\RegistrationApprovalController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserAccountController;
use App\Http\Controllers\WorkloadController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Username-only auth (no email column): email reset, verification, and unused password-confirm routes stay disabled.
Auth::routes(['reset' => false, 'verify' => false, 'confirm' => false]);

Route::get('/home', [HomeController::class, 'index'])->name('home');

Route::middleware('auth')->group(function () {
    Route::get('/password/change', [PasswordController::class, 'edit'])->name('password.change.edit');
    Route::put('/password/change', [PasswordController::class, 'update'])
        ->middleware('throttle:5,1')
        ->name('password.change.update');
});

// Must register before Route::resource('cases', ...) so cases/{case} does not swallow cases/import.
Route::middleware(['auth', 'role:Investigator,Supervisor'])->prefix('cases')->name('cases.')->group(function () {
    Route::get('import', [CaseImportController::class, 'create'])->name('import.create');
    Route::post('import/preview', [CaseImportController::class, 'preview'])->name('import.preview');
    Route::post('import', [CaseImportController::class, 'store'])->name('import.store');
});

Route::middleware(['auth', 'role:Investigator,Supervisor'])->group(function () {
    Route::put('cases/{case}/closure', [CaseController::class, 'changeClosure'])
        ->name('cases.closure.update');
    Route::resource('cases', CaseController::class)
        ->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy'])
        ->withTrashed(['destroy']);

    Route::get('cases/{case}/delete', [CaseController::class, 'confirmDelete'])
        ->name('cases.confirm-delete');
    Route::get('cases/{case}/reassign', [CaseController::class, 'reassignForm'])
        ->name('cases.reassign.edit');
    Route::put('cases/{case}/reassign', [CaseController::class, 'reassign'])
        ->name('cases.reassign.update');

    Route::get('cases/{case}/timeline/edit', [CaseTimelineController::class, 'edit'])
        ->name('cases.timeline.edit');
    Route::put('cases/{case}/timeline', [CaseTimelineController::class, 'update'])
        ->name('cases.timeline.update');

    Route::get('alerts', [AlertController::class, 'index'])->name('alerts.index');

    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('reports/export/chr-excel', [ReportController::class, 'exportExcel'])->name('reports.export-excel');
    Route::get('reports/analytics', [AnalyticsController::class, 'index'])->name('reports.analytics');
    Route::get('reports/analytics/case-profiles', [AnalyticsController::class, 'caseProfiles'])
        ->name('reports.case-profiles');
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');

    Route::get('reports/cases/{case}', [ReportController::class, 'show'])->name('reports.show');
});

Route::middleware(['auth', 'role:Supervisor'])->group(function () {
    Route::get('workload', [WorkloadController::class, 'index'])->name('workload.index');
    Route::put('workload/{investigator}', [WorkloadController::class, 'update'])
        ->name('workload.update');
});

Route::middleware(['auth', 'role:Admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('backup-status', BackupStatusController::class)->name('backup-status');
    Route::get('registrations', [RegistrationApprovalController::class, 'index'])->name('registrations.index');
    Route::put('registrations/{user}/approve', [RegistrationApprovalController::class, 'approve'])->name('registrations.approve');
    Route::put('registrations/{user}/reject', [RegistrationApprovalController::class, 'reject'])->name('registrations.reject');

    Route::get('users', [UserAccountController::class, 'index'])->name('users.index');
    Route::put('users/{user}/active', [UserAccountController::class, 'updateActive'])->name('users.active');
    Route::put('users/{user}/role', [UserAccountController::class, 'updateRole'])->name('users.role');
    Route::put('users/{user}/password', [UserAccountController::class, 'updatePassword'])->name('users.password');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
});
