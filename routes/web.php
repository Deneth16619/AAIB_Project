<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

// Guests are sent on to the login page by the auth middleware.
Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store']);
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    // At most 5 tries a minute and 30 an hour from one address.
    Route::post('register', [RegisterController::class, 'store'])->middleware(['throttle:5,1,register-minute', 'throttle:30,60,register-hour']);
});

Route::post('logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Each member adds routes only in their own file under routes/modules.
Route::middleware(['auth', EnsureUserIsActive::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('core')->name('core.')->group(base_path('routes/modules/core.php'));
    Route::prefix('inventory')->name('inventory.')->group(base_path('routes/modules/inventory.php'));
    Route::prefix('ticketing')->name('ticketing.')->group(base_path('routes/modules/ticketing.php'));
});
