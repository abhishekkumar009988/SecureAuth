<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Str;

class ApiHeaders
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Request-Id', (string) Str::uuid());

        return $response;
    }
}
