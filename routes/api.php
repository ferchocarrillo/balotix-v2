<?php

use App\Http\Controllers\Api\WompiWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/wompi', [WompiWebhookController::class, 'handle'])->name('webhooks.wompi');
