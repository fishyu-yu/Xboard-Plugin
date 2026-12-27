<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Plugin\SnellManager\AdminBundle;

Route::get(AdminBundle::ROUTE, [AdminBundle::class, 'script'])->name('snell_manager.admin_bundle');
