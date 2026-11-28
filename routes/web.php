<?php

use App\Http\Controllers\FileUploadController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Carga y consulta de CSV (solo usuarios autenticados; cada uno ve únicamente los suyos).
Route::middleware('auth')->prefix('upload')->group(function () {
    Route::get('/', [FileUploadController::class, 'index'])->name('upload.form');
    Route::post('/', [FileUploadController::class, 'upload'])->name('upload.csv');
    Route::get('/{upload}', [FileUploadController::class, 'show'])->name('upload.show');
    Route::get('/{upload}/download', [FileUploadController::class, 'download'])->name('upload.download');
    Route::delete('/{upload}', [FileUploadController::class, 'destroy'])->name('upload.destroy');
});

require __DIR__.'/auth.php';
