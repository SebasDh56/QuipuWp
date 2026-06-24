<?php

declare(strict_types=1);

use App\Http\Controllers\WebhookController;
use App\Http\Controllers\WhatsAppController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Webhook endpoints (public, with token validation)
Route::post('/webhook/{instanceName}', [WebhookController::class, 'handle']);
Route::get('/webhook/health', [WebhookController::class, 'health']);

// WhatsApp instance management (protected by authentication)
Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('whatsapp')->group(function () {
        Route::get('/', [WhatsAppController::class, 'index']);
        Route::post('/', [WhatsAppController::class, 'store']);
        Route::get('/{id}', [WhatsAppController::class, 'show']);
        Route::delete('/{id}', [WhatsAppController::class, 'destroy']);
        Route::post('/{id}/connect', [WhatsAppController::class, 'connect']);
        Route::post('/{id}/webhook', [WhatsAppController::class, 'setWebhook']);
        Route::get('/{id}/qr', [WhatsAppController::class, 'getQrCode']);
    });
});
