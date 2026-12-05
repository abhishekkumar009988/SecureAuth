<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SocialController;
use App\Http\Middleware\AdminOnly;
use Illuminate\Support\Facades\Route;

$auth = AuthController::class;
$account = AccountController::class;
Route::prefix('v1')->group(function () use ($auth, $account) {
    Route::get('providers', [SocialController::class, 'providers']);
    Route::prefix('auth')->group(function () use ($auth) {
        foreach (['register' => 'register', 'login' => 'login', 'verify-otp' => 'verifyOtp', 'verify-email' => 'verifyLink', 'resend-otp' => 'resend', 'forgot-password' => 'forgot', 'reset-password' => 'reset', 'refresh' => 'refresh'] as $path => $method) {
            Route::post($path, [$auth, $method])->middleware(['origin', 'throttle:'.$method]);
        }
        foreach (['logout' => 'logout', 'logout-all' => 'logoutAll', 'change-password' => 'changePassword'] as $path => $method) {
            Route::post($path, [$auth, $method])->middleware(['origin', 'jwt', 'throttle:sensitive']);
        }
    });
    Route::middleware('jwt')->group(function () use ($account, $auth) {
        Route::get('user', [$account, 'user']);
        Route::patch('profile', [$account, 'profile']);
        Route::match(['get', 'post', 'delete'], 'profile/avatar', [$account, 'avatar'])->middleware('throttle:sensitive');
        Route::post('profile/change-email', [$auth, 'changeEmail'])->middleware('throttle:sensitive');
        Route::get('sessions', [$account, 'sessions']);
        Route::delete('sessions/{id}', [$account, 'revoke']);
        Route::get('activity', [$account, 'activity']);
        Route::match(['get', 'patch'], 'preferences', [$account, 'preferences']);
        Route::get('connections', [SocialController::class, 'accounts']);
        Route::post('connections/{provider}', [SocialController::class, 'link'])->middleware('throttle:sensitive');
        Route::delete('connections/{provider}', [SocialController::class, 'unlink'])->middleware('throttle:sensitive');
        Route::prefix('admin')->middleware(AdminOnly::class)->group(function () {
            $c = AdminController::class;
            Route::get('users', [$c, 'users']);
            Route::get('users/{user}', [$c, 'show']);
            Route::get('statistics', [$c, 'stats']);
            Route::get('activity', [$c, 'activity']);
            Route::patch('users/{user}/{op}', [$c, 'edit'])->whereIn('op', ['status', 'roles']);
            Route::post('users/{user}/{op}', [$c, 'edit'])->where('op', 'revoke-sessions');
        });
    });
    Route::post('profile/verify-email-change', [$auth, 'verifyLink'])->middleware(['origin', 'throttle:verifyLink']);
});
Route::post('register', [$auth, 'register'])->middleware(['origin', 'throttle:register']);
Route::post('login', [$auth, 'login'])->middleware(['origin', 'throttle:login']);
Route::get('user', [$account, 'user'])->middleware('jwt');
Route::post('logout', [$auth, 'logout'])->middleware(['origin', 'jwt']);
