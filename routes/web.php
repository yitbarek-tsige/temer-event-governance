<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'form'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
Route::post('/logout', [AuthController::class, 'logout']);
Route::middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index']);
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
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
    Route::get('/calendar', [EventController::class, 'calendar'])->middleware('role:dept_head,ld_manager,pc_director,csco,coo,event,system_admin');
    Route::get('/reports', [ReportsController::class, 'index'])->middleware('role:ld_manager,pc_director,csco,coo');
    Route::middleware('role:system_admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/users', [UserManagementController::class, 'index'])->name('users.index');
        Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');
        Route::get('/users/{user}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
        Route::put('/users/{user}', [UserManagementController::class, 'update'])->name('users.update');
    });
});
