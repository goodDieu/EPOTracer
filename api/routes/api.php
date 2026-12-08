<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MoiController;
use App\Http\Controllers\Api\V1\MotDePasseController;
use App\Http\Controllers\Api\V1\VerificationEmailController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('v1.')->group(function (): void {
    // Routes publiques d'authentification (limitées en débit).
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('auth/login', [AuthController::class, 'login'])->name('auth.login');
        Route::post('auth/forgot-password', [MotDePasseController::class, 'oublie'])->name('auth.forgot-password');
        Route::post('auth/reset-password', [MotDePasseController::class, 'reinitialiser'])->name('auth.reset-password');
        Route::post('auth/email/resend', [VerificationEmailController::class, 'renvoyer'])->name('auth.email.resend');
    });

    Route::get('auth/verify-email/{id}/{hash}', [VerificationEmailController::class, 'confirmer'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('auth.verify-email');

    // Routes authentifiées (cookie de session Sanctum).
    Route::middleware(['auth:sanctum', 'password.changed'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('me', [MoiController::class, 'show'])->name('me');
        Route::put('me/password', [MotDePasseController::class, 'changer'])->name('me.password');
    });
});
