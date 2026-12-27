<?php

use App\Http\Controllers\FirmaUsuarioController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\UserAvatarController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('settings/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::delete('settings/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
    Route::get('usuarios/{user}/avatar', UserAvatarController::class)->whereNumber('user')->name('usuarios.avatar');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('mi-firma/{firma}', [FirmaUsuarioController::class, 'propia'])->whereNumber('firma')->name('firma.propia');
    Route::post('settings/profile/firmas', [FirmaUsuarioController::class, 'agregarPropia'])->middleware('throttle:20,1')->name('profile.firmas.store');
    Route::delete('settings/profile/firmas/{firma}', [FirmaUsuarioController::class, 'borrarPropia'])->whereNumber('firma')->name('profile.firmas.destroy');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::delete('settings/sessions/other', [SecurityController::class, 'destroyOtherSessions'])
        ->middleware('throttle:6,1')
        ->name('sessions.destroy-other');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
