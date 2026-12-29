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
Route::get('categories', [CategoryController::class, 'index'])->middleware('can:categories.view')->name('categories.index');
Route::get('stock', [StockController::class, 'index'])->middleware('can:stock.view')->name('stock.index');
Route::get('transfers', [TransferController::class, 'index'])->middleware('can:transfers.view')->name('transfers.index');
Route::get('assets', [AssetController::class, 'index'])->middleware('can:assets.view')->name('assets.index');
Route::get('qr-codes', [QrCodeController::class, 'index'])->middleware('can:qr_codes.view')->name('qr-codes.index');
Route::get('reports', [ReportController::class, 'index'])->middleware('can:inventory_reports.view')->name('reports.index');
