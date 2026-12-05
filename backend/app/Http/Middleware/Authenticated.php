<?php

namespace App\Http\Middleware;

use App\Services\Sessions;
use Closure;
use Illuminate\Http\Request;

class Authenticated
{
    public function handle(Request $request, Closure $next)
    {
        app(Sessions::class)->authenticate($request);

        return $next($request);
    }
}
