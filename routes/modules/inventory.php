<?php

use App\Http\Controllers\Inventory\AssetController;
use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ItemController;
use App\Http\Controllers\Inventory\QrCodeController;
use App\Http\Controllers\Inventory\ReportController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\TransferController;
use Illuminate\Support\Facades\Route;

// Inventory module. URLs start with /inventory and route names with "inventory."

Route::get('items', [ItemController::class, 'index'])->middleware('can:items.view')->name('items.index');
Route::middleware('can:items.manage')->group(function () {
    Route::get('items/create', [ItemController::class, 'create'])->name('items.create');
    Route::post('items', [ItemController::class, 'store'])->name('items.store');
    Route::get('items/{item}/edit', [ItemController::class, 'edit'])->name('items.edit');
    Route::put('items/{item}', [ItemController::class, 'update'])->name('items.update');
    Route::patch('items/{item}/status', [ItemController::class, 'status'])->name('items.status');
});

Route::get('categories', [CategoryController::class, 'index'])->middleware('can:categories.view')->name('categories.index');
Route::middleware('can:categories.manage')->group(function () {
    Route::get('categories/create', [CategoryController::class, 'create'])->name('categories.create');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
    Route::patch('categories/{category}/status', [CategoryController::class, 'status'])->name('categories.status');
});

Route::middleware('can:stock.view')->group(function () {
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('stock/history', [StockController::class, 'history'])->name('stock.history');
});
Route::middleware('can:stock.manage')->whereIn('action', ['receive', 'issue', 'adjust'])->group(function () {
    Route::get('stock/{action}', [StockController::class, 'create'])->name('stock.create');
    Route::post('stock/{action}', [StockController::class, 'store'])->name('stock.store');
});

Route::get('transfers', [TransferController::class, 'index'])->middleware('can:transfers.view')->name('transfers.index');
Route::get('assets', [AssetController::class, 'index'])->middleware('can:assets.view')->name('assets.index');
Route::get('qr-codes', [QrCodeController::class, 'index'])->middleware('can:qr_codes.view')->name('qr-codes.index');
Route::get('reports', [ReportController::class, 'index'])->middleware('can:inventory_reports.view')->name('reports.index');
