<?php

use App\Http\Controllers\FileUploadController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// auth.session: cada sesión guarda el hash de la contraseña con la que entró. Si la contraseña
// cambia (perfil o restablecimiento), las sesiones abiertas en otros equipos se cierran; sin esto
// seguían viendo y descargando los CSV con la clave vieja (Laravel ya invalida el «Recordarme»).
Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'auth.session', 'verified'])->name('dashboard');

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Carga y consulta de CSV (solo usuarios autenticados; cada uno ve únicamente los suyos).
Route::middleware(['auth', 'auth.session'])->prefix('upload')->group(function () {
    Route::get('/', [FileUploadController::class, 'index'])->name('upload.form');
    Route::post('/', [FileUploadController::class, 'upload'])->name('upload.csv');
    Route::get('/{upload}', [FileUploadController::class, 'show'])->name('upload.show');
    Route::get('/{upload}/download', [FileUploadController::class, 'download'])->name('upload.download');
    Route::delete('/{upload}', [FileUploadController::class, 'destroy'])->name('upload.destroy');
});

require __DIR__.'/auth.php';
