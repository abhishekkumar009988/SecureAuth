<?php

use App\Http\Middleware\ApiHeaders;
use App\Http\Middleware\Authenticated;
use App\Http\Middleware\BrowserOrigin;
use App\Http\Middleware\ObserveApi;
use App\Services\Sessions;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/health/live')
    ->withMiddleware(function (Middleware $m) {
        $m->encryptCookies(except: [Sessions::COOKIE]);
        $m->alias(['jwt' => Authenticated::class, 'origin' => BrowserOrigin::class]);
        $m->api(append: [ApiHeaders::class, ObserveApi::class]);
        if ($proxies = env('TRUSTED_PROXIES')) {
            $m->trustProxies(at: array_map('trim', explode(',', $proxies)), headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }
        $m->trimStrings(except: ['current_password', 'password', 'password_confirmation']);
    })
    ->withExceptions(function (Exceptions $e) {
        $e->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*') || $r->expectsJson());
    })->create();
