<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\ReplyReviewController;
use App\Http\Controllers\SessionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/leads');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/leads', [LeadController::class, 'index'])->name('leads.index');
    Route::get('/leads/{lead}', [LeadController::class, 'show'])->name('leads.show');
    Route::post('/leads/{lead}/reclassify', [LeadController::class, 'reclassify'])->name('leads.reclassify');
    Route::post('/leads/{lead}/close', [LeadController::class, 'close'])->name('leads.close');
    Route::post('/leads/{lead}/retry', [LeadController::class, 'retry'])->name('leads.retry');

    Route::post('/replies/{draft}/approve', [ReplyReviewController::class, 'approve'])->name('replies.approve');
    Route::post('/replies/{draft}/resolve', [ReplyReviewController::class, 'resolve'])->name('replies.resolve');
    Route::post('/replies/{draft}/reject', [ReplyReviewController::class, 'reject'])->name('replies.reject');
});
