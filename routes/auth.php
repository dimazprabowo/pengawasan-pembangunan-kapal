<?php

use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\SsoAuthController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Livewire\Pages\Auth\ConfirmPassword;
use App\Livewire\Pages\Auth\ForgotPassword;
use App\Livewire\Pages\Auth\Login;
use App\Livewire\Pages\Auth\Register;
use App\Livewire\Pages\Auth\ResetPassword;
use App\Livewire\Pages\Auth\VerifyEmail;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('register', Register::class)
        ->middleware('registration.open')
        ->name('register');

    Route::get('login', Login::class)
        ->name('login');

    Route::get('forgot-password', ForgotPassword::class)
        ->name('password.request');

    Route::get('reset-password/{token}', ResetPassword::class)
        ->name('password.reset');
});

// SSO OAuth Routes - accessible regardless of auth status
// so re-authentication works when SSO user changes (e.g. impersonation)
if (config('services.sso.enabled')) {
    Route::get('auth/sso/redirect', [SsoAuthController::class, 'redirect'])->name('sso.redirect');
    Route::get('auth/callback', [SsoAuthController::class, 'callback'])->name('sso.callback');
}

// Google OAuth Routes (Socialite) — same re-authentication behavior as SSO
if (config('services.google.enabled')) {
    Route::get('auth/google/redirect', [GoogleAuthController::class, 'redirect'])->name('google.redirect');
    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->name('google.callback');
}

// Passkey (WebAuthn) Routes — /passkeys/authentication-options + /passkeys/authenticate
if (config('passkeys.enabled')) {
    Route::middleware('throttle:10,1')->group(fn () => Route::passkeys());
}

Route::middleware('auth')->group(function () {
    Route::get('verify-email', VerifyEmail::class)
        ->name('verification.notice');

    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Route::get('confirm-password', ConfirmPassword::class)
        ->name('password.confirm');
});
