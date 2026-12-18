<?php

use Illuminate\Support\Facades\Route;
use Plugin\SubscriptionPage\Controllers\ClientManifest;

Route::get('/subscription-page/clients.webmanifest', [ClientManifest::class, 'show']);
