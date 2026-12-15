<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\MessageController;
use Illuminate\Support\Facades\Route;

// Public, read-only API used by the Kiribati LDS Hymns app.
// Full paths: /api/v1/catalog and /api/v1/messages
Route::prefix('v1')->group(function () {
    Route::get('catalog', CatalogController::class)->middleware('throttle:catalog');
    Route::post('messages', [MessageController::class, 'store'])->middleware('throttle:messages');
});
