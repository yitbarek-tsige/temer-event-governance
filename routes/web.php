<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReportsController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'form'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout']);
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::post('/notifications/{id}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::get('/events', [EventController::class, 'index']);
    Route::get('/events/new', [EventController::class, 'create']);
    Route::post('/events/preview', [EventController::class, 'preview']);
    Route::post('/events', [EventController::class, 'store']);
    Route::get('/events/{id}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{id}', [EventController::class, 'update'])->name('events.update');
    Route::get('/events/{id}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{eventId}/quotes/{quoteId}/download', [EventController::class, 'downloadQuote'])->name('events.quotes.download');
    Route::delete('/events/{eventId}/quotes/{quoteId}', [EventController::class, 'deleteQuote'])->name('events.quotes.destroy');
    Route::post('/events/{id}/{action}', [EventController::class, 'act'])->whereIn('action', ['submit', 'quote', 'report', 'cancel']);
    Route::get('/inbox', [ApprovalController::class, 'inbox']);
    Route::post('/approvals/{id}/respond', [ApprovalController::class, 'respond']);
    Route::post('/approvals/{id}', [ApprovalController::class, 'decide']);
    Route::get('/calendar', [EventController::class, 'calendar'])->middleware('role:dept_head,ld_manager,pc_director,csco,coo,event');
    Route::get('/reports', [ReportsController::class, 'index'])->middleware('role:ld_manager,pc_director,csco,coo');
});
