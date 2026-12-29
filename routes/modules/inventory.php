<?php

use App\Http\Controllers\Inventory\AssetController;
use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ItemController;
use App\Http\Controllers\Inventory\QrCodeController;
use App\Http\Controllers\Inventory\ReportController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\StockRequestController;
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

Route::prefix('stock-requests')->name('stock-requests.')->whereNumber('stockRequest')->group(function () {
    Route::get('/', [StockRequestController::class, 'index'])->middleware('can:stock_requests.view')->name('index');
    Route::get('create', [StockRequestController::class, 'create'])->middleware('can:stock_requests.create')->name('create');
    Route::post('/', [StockRequestController::class, 'store'])->middleware('can:stock_requests.create')->name('store');
    Route::get('{stockRequest}', [StockRequestController::class, 'show'])->middleware('can:stock_requests.view')->name('show');
    Route::post('{stockRequest}/decide', [StockRequestController::class, 'decide'])->middleware('can:stock_requests.approve')->name('decide');
    Route::post('{stockRequest}/issue', [StockRequestController::class, 'issue'])->middleware('can:stock_requests.issue')->name('issue');
});

Route::prefix('transfers')->name('transfers.')->whereNumber('transfer')->group(function () {
    Route::get('/', [TransferController::class, 'index'])->middleware('can:transfers.view')->name('index');
    Route::get('{transfer}', [TransferController::class, 'show'])->middleware('can:transfers.view')->name('show');

    Route::middleware('can:transfers.manage')->group(function () {
        Route::get('create', [TransferController::class, 'create'])->name('create');
        Route::post('/', [TransferController::class, 'store'])->name('store');
        Route::post('{transfer}/send', [TransferController::class, 'send'])->name('send');
        Route::post('{transfer}/receive', [TransferController::class, 'receive'])->name('receive');
        Route::post('{transfer}/cancel', [TransferController::class, 'cancel'])->name('cancel');
    });
});

Route::get('assets', [AssetController::class, 'index'])->middleware('can:assets.view')->name('assets.index');
Route::get('qr-codes', [QrCodeController::class, 'index'])->middleware('can:qr_codes.view')->name('qr-codes.index');
Route::get('reports', [ReportController::class, 'index'])->middleware('can:inventory_reports.view')->name('reports.index');
