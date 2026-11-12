<?php

use Illuminate\Support\Facades\Route;
use Plugin\RenewalBilling\Controllers\BillingController;

Route::get('/billing/invoices/{invoice}', [BillingController::class, 'invoice'])
    ->middleware('signed:relative')->name('renewal_billing.invoice');
Route::post('/billing/invoices/{invoice}', [BillingController::class, 'checkout'])
    ->middleware(['signed:relative', 'throttle:5,1'])->name('renewal_billing.checkout');
Route::get('/billing/receipts/{receipt}', [BillingController::class, 'receipt'])
    ->middleware('signed:relative')->name('renewal_billing.receipt');
