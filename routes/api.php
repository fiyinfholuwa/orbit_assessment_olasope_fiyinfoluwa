<?php

use App\Http\Controllers\AnomalyController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ReconciliationController;
use App\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

Route::middleware([ 'check.token', 'audit'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/my/profile', [AuthController::class, 'me']);
    
    // Transaction routes
    Route::post('/create/transaction', [TransactionController::class, 'store']);
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/transactions/{id}', [TransactionController::class, 'show']);
    Route::get('/balance', [TransactionController::class, 'balance']);
    Route::get('/transactions/summary/daily', [TransactionController::class, 'summary']);
    
    // Anomaly routes
    Route::get('/anomalies', [AnomalyController::class, 'index']);
    Route::post('/anomalies/check', [AnomalyController::class, 'check']);
    Route::put('/anomalies/{id}/resolve', [AnomalyController::class, 'resolve']);
    
    // Reconciliation routes (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::get('/reconciliation/summary', [ReconciliationController::class, 'summary']);
        Route::get('/reconciliation/summary/{batchId}', [ReconciliationController::class, 'summary']);
        Route::get('/reconciliation/records', [ReconciliationController::class, 'records']);
    });
});