<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PlaylistController;
use App\Http\Controllers\PlaylistImportController;
use App\Http\Controllers\QueueController;
use App\Http\Controllers\WorkerController;
use App\Http\Controllers\YouTubeAuthenticationController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app');
Route::get('/api/dashboard', DashboardController::class);
Route::get('/api/worker/status', [WorkerController::class, 'status']);
Route::get('/api/youtube-auth/status', YouTubeAuthenticationController::class);
Route::post('/api/worker/start', [WorkerController::class, 'start']);
Route::post('/api/imports/preview', PlaylistImportController::class);
Route::post('/api/imports', [PlaylistImportController::class, 'store']);
Route::post('/api/playlists/{playlist}/sync', [PlaylistController::class, 'sync']);
Route::post('/api/playlists/{playlist}/retry-failed', [PlaylistController::class, 'retryFailed']);
Route::get('/api/playlists/{playlist}', [PlaylistController::class, 'show']);
Route::get('/api/playlists/{playlist}/m3u8', [PlaylistController::class, 'm3u8']);
Route::post('/api/downloads/{download}/retry', [QueueController::class, 'retry']);
Route::post('/api/queue/retry-failed', [QueueController::class, 'retryAllFailed']);
Route::post('/api/downloads/{download}/cancel', [QueueController::class, 'cancel']);
Route::post('/api/queue/cancel-remaining', [QueueController::class, 'cancelRemaining']);
