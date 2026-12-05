<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

class MetricsController
{
    public function __invoke(Request $r)
    {
        $expected = config('identity.metrics_token');
        abort_unless(config('identity.metrics') && is_string($expected) && strlen($expected) >= 32 && hash_equals($expected, (string) $r->bearerToken()), 404);
        $values = Redis::hgetall('secureauth_metrics');
        $lines = ['# TYPE secureauth_http_requests_total counter'];
        foreach (['2xx', '3xx', '4xx', '5xx'] as $s) {
            $lines[] = 'secureauth_http_requests_total{status="'.$s.'"} '.(int) ($values['http_'.$s] ?? 0);
        }
        $lines[] = 'secureauth_http_duration_seconds_total '.((float) ($values['duration_ms'] ?? 0) / 1000);
        $lines[] = 'secureauth_identity_queue_depth '.Queue::size('identity');
        $lines[] = 'secureauth_failed_jobs '.DB::table('failed_jobs')->count();

        return response(implode("\n", $lines)."\n")->header('Content-Type', 'text/plain; version=0.0.4')->header('Cache-Control', 'no-store');
    }
}
