<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\RequestId;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RequireBrowserSession;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->api(prepend: [RequestId::class]);
        // API clients must receive the platform JSON envelope even when they
        // omit an Accept header. Browser pages keep the normal login redirect.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/login');
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'api.key' => AuthenticateApiKey::class,
            'permission' => RequirePermission::class,
            'admin.session' => RequireBrowserSession::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $apiOnly = static fn (Request $request): bool => $request->is('api/*');

        $exceptions->render(function (ValidationException $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            return ApiResponse::error('VALIDATION_ERROR', '请求参数校验失败', 422, ['errors' => $exception->errors()]);
        });
        $exceptions->render(function (AuthenticationException $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            return ApiResponse::error('AUTH_UNAUTHENTICATED', '请先登录', 401);
        });
        $exceptions->render(function (AuthorizationException $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            return ApiResponse::error('AUTH_FORBIDDEN', '没有执行此操作的权限', 403);
        });
        $exceptions->render(function (ModelNotFoundException $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            return ApiResponse::error('RESOURCE_NOT_FOUND', '请求的资源不存在', 404);
        });
        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            $status = $exception->getStatusCode();
            return ApiResponse::error($status === 404 ? 'RESOURCE_NOT_FOUND' : 'HTTP_ERROR', $status === 404 ? '请求的资源不存在' : '请求无法处理', $status);
        });
        $exceptions->render(function (Throwable $exception, Request $request) use ($apiOnly) {
            if (! $apiOnly($request)) {
                return null;
            }
            report($exception);
            return ApiResponse::error('SERVER_ERROR', '服务暂时不可用，请稍后重试', 500);
        });
    })->create();
