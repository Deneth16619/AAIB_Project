<?php

use App\Http\Controllers\Ticketing\AssetController;
use App\Http\Controllers\Ticketing\AttachmentController;
use App\Http\Controllers\Ticketing\CategoryController;
use App\Http\Controllers\Ticketing\CommentController;
use App\Http\Controllers\Ticketing\DeskController;
use App\Http\Controllers\Ticketing\MaintenanceController;
use App\Http\Controllers\Ticketing\NotificationController;
use App\Http\Controllers\Ticketing\PartController;
use App\Http\Controllers\Ticketing\ReportController;
use App\Http\Controllers\Ticketing\ScheduleController;
use App\Http\Controllers\Ticketing\TicketActionController;
use App\Http\Controllers\Ticketing\TicketController;
use App\Services\Ticketing\ReportService;
use Illuminate\Support\Facades\Route;

// Ticketing module. URLs start with /ticketing and route names with "ticketing."
// The middleware opens an area; the policies decide about the single ticket or record.
Route::middleware('can:tickets.view')->group(function () {
    Route::get('desk', [DeskController::class, 'index'])->name('desk.index');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');

    Route::get('tickets', [TicketController::class, 'index'])->name('tickets.index');
    Route::get('my-tickets', [TicketController::class, 'mine'])->middleware('can:tickets.create')->name('my-tickets.index');
    Route::get('assigned', [TicketController::class, 'assigned'])->middleware('can:tickets.work')->name('assigned.index');
    Route::get('tickets/create', [TicketController::class, 'create'])->middleware('can:tickets.create')->name('tickets.create');
    Route::post('tickets', [TicketController::class, 'store'])->middleware('can:tickets.create')->name('tickets.store');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');

    Route::prefix('tickets/{ticket}')->whereNumber('ticket')->name('tickets.')->group(function () {
        Route::post('assign', [TicketActionController::class, 'assign'])->name('assign');
        Route::post('claim', [TicketActionController::class, 'claim'])->name('claim');
        Route::post('status', [TicketActionController::class, 'status'])->name('status');
        Route::post('triage', [TicketActionController::class, 'triage'])->name('triage');
        Route::post('feedback', [TicketActionController::class, 'feedback'])->name('feedback');
        Route::post('comments', [CommentController::class, 'store'])->middleware('can:ticket_comments.create')->name('comments.store');
    });

    Route::get('lookup/assets', [AssetController::class, 'searchAssets'])->middleware('throttle:60,1')->name('lookup.assets');
});

Route::get('comments', [CommentController::class, 'index'])->middleware('can:ticket_comments.view')->name('comments.index');
Route::get('attachments', [AttachmentController::class, 'index'])->middleware('can:ticket_attachments.view')->name('attachments.index');
Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->whereNumber('attachment')->middleware('can:ticket_attachments.view')->name('attachments.show');

Route::middleware('can:ticket_categories.manage')->group(function () {
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
});

Route::middleware('can:maintenance.view')->group(function () {
    Route::get('maintenance', [MaintenanceController::class, 'index'])->name('maintenance.index');
    Route::get('maintenance/create', [MaintenanceController::class, 'create'])->name('maintenance.create');
    Route::post('maintenance', [MaintenanceController::class, 'store'])->name('maintenance.store');
    Route::get('maintenance/{record}', [MaintenanceController::class, 'show'])->whereNumber('record')->name('maintenance.show');
    Route::post('maintenance/{record}/assign', [MaintenanceController::class, 'assign'])->name('maintenance.assign');
    Route::post('maintenance/{record}/start', [MaintenanceController::class, 'start'])->name('maintenance.start');
    Route::post('maintenance/{record}/entries', [MaintenanceController::class, 'entry'])->name('maintenance.entries');
    Route::post('maintenance/{record}/complete', [MaintenanceController::class, 'complete'])->name('maintenance.complete');
    Route::post('maintenance/{record}/cancel', [MaintenanceController::class, 'cancel'])->name('maintenance.cancel');
    Route::post('maintenance/{record}/parts', [PartController::class, 'store'])->name('parts.store');
    Route::post('parts/{part}/{action}', [PartController::class, 'update'])->whereIn('action', ['approve', 'reject', 'issue', 'return', 'cancel'])->name('parts.update');

    Route::get('schedules', [ScheduleController::class, 'index'])->name('schedules.index');
    Route::get('schedules/create', [ScheduleController::class, 'create'])->name('schedules.create');
    Route::post('schedules', [ScheduleController::class, 'store'])->name('schedules.store');
    Route::get('schedules/{schedule}/edit', [ScheduleController::class, 'edit'])->name('schedules.edit');
    Route::put('schedules/{schedule}', [ScheduleController::class, 'update'])->name('schedules.update');
    Route::post('schedules/{schedule}/toggle', [ScheduleController::class, 'toggle'])->name('schedules.toggle');
    Route::post('schedules/{schedule}/start', [ScheduleController::class, 'start'])->name('schedules.start');

    Route::get('assets/{asset}', [AssetController::class, 'show'])->whereNumber('asset')->name('assets.show');
    Route::get('lookup/items', [AssetController::class, 'searchItems'])->middleware('throttle:60,1')->name('lookup.items');
});

Route::middleware('can:ticket_reports.view')->group(function () {
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/export/{report}', [ReportController::class, 'export'])->whereIn('report', array_keys(ReportService::REPORTS))->name('reports.export');
});
