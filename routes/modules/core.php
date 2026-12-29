<?php

use App\Http\Controllers\Core\ApprovalController;
use App\Http\Controllers\Core\AuditLogController;
use App\Http\Controllers\Core\DepartmentController;
use App\Http\Controllers\Core\LoginHistoryController;
use App\Http\Controllers\Core\OfficeController;
use App\Http\Controllers\Core\ProfileController;
use App\Http\Controllers\Core\RegistrationController;
use App\Http\Controllers\Core\RoleController;
use App\Http\Controllers\Core\SettingController;
use App\Http\Controllers\Core\UserController;
use Illuminate\Support\Facades\Route;

// Core module. URLs start with /core and route names with "core."

Route::middleware('can:profile.edit')->group(function () {
    Route::get('profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1,profile-password')->name('profile.password');
});

Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');
Route::middleware('can:users.manage')->group(function () {
    Route::get('users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('users', [UserController::class, 'store'])->name('users.store');
    Route::get('users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::patch('users/{user}/status', [UserController::class, 'status'])->name('users.status');
    Route::get('users/{user}/password', [UserController::class, 'editPassword'])->name('users.password');
    Route::put('users/{user}/password', [UserController::class, 'updatePassword']);
});
Route::middleware('can:registrations.approve')->group(function () {
    Route::get('users/{user}/approve', [RegistrationController::class, 'edit'])->name('users.approve');
    Route::post('users/{user}/approve', [RegistrationController::class, 'approve']);
    Route::post('users/{user}/reject', [RegistrationController::class, 'reject'])->name('users.reject');
});

Route::middleware('can:roles.manage')->group(function () {
    Route::get('users/{user}/roles', [UserController::class, 'editRoles'])->name('users.roles');
    Route::put('users/{user}/roles', [UserController::class, 'updateRoles']);
    Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    Route::get('roles/{role}/edit', [RoleController::class, 'edit'])->name('roles.edit');
    Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
});

Route::get('offices', [OfficeController::class, 'index'])->middleware('can:offices.view')->name('offices.index');
Route::middleware('can:offices.manage')->group(function () {
    Route::get('offices/create', [OfficeController::class, 'create'])->name('offices.create');
    Route::post('offices', [OfficeController::class, 'store'])->name('offices.store');
    Route::get('offices/{office}/edit', [OfficeController::class, 'edit'])->name('offices.edit');
    Route::put('offices/{office}', [OfficeController::class, 'update'])->name('offices.update');
    Route::patch('offices/{office}/status', [OfficeController::class, 'status'])->name('offices.status');
});

Route::get('departments', [DepartmentController::class, 'index'])->middleware('can:departments.view')->name('departments.index');
Route::middleware('can:departments.manage')->group(function () {
    Route::get('departments/create', [DepartmentController::class, 'create'])->name('departments.create');
    Route::post('departments', [DepartmentController::class, 'store'])->name('departments.store');
    Route::get('departments/{department}/edit', [DepartmentController::class, 'edit'])->name('departments.edit');
    Route::put('departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');
    Route::patch('departments/{department}/status', [DepartmentController::class, 'status'])->name('departments.status');
});

Route::middleware('can:approvals.view')->group(function () {
    Route::get('approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::get('approvals/{approval}', [ApprovalController::class, 'show'])->name('approvals.show');
    Route::post('approvals/{approval}/cancel', [ApprovalController::class, 'cancel'])->name('approvals.cancel');
    Route::middleware('can:approvals.decide')->group(function () {
        Route::post('approvals/{approval}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
        Route::post('approvals/{approval}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');
    });
});

Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit_logs.view')->name('audit-logs.index');
Route::get('login-history', [LoginHistoryController::class, 'index'])->middleware('can:audit_logs.view')->name('login-history.index');

Route::get('settings', [SettingController::class, 'index'])->middleware('can:settings.manage')->name('settings.index');
Route::put('settings', [SettingController::class, 'update'])->middleware('can:settings.manage')->name('settings.update');
