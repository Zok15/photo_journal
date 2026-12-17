<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AdminSeriesModerationController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SeriesController;
use App\Http\Controllers\Api\SeriesPhotoController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\ImportKeyController;
use App\Http\Middleware\AuthenticateImport;
use Illuminate\Support\Facades\Route;

// Все API-эндпоинты проекта живут под /api/v1.
Route::prefix('v1')->group(function () {
    // Публичные маршруты авторизации (без токена).
    Route::post('auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');
    Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:5,1');
    Route::post('auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:10,1');
    Route::get('auth/verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::get('public/series', [SeriesController::class, 'publicIndex']);
    Route::get('public/series/{series}', [SeriesController::class, 'publicShow']);

    // Защищенные маршруты (требуется Bearer-токен Sanctum).
    Route::prefix('import')->middleware(AuthenticateImport::class)->group(function () {
        Route::get('folders', [ImportController::class, 'folders']);
        Route::post('series', [ImportController::class, 'store']);
        Route::get('series/{id}', [ImportController::class, 'show'])->whereNumber('id');
        Route::post('series/{id}/photos', [ImportController::class, 'photos'])->whereNumber('id');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::put('folders/order', [FolderController::class, 'reorder']);
        Route::apiResource('folders', FolderController::class)->except('show');
        Route::get('series/{series}/folders', [FolderController::class, 'membership']);
        Route::put('series/{series}/folders', [FolderController::class, 'sync']);
        Route::get('import-keys', [ImportKeyController::class, 'index']);
        Route::post('import-keys/parameters', [ImportKeyController::class, 'parameters']);
        Route::post('import-keys', [ImportKeyController::class, 'store']);
        Route::delete('import-keys/{id}', [ImportKeyController::class, 'destroy'])->whereNumber('id');

        Route::post('auth/logout', [AuthController::class, 'logout']);
        Route::post('auth/email/verification-notification', [AuthController::class, 'resendVerificationEmail'])
            ->middleware('throttle:6,1');
        Route::get('profile', [ProfileController::class, 'show']);
        Route::patch('profile', [ProfileController::class, 'update']);
        // Исторические alias для обратной совместимости.
        Route::get('auth/me', [ProfileController::class, 'show']);
        Route::patch('auth/me', [ProfileController::class, 'update']);

        Route::apiResource('series', SeriesController::class)
            ->only(['index', 'store', 'show', 'update', 'destroy']);
        Route::post('series/{series}/tags', [SeriesController::class, 'attachTags']);
        Route::delete('series/{series}/tags/{tag}', [SeriesController::class, 'detachTag']);

        Route::get('series/{series}/photos', [SeriesPhotoController::class, 'index']);
        Route::post('series/{series}/photos', [SeriesPhotoController::class, 'store']);
        Route::post('series/{series}/photos/retag', [SeriesPhotoController::class, 'retag']);
        Route::patch('series/{series}/photos/reorder', [SeriesPhotoController::class, 'reorder']);
        Route::get('series/{series}/photos/{photo}/download', [SeriesPhotoController::class, 'download']);
        Route::get('series/{series}/photos/{photo}', [SeriesPhotoController::class, 'show']);
        Route::patch('series/{series}/photos/{photo}', [SeriesPhotoController::class, 'update']);
        Route::delete('series/{series}/photos/rejected', [SeriesPhotoController::class, 'destroyRejected']);
        Route::delete('series/{series}/photos/{photo}', [SeriesPhotoController::class, 'destroy']);

        Route::get('tags', [TagController::class, 'index']);
        Route::post('tags', [TagController::class, 'store']);
        Route::get('tags/suggest', [TagController::class, 'suggest']);

        Route::prefix('admin')->group(function () {
            Route::get('series', [AdminSeriesModerationController::class, 'index']);
            Route::patch('series/{series}/photos/{photo}/moderation', [AdminSeriesModerationController::class, 'reviewPhoto'])->whereNumber('photo');
            Route::post('series/{series}/reject', [AdminSeriesModerationController::class, 'reject']);
            Route::post('series/{series}/publish', [AdminSeriesModerationController::class, 'publish']);
        });
    });
});
