<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Redis;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ObserveApi
{
    public function handle($request, Closure $next)
    {
        if (! config('identity.metrics')) {
            return $next($request);
        }
        $begin = hrtime(true);
        $code = 500;
        try {
            $response = $next($request);
            $code = $response->getStatusCode();

            return $response;
        } catch (HttpExceptionInterface $e) {
            $code = $e->getStatusCode();
            throw $e;
        } catch (ValidationException $e) {
            $code = 422;
            throw $e;
        } finally {
            try {
                $ms = (hrtime(true) - $begin) / 1e6;
                $redis = Redis::connection();
                $redis->hincrby('secureauth_metrics', 'http_'.intdiv($code, 100).'xx', 1);
                $redis->hincrbyfloat('secureauth_metrics', 'duration_ms', $ms);
            } catch (\Exception) { /* Metrics are best effort. */
            }
        }
    }
}
