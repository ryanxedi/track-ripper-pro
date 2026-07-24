<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\PlaylistImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\PlaylistController;

Route::view('/', 'app');
Route::get('/api/dashboard', DashboardController::class);
Route::post('/api/imports/preview', PlaylistImportController::class);
Route::post('/api/imports', [PlaylistImportController::class, 'store']);
Route::post('/api/playlists/{playlist}/sync', [PlaylistController::class, 'sync']);
Route::get('/api/playlists/{playlist}', [PlaylistController::class, 'show']);
Route::post('/api/downloads/{download}/retry', [QueueController::class, 'retry']);
Route::post('/api/downloads/{download}/cancel', [QueueController::class, 'cancel']);
Route::post('/api/queue/cancel-remaining', [QueueController::class, 'cancelRemaining']);
