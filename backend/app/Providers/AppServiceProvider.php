<?php

namespace App\Providers;

use App\Services\Sessions;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Horizon\Horizon;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        foreach (['register' => [5, 60], 'login' => [5, 15], 'verifyOtp' => [15, 15], 'verifyLink' => [20, 15], 'resend' => [3, 15], 'forgot' => [3, 15], 'reset' => [10, 15], 'refresh' => [120, 1], 'sensitive' => [40, 15]] as $key => [$max,$minutes]) {
            RateLimiter::for($key, function (Request $r) use ($key, $max, $minutes) {
                $ip = $r->ip();
                $email = hash('sha256', mb_strtolower(trim(is_string($r->input('email')) ? $r->input('email') : '')));
                $aggregate = Limit::perMinutes($minutes, $key === 'register' ? $max : max($max, 30))->by("$key:ip:$ip");
                if ($key === 'register') {
                    return $aggregate;
                }
                $limits = [$aggregate, Limit::perMinutes($minutes, $max)->by("$key:pair:$ip:$email")];
                if (in_array($key, ['login', 'resend', 'forgot', 'verifyOtp'])) {
                    $limits[] = Limit::perMinutes($minutes, $key === 'login' ? 15 : $max)->by("$key:account:$email");
                }

                return $limits;
            });
        }
        Horizon::auth(function (Request $request) {
            try {
                app(Sessions::class)->authenticate($request);
            } catch (HttpExceptionInterface) {
                return false;
            }

            return $request->user()?->hasRole('admin') ?? false;
        });
        Gate::define('viewHorizon', fn ($user) => $user?->hasRole('admin') ?? false);
    }
}
