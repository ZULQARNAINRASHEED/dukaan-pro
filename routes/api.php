<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\StockMovementController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PurchaseController;
use App\Http\Controllers\Api\AuthController;


// =========================
// PUBLIC ROUTES
// =========================

Route::post('/register', [AuthController::class, 'register']);

Route::post('/login', [AuthController::class, 'login']);


// =========================
// PROTECTED ROUTES
// =========================

Route::middleware('auth:sanctum')->group(function () {

    // =========================
    // AUTHENTICATION
    // =========================

    Route::get('/me', [AuthController::class, 'me']);

    Route::post('/logout', [AuthController::class, 'logout']);


    // =========================
    // PROFILE / SETTINGS
    // =========================

    Route::put('/profile', [
        AuthController::class,
        'updateProfile'
    ]);

    Route::put('/profile/password', [
        AuthController::class,
        'changePassword'
    ]);


    // =========================
    // CATEGORIES
    // =========================

    Route::apiResource(
        'categories',
        CategoryController::class
    );


    // =========================
    // PRODUCTS
    // =========================

    Route::apiResource(
        'products',
        ProductController::class
    );


    // =========================
    // STOCK
    // =========================

    Route::apiResource(
        'stock-movements',
        StockMovementController::class
    );


    // =========================
    // SALES
    // =========================

    Route::apiResource(
        'sales',
        SaleController::class
    );


    // =========================
    // PURCHASES
    // =========================

    Route::apiResource(
        'purchases',
        PurchaseController::class
    );


    // =========================
    // DASHBOARD
    // =========================

    Route::get(
        '/dashboard',
        [DashboardController::class, 'index']
    );
});