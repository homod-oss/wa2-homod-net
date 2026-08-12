<?php

use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CsatController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\SalesWebhookController;
use App\Http\Controllers\Api\WhatsAppController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:public-api')->group(function () {
    Route::get('/availability', AvailabilityController::class);
    Route::post('/bookings', [BookingController::class, 'store']);
    Route::get('/bookings/status/{token}', [BookingController::class, 'status'])->where('token', '[A-Za-z0-9]{40,100}');
    Route::post('/csat', [CsatController::class, 'store']);
});
Route::post('/chat', ChatController::class)->middleware('throttle:chat');
Route::post('/payments/create', [PaymentController::class, 'create'])->middleware('throttle:payments');
Route::post('/payments/webhook', [PaymentController::class, 'webhook'])->middleware('throttle:payments');
Route::get('/whatsapp/webhook', [WhatsAppController::class, 'verify']);
Route::post('/whatsapp/webhook', [WhatsAppController::class, 'webhook'])->middleware('throttle:public-api');
Route::post('/whatsapp/wasender/webhook', [WhatsAppController::class, 'wasenderWebhook'])->middleware('throttle:webhooks');
Route::post('/integrations/payment/{company}/webhook', [SalesWebhookController::class, 'payment'])->middleware('throttle:webhooks');
