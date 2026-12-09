<?php

declare(strict_types=1);

use Gabrieldav1108\ServerAnalytics\Http\Controllers\RecordScreenTimeController;
use Illuminate\Support\Facades\Route;

Route::post((string) config('server-analytics.screen_time.path'), RecordScreenTimeController::class)
    ->name('server-analytics.screen-time');
