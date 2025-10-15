<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\BatchImportController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Public post routes
Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{id}', [PostController::class, 'show']);

// Protected routes
Route::middleware('auth:sanctum')->group(function () {
    // Auth routes
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // Post management routes
    Route::apiResource('posts', PostController::class)->except(['index', 'show']);

    // Batch management routes
    Route::prefix('batch')->group(function () {
        Route::get('/status', [BatchImportController::class, 'getStatus']);
        Route::post('/trigger-import', [BatchImportController::class, 'triggerImport']);
        Route::get('/statistics', [BatchImportController::class, 'getStatistics']);
    });
});
