<?php
// routes/api.php

use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\RefundController;
use App\Http\Controllers\InstructorEarningController;
use App\Http\Controllers\PayoutController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {

    // Subscriptions
    Route::get('/subscriptions', [SubscriptionController::class, 'index']);
    Route::post('/subscriptions', [SubscriptionController::class, 'store']);
    Route::get('/subscriptions/{subscription}', [SubscriptionController::class, 'show']);

    // Refunds
    Route::post('/subscriptions/{subscription}/refund', [RefundController::class, 'process']);

    // Earnings
    Route::get('/earnings', [InstructorEarningController::class, 'index']);
    Route::get('/earnings/instructor/{instructor}', [InstructorEarningController::class, 'show']);

    // Payouts
    Route::get('/payouts', [PayoutController::class, 'index']);
    Route::get('/payouts/{payout}', [PayoutController::class, 'show']);
    Route::post('/payouts/trigger', [PayoutController::class, 'triggerManual']);
});