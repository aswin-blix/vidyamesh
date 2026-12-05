<?php

use App\Platform\Identity\Http\Controllers\DeviceController;
use App\Platform\Identity\Http\Controllers\LoginController;
use App\Platform\Identity\Http\Controllers\MeController;
use App\Platform\Identity\Http\Controllers\PasswordController;
use App\Platform\Identity\Http\Controllers\TwoFactorController;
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
});
