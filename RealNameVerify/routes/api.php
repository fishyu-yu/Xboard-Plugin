<?php

use Illuminate\Support\Facades\Route;
use Plugin\RealNameVerify\Controllers\VerificationController;
use Plugin\RealNameVerify\Middleware\AdminAuth;
use Plugin\RealNameVerify\Middleware\VerificationAuth;

// Xboard supplies only `api`; neither a URL prefix nor user authentication is implicit.
Route::prefix('api/v1/real-name-verify')->group(function (): void {
    Route::post('/webhook', [VerificationController::class, 'webhook'])
        ->name('real_name_verify.webhook');
    Route::middleware([VerificationAuth::class, 'user'])->group(function (): void {
        Route::get('/status', [VerificationController::class, 'status'])
            ->middleware('throttle:60,1,realname_status:')->name('real_name_verify.status');
        Route::post('/session', [VerificationController::class, 'session'])
            ->middleware('throttle:6,1,realname_session:')->name('real_name_verify.session');
        Route::post('/refresh', [VerificationController::class, 'refresh'])
            ->middleware('throttle:6,1,realname_refresh:')->name('real_name_verify.refresh');
    });
});

/*
 * Xboard's admin SPA calls plugin CRUD endpoints under the dynamic admin secure path
 * (`/api/v2/{secure_path}/plugin/...`). Plugin route files are loaded by PluginManager for every
 * enabled plugin request, so matching the secure path as a route segment here is reliable even
 * when `admin_setting('secure_path')` is unreadable during plugin boot. `.*` also covers
 * multi-segment secure paths. AdminAuth still enforces the core Sanctum + is_admin check.
 */
Route::group([
    'middleware' => [AdminAuth::class],
    'prefix' => 'api/v2/{realNameSecurePath}',
    'where' => ['realNameSecurePath' => '.*'],
], __DIR__ . '/admin.php');

