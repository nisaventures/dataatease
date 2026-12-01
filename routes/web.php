<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Ops;
use App\Http\Controllers\Portal;
use Illuminate\Support\Facades\Route;

// Works when the app is installed in a sub-folder (e.g. /data) as well as at the domain root.
Route::get('/', fn () => to_route('portal.dashboard'))->name('home');

/*
| Sign-in routes, identical for both areas:
|   /ops/...     Operations Console (Data@Ease staff, guard "staff")
|   /portal/...  Client Portal      (client users,    guard "client")
*/
$authRoutes = function (string $area) {
    Route::middleware('guest:'.($area === 'ops' ? 'staff' : 'client'))->group(function () {
        Route::get('login', [LoginController::class, 'create'])->name('login');
        Route::post('login', [LoginController::class, 'store'])->middleware('throttle:login')->name('login.store');

        Route::get('two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
        Route::post('two-factor/challenge', [TwoFactorController::class, 'verify'])->middleware('throttle:two-factor')->name('two-factor.verify');
        Route::get('two-factor/setup', [TwoFactorController::class, 'setup'])->name('two-factor.setup');
        Route::post('two-factor/setup', [TwoFactorController::class, 'confirm'])->middleware('throttle:two-factor')->name('two-factor.confirm');

        Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
        Route::post('forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:login')->name('password.email');
        Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
        Route::post('reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:login')->name('password.update');
    });
};

// ---------------------------------------------------------------- Operations Console
Route::prefix('ops')->name('ops.')->group(function () use ($authRoutes) {
    $authRoutes('ops');

    Route::middleware(['auth:staff', 'account.usable:ops'])->group(function () {
        Route::get('/', [Ops\DashboardController::class, 'index'])->name('dashboard');
        Route::get('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

        // Living style guide for the Liquid Glass design system.
        Route::get('design-system', [Ops\DesignSystemController::class, 'index'])->name('design-system');
        Route::get('design-system/applicant', [Ops\DesignSystemController::class, 'applicant'])->name('design-system.applicant');
    });
});

// ---------------------------------------------------------------- Client Portal
Route::prefix('portal')->name('portal.')->group(function () use ($authRoutes) {
    $authRoutes('portal');

    Route::middleware(['auth:client', 'account.usable:portal'])->group(function () {
        Route::get('/', [Portal\DashboardController::class, 'index'])->name('dashboard');
        Route::get('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
        Route::post('logout', [LoginController::class, 'destroy'])->name('logout');
    });
});

// Every route tells the shared controllers which area it belongs to.
foreach (Route::getRoutes() as $route) {
    foreach (['ops', 'portal'] as $area) {
        if (str_starts_with((string) $route->getName(), "{$area}.")) {
            $route->defaults('area', $area);
        }
    }
}
