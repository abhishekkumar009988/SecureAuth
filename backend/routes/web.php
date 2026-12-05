<?php

use App\Http\Controllers\MetricsController;
use App\Http\Controllers\SocialController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/oauth/{provider}/redirect', [SocialController::class, 'redirect'])->whereIn('provider', ['github', 'google'])->middleware('throttle:20,1');
Route::get('/oauth/{provider}/callback', [SocialController::class, 'callback'])->whereIn('provider', ['github', 'google'])->middleware('throttle:20,1');
Route::get('/health/ready', function () {
    try {
        DB::select('select 1');
        Cache::get('readiness');
    } catch (Throwable) {
        return response()->json(['ready' => false], 503);
    }

    return ['ready' => true];
});

Route::get('/internal/metrics', MetricsController::class);
