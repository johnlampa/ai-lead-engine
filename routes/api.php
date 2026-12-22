<?php

use App\Http\Controllers\Api\DigestController;
use App\Http\Controllers\Api\LeadIntakeController;
use App\Http\Controllers\Api\WorkflowErrorController;
use App\Http\Middleware\VerifyIntakeToken;
use Illuminate\Support\Facades\Route;

Route::middleware(['throttle:intake', VerifyIntakeToken::class])->group(function () {
    Route::post('/leads', LeadIntakeController::class);
    Route::get('/digest', DigestController::class);
    Route::post('/workflow-errors', WorkflowErrorController::class);
});
