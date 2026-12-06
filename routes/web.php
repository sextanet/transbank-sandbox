<?php

use Illuminate\Support\Facades\Route;
use SextaNet\TransbankSandbox\Http\Controllers\ScreenController;

Route::match(['get', 'post'], 'webpay', [ScreenController::class, 'enter'])->name('webpay');
Route::match(['get', 'post'], 'oneclick', [ScreenController::class, 'enter'])->name('oneclick');
Route::get('flow/{token}', [ScreenController::class, 'show'])->name('screen');
Route::post('flow/{token}', [ScreenController::class, 'advance'])->name('advance');
Route::post('flow/{token}/choose', [ScreenController::class, 'choose'])->name('choose');
Route::post('flow/{token}/cancel', [ScreenController::class, 'cancel'])->name('cancel');
