<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class BrowserOrigin
{
    public function handle(Request $request, Closure $next)
    {
        $origin = $request->headers->get('Origin');
        abort_if($origin !== null && $origin !== config('identity.origin'), 403, 'Origin not allowed.');
        abort_if($request->headers->get('Sec-Fetch-Site') === 'cross-site', 403, 'Origin not allowed.');
        abort_unless($request->header('X-SecureAuth') === '1', 403, 'Missing request header.');

        return $next($request);
    }
}
