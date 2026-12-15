<?php
use App\Http\Controllers\{AuthController,DashboardController,EventController,ApprovalController};
use Illuminate\Support\Facades\Route;
Route::get('/login', [AuthController::class, 'form'])->name('login'); Route::post('/login', [AuthController::class, 'login']); Route::post('/logout', [AuthController::class, 'logout']);
Route::middleware('auth')->group(function () {
  Route::get('/', [DashboardController::class, 'index']);
  Route::get('/events', [EventController::class, 'index']); Route::get('/events/new', [EventController::class, 'create']); Route::post('/events/preview', [EventController::class, 'preview']);
  Route::post('/events', [EventController::class, 'store']); Route::get('/events/{id}', [EventController::class, 'show']);
  Route::post('/events/{id}/{action}', [EventController::class, 'act'])->whereIn('action', ['submit','quote','risk','escalate','register','absence','attend','report','delivery','comms','cancel']);
  Route::get('/inbox', [ApprovalController::class, 'inbox']); Route::post('/approvals/{id}', [ApprovalController::class, 'decide']);
  Route::get('/calendar', [EventController::class, 'calendar'])->middleware('role:dept_head,ld_manager,pc_director,csco,coo,ceo,finance');
  Route::put('/settings', [EventController::class, 'settings'])->middleware('role:finance');
});
