<?php

declare(strict_types=1);

use App\Http\Middleware\Admin;
use Illuminate\Support\Facades\Route;
use Plugin\SnellManager\Controllers\AdminController;

$path = admin_setting('secure_path', admin_setting('frontend_admin_path', hash('crc32b', (string) config('app.key'))));
Route::prefix('api/v2/' . trim((string) $path, '/') . '/plugin/snell-manager')
    ->middleware(Admin::class)->group(static function (): void {
        Route::get('nodes/fetch', [AdminController::class, 'nodes']);
        Route::get('nodes/shadow-tls', [AdminController::class, 'shadowTls']);
        Route::post('nodes/generate-password', [AdminController::class, 'generatePassword']);
        Route::get('groups/fetch', [AdminController::class, 'groups']);
        Route::post('nodes/save', [AdminController::class, 'save']);
        Route::post('nodes/delete', [AdminController::class, 'delete']);
    });
