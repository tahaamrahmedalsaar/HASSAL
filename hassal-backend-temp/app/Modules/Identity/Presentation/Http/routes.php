<?php

use App\Modules\Identity\Presentation\Http\Controllers\AuthController;
use App\Modules\Identity\Presentation\Http\Controllers\ProfileController;
use App\Modules\Identity\Presentation\Http\Middleware\EnsureIdentityAccountEligible;
use Illuminate\Support\Facades\Route;

// Keep Identity declarations in their module while the root API route remains an orchestrator.
// نبقي تعريف مسارات Identity داخل وحدتها ويظل ملف API العام منسقاً لتحميلها.
Route::prefix('v1/auth')->name('identity.auth.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:identity-login')
        ->name('login');

    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:identity-register')
        ->name('register');

    Route::post('/verify-contact', [AuthController::class, 'verify'])
        ->middleware('throttle:20,1')
        ->name('verify-contact');

    Route::post('/resend-challenge', [AuthController::class, 'resend'])
        ->middleware('throttle:10,1')
        ->name('resend-challenge');

    Route::post('/logout', [AuthController::class, 'logout'])
        ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class])
        ->name('logout');

    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:identity-password-reset-request')
        ->name('forgot-password');

    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:identity-password-reset')
        ->name('reset-password');

    Route::post('/change-password', [AuthController::class, 'changePassword'])
        ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:identity-change-password'])
        ->name('change-password');
});

// Return only the user associated with the bearer Sanctum token.
// يعيد فقط المستخدم المرتبط برمز Sanctum الحامل للمصادقة.
Route::get('/v1/me', [ProfileController::class, 'me'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class])
    ->name('identity.me');

Route::patch('/v1/me/profile', [ProfileController::class, 'update'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class])
    ->name('identity.profile.update');

Route::post('/v1/me/contacts', [ProfileController::class, 'addContact'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:20,1'])
    ->name('identity.contacts.add');

Route::patch('/v1/me/contacts/{contact}', [ProfileController::class, 'changeContact'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:20,1'])
    ->whereNumber('contact')
    ->name('identity.contacts.change');

Route::post('/v1/me/contacts/{contact}/verify', [ProfileController::class, 'verifyChangedContact'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:20,1'])
    ->whereNumber('contact')
    ->name('identity.contacts.verify');

Route::post('/v1/me/contacts/{contact}/make-primary', [ProfileController::class, 'makePrimary'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:20,1'])
    ->whereNumber('contact')
    ->name('identity.contacts.make-primary');

Route::delete('/v1/me/contacts/{contact}', [ProfileController::class, 'deleteContact'])
    ->middleware(['auth:sanctum', EnsureIdentityAccountEligible::class, 'throttle:20,1'])
    ->whereNumber('contact')
    ->name('identity.contacts.delete');
