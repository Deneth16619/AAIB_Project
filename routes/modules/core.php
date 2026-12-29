<?php

use App\Http\Controllers\Core\ApprovalController;
use App\Http\Controllers\Core\AuditLogController;
use App\Http\Controllers\Core\DepartmentController;
use App\Http\Controllers\Core\OfficeController;
use App\Http\Controllers\Core\SettingController;
use App\Http\Controllers\Core\UserController;
use Illuminate\Support\Facades\Route;

// Core module. URLs start with /core and route names with "core."
Route::get('users', [UserController::class, 'index'])->middleware('can:users.view')->name('users.index');

Route::get('offices', [OfficeController::class, 'index'])->middleware('can:offices.view')->name('offices.index');
Route::middleware('can:offices.manage')->group(function () {
    Route::get('offices/create', [OfficeController::class, 'create'])->name('offices.create');
    Route::post('offices', [OfficeController::class, 'store'])->name('offices.store');
    Route::get('offices/{office}/edit', [OfficeController::class, 'edit'])->name('offices.edit');
    Route::put('offices/{office}', [OfficeController::class, 'update'])->name('offices.update');
    Route::patch('offices/{office}/status', [OfficeController::class, 'status'])->name('offices.status');
});

Route::get('departments', [DepartmentController::class, 'index'])->middleware('can:departments.view')->name('departments.index');
Route::get('approvals', [ApprovalController::class, 'index'])->middleware('can:approvals.view')->name('approvals.index');
Route::get('audit-logs', [AuditLogController::class, 'index'])->middleware('can:audit_logs.view')->name('audit-logs.index');
Route::get('settings', [SettingController::class, 'index'])->middleware('can:settings.manage')->name('settings.index');
