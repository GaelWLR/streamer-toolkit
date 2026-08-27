<?php

use App\Http\Controllers\SeriesController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::resource('series', SeriesController::class);
});

require __DIR__.'/settings.php';
