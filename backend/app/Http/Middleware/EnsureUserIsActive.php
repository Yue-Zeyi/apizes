<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->status !== 'active') {
            return ApiResponse::error('ACCOUNT_FROZEN', '账号已被冻结或关闭', 403);
        }

        return $next($request);
    }
}

