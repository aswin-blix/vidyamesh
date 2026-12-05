<?php

use App\Platform\Access\Http\Controllers\MemberController;
use App\Platform\Access\Http\Controllers\PermissionController;
use App\Platform\Access\Http\Controllers\RoleController;
use App\Platform\Access\Models\Role;
use App\Platform\Audit\Http\Controllers\AuditLogController;
use App\Platform\Files\Http\Controllers\FileController;
use App\Platform\Identity\Http\Controllers\DeviceController;
use App\Platform\Identity\Http\Controllers\LoginController;
use App\Platform\Identity\Http\Controllers\MeController;
use App\Platform\Identity\Http\Controllers\PasswordController;
use App\Platform\Identity\Http\Controllers\TwoFactorController;
use App\Platform\Sequences\Http\Controllers\NumberSeriesController;
use App\Platform\System\Http\Controllers\HealthController;
use App\Platform\Tenancy\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
| Every route here is served under /api/v1.
| Module routes are loaded from app/Modules/<Module>/routes.php as modules are built.
|
| Middleware:
|   tenant           the workspace comes from the request host
|   auth:sanctum     a session cookie (web) or a token (mobile app)
|   member           the person must belong to this workspace; sets the tenant context
|   member:personal  also works on the app's address before a school is chosen
|   member:setup     also works on the console before two-step sign-in is set up
*/

// Belongs to no tenant: answered on every host.
Route::get('/health', HealthController::class)->name('health');

Route::middleware('tenant')->group(function () {
    Route::get('/workspace', WorkspaceController::class)->name('workspace');

    // Signing in and managing one's own account work even when the workspace is read-only.
    Route::group(['prefix' => 'auth', 'allow_when_read_only' => true], function () {
        Route::middleware('throttle:sign-in')->group(function () {
            Route::post('/login', [LoginController::class, 'password'])->name('auth.login');
            Route::post('/otp/request', [LoginController::class, 'requestCode'])->name('auth.otp.request');
            Route::post('/otp/verify', [LoginController::class, 'verifyCode'])->name('auth.otp.verify');
            Route::post('/two-factor', [LoginController::class, 'twoFactor'])->name('auth.two-factor');
            Route::post('/handoff/redeem', [MeController::class, 'redeem'])->name('auth.handoff.redeem');
            Route::post('/password/forgot', [PasswordController::class, 'forgot'])->name('auth.password.forgot');
            Route::post('/password/reset', [PasswordController::class, 'reset'])->name('auth.password.reset');
        });

        Route::middleware(['auth:sanctum', 'member:personal,setup'])->group(function () {
            Route::post('/logout', [LoginController::class, 'logout'])->name('auth.logout');
            Route::post('/handoff', [MeController::class, 'handoff'])->name('auth.handoff');
            Route::put('/locale', [MeController::class, 'updateLocale'])->name('auth.locale');
            Route::put('/password', [PasswordController::class, 'change'])->name('auth.password.change');
            Route::get('/devices', [DeviceController::class, 'index'])->name('auth.devices');
            Route::delete('/devices/others', [DeviceController::class, 'destroyOthers'])->name('auth.devices.others');
            Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('auth.devices.destroy');
            Route::post('/2fa/enable', [TwoFactorController::class, 'enable'])->name('auth.2fa.enable');
            Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('auth.2fa.confirm');
            Route::post('/2fa/disable', [TwoFactorController::class, 'disable'])->name('auth.2fa.disable');
            Route::post('/2fa/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('auth.2fa.recovery-codes');
        });

        Route::middleware(['auth:sanctum', 'member'])->group(function () {
            Route::post('/switch', [MeController::class, 'switch'])->name('auth.switch');
        });
    });

    Route::middleware(['auth:sanctum', 'member:personal,setup'])->get('/me', [MeController::class, 'show'])->name('me');

    // Roles and who holds them (school and organization addresses).
    Route::middleware(['auth:sanctum', 'member'])->prefix('access')->name('access.')->group(function () {
        Route::get('/permissions', [PermissionController::class, 'index'])->middleware('can:access.role.view')->name('permissions');
        Route::get('/roles', [RoleController::class, 'index'])->can('viewAny', Role::class)->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->can('create', Role::class)->name('roles.store');
        Route::get('/roles/{role}', [RoleController::class, 'show'])->can('view', 'role')->name('roles.show');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->can('update', 'role')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->can('delete', 'role')->name('roles.destroy');
        Route::get('/members', [MemberController::class, 'index'])->middleware('can:access.role.view')->name('members.index');
        Route::put('/members/{membership}/roles', [MemberController::class, 'updateRoles'])->middleware('can:access.role.manage')->name('members.roles');
    });

    // The audit log of this school, organization, or the platform.
    Route::middleware(['auth:sanctum', 'member', 'can:audit.log.view'])->prefix('audit-logs')->name('audit.')->group(function () {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        Route::get('/people', [AuditLogController::class, 'people'])->name('people');
    });

    // Number series of this school: admission, receipt, TC numbers and the rest.
    Route::middleware(['auth:sanctum', 'member'])->prefix('number-series')->name('sequences.')->group(function () {
        Route::get('/', [NumberSeriesController::class, 'index'])->middleware('can:sequences.series.view')->name('index');
        Route::put('/{key}', [NumberSeriesController::class, 'update'])->middleware('can:sequences.series.edit')->name('update');
        Route::put('/{key}/periods/{period}', [NumberSeriesController::class, 'advance'])->middleware('can:sequences.series.edit')->name('advance');
    });

    // Files. Who may upload is set by each file category; who may read, by the record the file belongs to.
    Route::middleware(['auth:sanctum', 'member', 'throttle:uploads'])->prefix('files')->name('files.')->group(function () {
        Route::post('/', [FileController::class, 'store'])->name('store');
        Route::post('/{file}/confirm', [FileController::class, 'confirm'])->name('confirm');
        Route::get('/{file}', [FileController::class, 'show'])->name('show');
        Route::get('/{file}/download', [FileController::class, 'download'])->name('download');
    });
});
