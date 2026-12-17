<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class RequireBrowserSession
{
    /**
     * The admin console only accepts the first-party browser session. Legacy
     * Sanctum bearer tokens keep authenticating user-facing endpoints but can
     * never be used to reach the console.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $accessToken = $request->user()?->currentAccessToken();

        if ($accessToken !== null && ! $accessToken instanceof TransientToken) {
            return ApiResponse::error('ADMIN_SESSION_REQUIRED', '管理后台仅支持浏览器登录会话', 403);
        }

        return $next($request);
    }
}
