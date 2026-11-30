<?php

use App\Http\Controllers\Mobile\WorkerController;
use App\Http\Middleware\EnsureMobileWorker;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->group(function (): void {
    Route::post('/login', [WorkerController::class, 'login'])->middleware('throttle:20,1');

    Route::middleware(['auth:sanctum', EnsureMobileWorker::class, 'throttle:120,1'])->group(function (): void {
        Route::get('/me', [WorkerController::class, 'me']);
        Route::post('/logout', [WorkerController::class, 'logout']);
        Route::get('/lots', [WorkerController::class, 'lots']);
        Route::get('/clients', [WorkerController::class, 'clients']);
        Route::post('/clients', [WorkerController::class, 'storeClient']);
        Route::get('/reservations', [WorkerController::class, 'reservations']);
        Route::post('/reservations', [WorkerController::class, 'storeReservation']);
    });
});
