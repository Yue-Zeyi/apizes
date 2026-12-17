<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RequestId
{
    public function handle(Request $request, Closure $next)
    {
        $incoming = trim((string) $request->header('X-Request-Id'));
        $requestId = preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $incoming)
            ? $incoming
            : 'req_'.Str::ulid();
        $request->attributes->set('request_id', $requestId);
        return $next($request);
    }
}
