<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\MonthlyPoolController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {

    // Auth Profile & Session
    Route::prefix('auth')->group(function () {
        Route::get('user', [AuthController::class, 'user']);
        Route::post('logout', [AuthController::class, 'logout']);
    });

    // Dashboard Overview
    Route::get('dashboard', [DashboardController::class, 'index']);

    // Flat Member Management
    Route::get('members', [MemberController::class, 'index']);
    Route::post('members', [MemberController::class, 'store']);
    Route::get('members/{id}', [MemberController::class, 'show']);
    Route::post('members/{id}', [MemberController::class, 'update']);
    Route::delete('members/{id}', [MemberController::class, 'destroy']);
    Route::patch('members/{id}/toggle-status', [MemberController::class, 'toggleStatus']);

    // Monthly Pool & Advance Fund
    Route::prefix('monthly-pools')->group(function () {
        Route::get('/', [MonthlyPoolController::class, 'index']);
        Route::post('/', [MonthlyPoolController::class, 'store']);
        Route::get('{id}', [MonthlyPoolController::class, 'show']);
        Route::put('{id}', [MonthlyPoolController::class, 'update']);
        Route::delete('{id}', [MonthlyPoolController::class, 'destroy']);
        Route::post('contributions/{contributionId}/payment', [MonthlyPoolController::class, 'recordPayment']);
        Route::get('contributions/{contributionId}/whatsapp-reminder', [MonthlyPoolController::class, 'whatsappReminder']);
    });
});
