<?php

use Illuminate\Support\Facades\Route;
use Plugin\RealNameVerify\Controllers\VerificationController;

// Xboard automatically wraps this file in `web`, without an additional URL prefix.
Route::get('/real-name-verify', [VerificationController::class, 'page'])->name('real_name_verify.page');
Route::get('/real-name-verify/guard.js', [VerificationController::class, 'guardScript'])->name('real_name_verify.guard_script');
Route::get('/real-name-verify/guard.css', [VerificationController::class, 'guardStyle'])->name('real_name_verify.guard_style');
