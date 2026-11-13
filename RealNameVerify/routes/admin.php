<?php

use Illuminate\Support\Facades\Route;
use Plugin\RealNameVerify\Controllers\AdminController;

/*
 * Loaded by Plugin::boot() with the core admin prefix (`api/v2/{secure_path}`) so Xboard's
 * admin_crud renderer can reach it. `AdminAuth` reproduces the core Sanctum + is_admin check;
 * the standard `api` group in Xboard's kernel contains no CSRF middleware.
 */
Route::get('/plugin/real-name-verify/users/fetch', [AdminController::class, 'users'])
    ->name('real_name_verify.admin.users');
Route::post('/plugin/real-name-verify/users/save', [AdminController::class, 'saveUser'])
    ->middleware('throttle:30,1,realname_admin_save:')->name('real_name_verify.admin.users.save');
Route::get('/plugin/real-name-verify/runtime/fetch', [AdminController::class, 'runtime'])
    ->name('real_name_verify.admin.runtime');
Route::post('/plugin/real-name-verify/runtime/save', [AdminController::class, 'saveRuntime'])
    ->middleware('throttle:30,1,realname_admin_save:')->name('real_name_verify.admin.runtime.save');
