<?php

use App\Http\Controllers\Api\Admin\WebhookDeliveryController as AdminWebhookDeliveryController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\WebhookDeliveryController;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

/*
| All routes here are prefixed with /api and are stateless (Bearer tokens).
| Future modules (chatbot, academics, finance) get their own route groups.
*/

Route::prefix('auth')->group(function () {
    Route::post('register', [AuthController::class, 'register'])
        ->middleware('throttle:auth-register')
        ->name('auth.register');

    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:auth-login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
    });
});

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::get('webhook-deliveries', [WebhookDeliveryController::class, 'index'])
        ->name('webhook-deliveries.index');

    Route::prefix('admin')->middleware(EnsureUserIsAdmin::class)->group(function () {
        Route::get('webhook-deliveries', [AdminWebhookDeliveryController::class, 'index'])
            ->name('admin.webhook-deliveries.index');
    });

    // Phase 2+: Route::prefix('chatbot')->group(...), Route::prefix('fees')->group(...)
});
