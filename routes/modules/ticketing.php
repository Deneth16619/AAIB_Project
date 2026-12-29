<?php

use App\Http\Controllers\Ticketing\AttachmentController;
use App\Http\Controllers\Ticketing\CommentController;
use App\Http\Controllers\Ticketing\MaintenanceController;
use App\Http\Controllers\Ticketing\ReportController;
use App\Http\Controllers\Ticketing\TicketController;
use Illuminate\Support\Facades\Route;

// Ticketing module. URLs start with /ticketing and route names with "ticketing."
Route::get('tickets', [TicketController::class, 'index'])->middleware('can:tickets.view')->name('tickets.index');
Route::get('comments', [CommentController::class, 'index'])->middleware('can:ticket_comments.view')->name('comments.index');
Route::get('attachments', [AttachmentController::class, 'index'])->middleware('can:ticket_attachments.view')->name('attachments.index');
Route::get('maintenance', [MaintenanceController::class, 'index'])->middleware('can:maintenance.view')->name('maintenance.index');
Route::get('reports', [ReportController::class, 'index'])->middleware('can:ticket_reports.view')->name('reports.index');
