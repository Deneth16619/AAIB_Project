<?php

use App\Http\Controllers\Inventory\AssetActionController;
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
Route::get('items/{item}', [ItemController::class, 'show'])->whereNumber('item')->middleware('can:items.view')->name('items.show');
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

Route::prefix('assets')->name('assets.')->whereNumber(['asset', 'document'])->group(function () {
    Route::middleware('can:assets.view')->group(function () {
        Route::get('/', [AssetController::class, 'index'])->name('index');
        Route::get('{asset}', [AssetController::class, 'show'])->name('show');
        Route::get('{asset}/documents/{document}', [AssetActionController::class, 'download'])->name('download');
    });

    Route::middleware('can:assets.manage')->group(function () {
        Route::get('create', [AssetController::class, 'create'])->name('create');
        Route::post('/', [AssetController::class, 'store'])->name('store');
        Route::get('{asset}/edit', [AssetController::class, 'edit'])->name('edit');
        Route::put('{asset}', [AssetController::class, 'update'])->name('update');
        Route::post('{asset}/assign', [AssetActionController::class, 'assign'])->name('assign');
        Route::post('{asset}/return', [AssetActionController::class, 'return'])->name('return');
        Route::post('{asset}/transfer', [AssetActionController::class, 'transfer'])->name('transfer');
        Route::post('{asset}/document', [AssetActionController::class, 'document'])->name('document');

        foreach (['assign', 'return', 'transfer', 'document'] as $action) {
            Route::get("{asset}/$action", [AssetActionController::class, 'create'])->defaults('action', $action)->name("$action.form");
        }
    });

    Route::middleware('can:assets.maintain')->group(function () {
        Route::post('{asset}/maintenance', [AssetActionController::class, 'maintenance'])->name('maintenance');
        Route::post('{asset}/complete', [AssetActionController::class, 'complete'])->name('complete');

        foreach (['maintenance', 'complete'] as $action) {
            Route::get("{asset}/$action", [AssetActionController::class, 'create'])->defaults('action', $action)->name("$action.form");
        }
    });
});

Route::get('qr-codes', [QrCodeController::class, 'index'])->middleware('can:qr_codes.view')->name('qr-codes.index');
Route::get('qr-codes/labels', [QrCodeController::class, 'labels'])->middleware('can:qr_codes.manage')->name('qr-codes.labels');
Route::middleware('can:inventory_reports.view')->group(function () {
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export', [ReportController::class, 'export'])->name('reports.export');
});
