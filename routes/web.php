<?php

use App\Http\Controllers\EpisodeBackgroundController;
use App\Http\Controllers\EpisodeController;
use App\Http\Controllers\EpisodePreviewController;
use App\Http\Controllers\EpisodeUploadController;
use App\Http\Controllers\RenderController;
use App\Http\Controllers\RenderDownloadController;
use App\Http\Controllers\SeriesController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');

    Route::resource('series', SeriesController::class);
    Route::post('series/{series}/episodes', [EpisodeController::class, 'store'])->name('episodes.store');
    Route::post('series/{series}/episodes/upload', EpisodeUploadController::class)->name('episodes.upload');
    Route::get('episodes/{episode}/edit', [EpisodeController::class, 'edit'])->name('episodes.edit');
    Route::patch('episodes/{episode}', [EpisodeController::class, 'update'])->name('episodes.update');
    Route::get('episodes/{episode}/background', [EpisodeBackgroundController::class, 'show'])->name('episodes.background');
    Route::get('episodes/{episode}/preview', [EpisodePreviewController::class, 'show'])->name('episodes.preview');
    Route::delete('episodes/{episode}', [EpisodeController::class, 'destroy'])->name('episodes.destroy');
    Route::post('series/{series}/renders', [RenderController::class, 'store'])->name('series.renders.store');
    Route::get('series/{series}/renders/status', [RenderController::class, 'status'])->name('series.renders.status');
    Route::get('series/{series}/renders/download', [RenderDownloadController::class, 'series'])->name('series.renders.download');
    Route::get('renders/{render}/download', [RenderDownloadController::class, 'show'])->name('renders.download');
});

require __DIR__.'/settings.php';
