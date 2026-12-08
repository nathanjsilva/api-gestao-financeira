<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MonthlyReserveController;
use App\Http\Controllers\Api\ReserveAccountController;
use App\Http\Controllers\Api\ReserveAccountEntryController;
use App\Http\Controllers\Api\TransactionController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function (): void {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
});

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::apiResource('categories', CategoryController::class);
    Route::apiResource('transactions', TransactionController::class);
    Route::apiResource('monthly-reserves', MonthlyReserveController::class)
        ->only(['index', 'store', 'destroy']);

    Route::apiResource('reserve-accounts', ReserveAccountController::class)
        ->only(['index', 'store', 'update']);
    Route::put('/reserve-account-balances', [ReserveAccountEntryController::class, 'upsertMany']);

    Route::get('/dashboard/analytics', [DashboardController::class, 'analytics']);
});
