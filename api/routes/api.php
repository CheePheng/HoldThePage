<?php

use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DeskController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

// Digits, and no more than an integer has room for.
Route::pattern('page', '[0-9]{1,15}');

Route::post('login', [SessionController::class, 'store'])->middleware('throttle:10,1');

// The names can't be guessed and never change, so pictures need no login and may be kept for ever.
Route::get('photos/{file}', PhotoController::class)->where('file', '[a-z0-9-]+\.(?:jpg|png|webp)');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('logout', [SessionController::class, 'destroy']);

    Route::get('desk', [DeskController::class, 'show']);
    Route::post('desk/start', [DeskController::class, 'start']);

    Route::get('pages', [PageController::class, 'index']);
    Route::get('pages/{page}', [PageController::class, 'show']);
    Route::get('pages/{page}/preview', [PageController::class, 'preview']);

    Route::post('pages/{page}/corrections', [DecisionController::class, 'correct']);
    Route::put('pages/{page}/copy', [DecisionController::class, 'rewrite']);
    Route::put('pages/{page}/facts', [DecisionController::class, 'fillIn']);
    Route::post('pages/{page}/another-draft', [DecisionController::class, 'sendBack']);
    Route::post('pages/{page}/approval', [DecisionController::class, 'approve']);
});
