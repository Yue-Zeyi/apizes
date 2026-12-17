<?php

namespace App\Http\Controllers;

use App\Exceptions\VerificationCodeException;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Rules\StrongPassword;
use App\Services\Auth\VerificationCodeService;
use App\Services\Audit\AuditService;
use App\Support\ApiResponse;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Connection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function securityPolicy(): JsonResponse
    {
        return ApiResponse::success([
            'password' => [
                'min_length' => max(12, (int) config('apizes.security.password.min_length', 12)),
                'max_length' => max(12, (int) config('apizes.security.password.max_length', 128)),
                'require_lowercase' => true,
                'require_uppercase' => true,
                'require_number' => true,
                'require_symbol' => true,
                'forbid_account_identifiers' => true,
            ],
        ]);
    }

    /**
     * Send a one-time registration verification code.
     *
     * The endpoint accepts either {channel, target} or the convenient
     * channel-specific {email}/{phone} shape used by the registration form.
     * No code is ever returned in the API response.
     */
    public function sendVerificationCode(
        Request $request,
        VerificationCodeService $verificationCodes,
        RateLimiter $limiter,
    ): JsonResponse {
        try {
            $channelInput = $request->input('channel', $request->input('type'));
            // The public registration form sends a single `contact` value;
            // infer the channel for convenience while retaining the explicit
            // channel/target contract for integrations.
            if (! is_string($channelInput) || trim($channelInput) === '') {
                $contact = trim((string) $request->input('contact', ''));
                if ($contact !== '') {
                    $channelInput = str_contains($contact, '@') ? 'email' : 'phone';
                }
            }
            $channel = $verificationCodes->normalizeChannel(is_string($channelInput) ? $channelInput : null);
            $targetInput = $request->input('target');
            if (! is_string($targetInput) || trim($targetInput) === '') {
                $targetInput = $channel === 'email'
                    ? ($request->input('email') ?: $request->input('contact'))
                    : ($request->input('phone') ?: $request->input('contact'));
            }
            $target = $verificationCodes->normalizeTarget($channel, is_string($targetInput) ? $targetInput : null);
            $purpose = strtolower(trim((string) $request->input('purpose', VerificationCodeService::PURPOSE_REGISTER)));
            if ($purpose !== VerificationCodeService::PURPOSE_REGISTER) {
                return ApiResponse::error('VERIFICATION_PURPOSE_INVALID', '验证码用途不正确', 422);
            }

            if (User::query()->where($channel, $target)->exists()) {
                return ApiResponse::error(
                    'CONTACT_ALREADY_REGISTERED',
                    $channel === 'email' ? '该邮箱已注册，请直接登录或找回密码' : '该手机号已注册，请直接登录',
                    422
                );
            }

            $targetKey = 'auth:verification:'.hash('sha256', $channel.'|'.$target.'|'.$request->ip());
            $ipKey = 'auth:verification:ip:'.hash('sha256', (string) $request->ip());
            $targetLimit = config('apizes.limits.auth_verification_code', ['max_attempts' => 5, 'decay_seconds' => 3600]);
            $ipLimit = config('apizes.limits.auth_verification_code_ip', ['max_attempts' => 30, 'decay_seconds' => 3600]);
            if ($limited = $this->rateLimitResponse(
                $limiter,
                [$targetKey, $ipKey],
                [$targetKey => $targetLimit, $ipKey => $ipLimit],
                'VERIFICATION_CODE_RATE_LIMITED',
                '验证码发送过于频繁，请稍后再试'
            )) {
                return $limited;
            }

            $result = $verificationCodes->send($channel, $target, $purpose, $request->ip());
        } catch (VerificationCodeException $exception) {
            return $this->verificationErrorResponse($exception);
        }

        $limiter->hit($targetKey, max(1, (int) ($targetLimit['decay_seconds'] ?? 3600)));
        $limiter->hit($ipKey, max(1, (int) ($ipLimit['decay_seconds'] ?? 3600)));

        return ApiResponse::success($result, 202);
    }

    public function register(
        Request $request,
        AuditService $audit,
        RateLimiter $limiter,
        VerificationCodeService $verificationCodes,
    )
    {
        $limit = config('apizes.limits.auth_register', ['max_attempts' => 5, 'decay_seconds' => 3600]);
        $rateKey = 'auth:register:ip:'.hash('sha256', (string) $request->ip());
        if ($limited = $this->rateLimitResponse(
            $limiter,
            [$rateKey],
            $limit,
            'AUTH_REGISTER_RATE_LIMITED',
            '注册操作过于频繁，请稍后再试'
        )) {
            return $limited;
        }
        $this->hitRateLimits($limiter, [$rateKey], $limit);

        $data = $request->validate([
            'username' => ['required', 'alpha_dash', 'min:3', 'max:64', 'unique:users,username'],
            'email' => ['nullable', 'required_without:phone', 'email', 'max:128', 'unique:users,email'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:32', 'unique:users,phone'],
            'verification_channel' => ['nullable', 'string', 'in:email,phone'],
            'email_code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'phone_code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            // Aliases make the endpoint easy to consume from integrations
            // that call the value verification_code instead of email_code.
            'verification_code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'confirmed', new StrongPassword([
                $request->input('username'),
                $request->input('email'),
                $request->input('phone'),
            ])],
            'referral_code' => ['nullable', 'string', 'max:32'],
        ]);

        if (isset($data['email'])) {
            $data['email'] = strtolower(trim((string) $data['email']));
        }
        if (isset($data['phone'])) {
            $data['phone'] = preg_replace('/[\s\-()]/', '', (string) $data['phone']) ?: $data['phone'];
        }

        $verificationChannel = $this->resolveRegistrationVerificationChannel($data);
        $verificationRequired = (bool) config('apizes.security.registration_verification_required', true);
        $verificationCode = $this->registrationVerificationCode($data, $verificationChannel);
        if ($verificationRequired && $verificationChannel === null) {
            return ApiResponse::error('VERIFICATION_CODE_REQUIRED', '请先获取并填写邮箱或手机号验证码', 422);
        }
        if ($verificationChannel !== null && (! is_string($verificationCode) || $verificationCode === '')) {
            if ($verificationRequired) {
                return ApiResponse::error('VERIFICATION_CODE_REQUIRED', '请输入验证码', 422);
            }
            // Legacy/testing installations may explicitly disable mandatory
            // verification. Do not mark an unverified contact as verified in
            // that mode; the code path remains available when a code is sent.
            $verificationChannel = null;
        }

        try {
            // Consume outside the user-creation transaction so failed code
            // attempts remain counted and cannot be rolled back by a later
            // registration validation/database error.
            if ($verificationChannel !== null && is_string($verificationCode)) {
                $target = (string) ($data[$verificationChannel] ?? '');
                $attemptKey = 'auth:verification:attempt:'.hash('sha256', $verificationChannel.'|'.$target.'|'.$request->ip());
                $attemptIpKey = 'auth:verification:attempt:ip:'.hash('sha256', (string) $request->ip());
                $attemptLimit = config('apizes.limits.auth_verification_attempt', ['max_attempts' => 10, 'decay_seconds' => 600]);
                $attemptIpLimit = config('apizes.limits.auth_verification_code_ip', ['max_attempts' => 30, 'decay_seconds' => 3600]);
                if ($limited = $this->rateLimitResponse(
                    $limiter,
                    [$attemptKey, $attemptIpKey],
                    [$attemptKey => $attemptLimit, $attemptIpKey => $attemptIpLimit],
                    'VERIFICATION_CODE_RATE_LIMITED',
                    '验证码校验尝试过于频繁，请稍后再试'
                )) {
                    return $limited;
                }
                try {
                    $verificationCodes->consume(
                        $verificationChannel,
                        $target,
                        VerificationCodeService::PURPOSE_REGISTER,
                        $verificationCode
                    );
                    $limiter->clear($attemptKey);
                    $limiter->clear($attemptIpKey);
                } catch (VerificationCodeException $exception) {
                    $this->hitRateLimits($limiter, [$attemptKey], $attemptLimit);
                    $limiter->hit($attemptIpKey, max(1, (int) ($attemptIpLimit['decay_seconds'] ?? 600)));
                    throw $exception;
                }
            }

            $user = DB::transaction(function () use ($audit, $data, $verificationChannel) {
                $user = User::query()->create([
                    'username' => $data['username'],
                    'email' => $data['email'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'referral_code' => strtoupper(Str::random(10)),
                    'status' => 'active',
                    'email_verified_at' => $verificationChannel === 'email' ? now() : null,
                    'phone_verified_at' => $verificationChannel === 'phone' ? now() : null,
                ]);
                $roleId = Role::query()->where('code', 'user')->value('id');
                $user->roles()->attach($roleId, ['created_at' => now()]);
                Wallet::query()->create(['user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active']);

                if (! empty($data['referral_code'])) {
                    $referrer = User::query()->where('referral_code', strtoupper($data['referral_code']))->first();
                    if ($referrer) {
                        DB::table('user_referrals')->insert([
                            'referrer_user_id' => $referrer->id, 'referred_user_id' => $user->id,
                            'level' => 1, 'status' => 'active', 'bound_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }

                $audit->recordAs($user, 'auth.register.success', 'user', $user, null, '注册成功');

                return $user;
            });
        } catch (VerificationCodeException $exception) {
            return $this->verificationErrorResponse($exception);
        }

        $this->startBrowserSession($request, $user);

        return ApiResponse::success(['user' => $this->serializeUser($user)], 201);
    }

    public function login(Request $request, AuditService $audit, RateLimiter $limiter)
    {
        $data = $request->validate(['login' => ['required', 'string'], 'password' => ['required', 'string']]);
        $limit = config('apizes.limits.auth_login', ['max_attempts' => 5, 'decay_seconds' => 60]);
        $ipLimit = config('apizes.limits.auth_login_ip', ['max_attempts' => 20, 'decay_seconds' => 300]);
        $throttleKey = $this->loginThrottleKey($request, $data['login']);
        $ipThrottleKey = $this->loginIpThrottleKey($request);
        if ($limited = $this->rateLimitResponse(
            $limiter,
            [$throttleKey, $ipThrottleKey],
            [$throttleKey => $limit, $ipThrottleKey => $ipLimit],
            'AUTH_RATE_LIMITED',
            '登录尝试过于频繁，请稍后再试'
        )) {
            return $limited;
        }
        $user = User::query()->where('username', $data['login'])
            ->orWhere('email', $data['login'])->orWhere('phone', $data['login'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            if ($user) {
                $audit->recordAs($user, 'auth.login.failed', 'user', $user, null, '账号或密码错误');
            } else {
                // Keep failed attempts auditable without creating a user record or
                // persisting the supplied identifier, which may contain PII.
                $audit->recordAs(null, 'auth.login.failed', 'auth', null, null, '账号或密码错误');
            }
            $limiter->hit($throttleKey, (int) $limit['decay_seconds']);
            $limiter->hit($ipThrottleKey, (int) $ipLimit['decay_seconds']);
            throw ValidationException::withMessages(['login' => ['账号或密码错误']]);
        }
        if ($user->status !== 'active') {
            $limiter->clear($throttleKey);
            return ApiResponse::error('ACCOUNT_FROZEN', '账号已被冻结或关闭', 403);
        }

        $limiter->clear($throttleKey);

        return $this->completeLogin($request, $user, $audit);
    }

    private function loginThrottleKey(Request $request, string $login): string
    {
        return 'auth:login:'.hash('sha256', strtolower(trim($login)).'|'.$request->ip());
    }

    private function loginIpThrottleKey(Request $request): string
    {
        return 'auth:login:ip:'.hash('sha256', (string) $request->ip());
    }

    public function forgotPassword(Request $request, AuditService $audit, RateLimiter $limiter)
    {
        $limit = config('apizes.limits.auth_forgot_password', ['max_attempts' => 5, 'decay_seconds' => 600]);
        $rateKey = 'auth:forgot:ip:'.hash('sha256', (string) $request->ip());
        if ($limited = $this->rateLimitResponse(
            $limiter,
            [$rateKey],
            $limit,
            'AUTH_FORGOT_RATE_LIMITED',
            '密码重置申请过于频繁，请稍后再试'
        )) {
            return $limited;
        }
        $this->hitRateLimits($limiter, [$rateKey], $limit);

        $data = $request->validate(['email' => ['required', 'email', 'max:128']]);
        ResetPasswordNotification::createUrlUsing(fn (User $user, string $token): string => url('/reset-password').'?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]));

        Password::broker()->sendResetLink(['email' => $data['email']]);
        $audit->recordAs(null, 'auth.password.requested', 'auth', null, null, '已受理密码重置申请');

        return ApiResponse::success(['accepted' => true]);
    }

    public function resetPassword(Request $request, AuditService $audit, RateLimiter $limiter)
    {
        $limit = config('apizes.limits.auth_reset_password', ['max_attempts' => 5, 'decay_seconds' => 600]);
        $email = mb_strtolower(trim((string) $request->input('email')));
        $rateKeys = [
            'auth:reset:'.hash('sha256', $email.'|'.$request->ip()),
            'auth:reset:ip:'.hash('sha256', (string) $request->ip()),
        ];
        if ($limited = $this->rateLimitResponse(
            $limiter,
            $rateKeys,
            $limit,
            'AUTH_RESET_RATE_LIMITED',
            '密码重置尝试过于频繁，请稍后再试'
        )) {
            return $limited;
        }
        $this->hitRateLimits($limiter, $rateKeys, $limit);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:128'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', new StrongPassword([$request->input('email')])],
        ]);

        $broker = Password::broker();
        $brokerName = (string) config('auth.defaults.passwords', 'users');
        $tokenTable = (string) config("auth.passwords.{$brokerName}.table", 'password_reset_tokens');
        $status = DB::transaction(function () use ($broker, $data, $tokenTable, $audit): string {
            $user = $broker->getUser(['email' => $data['email']]);
            if (! $user) {
                return Password::INVALID_TOKEN;
            }

            $tokenRow = DB::table($tokenTable)
                ->where('email', $user->getEmailForPasswordReset())
                ->lockForUpdate()
                ->first();
            if (! $tokenRow || ! $broker->tokenExists($user, $data['token'])) {
                return Password::INVALID_TOKEN;
            }

            $consumed = DB::table($tokenTable)
                ->where('email', $user->getEmailForPasswordReset())
                ->delete();
            if ($consumed !== 1) {
                return Password::INVALID_TOKEN;
            }

            $user->forceFill(['password' => $data['password']])->save();
            $user->tokens()->delete();
            if ($this->sessionTableExists()) {
                $this->sessionConnection()->table($this->sessionTable())
                    ->where('user_id', $user->id)
                    ->delete();
            }
            $audit->recordAs($user, 'auth.password.reset', 'user', $user, null, '密码重置成功');

            return Password::PASSWORD_RESET;
        });

        if ($status !== Password::PASSWORD_RESET) {
            return ApiResponse::error('PASSWORD_RESET_INVALID', '重置链接无效或已过期', 422);
        }

        return ApiResponse::success(['reset' => true]);
    }

    public function me(Request $request)
    {
        return ApiResponse::success(['user' => $this->serializeUser($request->user())]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }
        if (Auth::guard('web')->check() && $request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // auth:sanctum makes its request guard the default for this request.
            // Session persistence must resolve the logged-out web guard instead
            // of authenticating again from a compatible Bearer token header.
            Auth::shouldUse('web');
            app()->forgetInstance('auth.driver');
        }

        return ApiResponse::success(['logged_out' => true]);
    }

    private function startBrowserSession(Request $request, User $user): void
    {
        if (! $request->hasSession()) {
            return;
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
    }

    private function sessionTable(): string
    {
        return (string) config('session.table', 'sessions');
    }

    private function sessionConnection(): Connection
    {
        return DB::connection(config('session.connection'));
    }

    private function sessionTableExists(): bool
    {
        return $this->sessionConnection()->getSchemaBuilder()->hasTable($this->sessionTable());
    }

    /**
     * Resolve the contact that the registration form intends to verify.
     * A caller may explicitly select a channel; otherwise the presence of a
     * channel-specific code determines it. This permits email and phone to be
     * displayed together while requiring only one verified contact.
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveRegistrationVerificationChannel(array $data): ?string
    {
        $explicit = isset($data['verification_channel'])
            ? strtolower(trim((string) $data['verification_channel']))
            : null;
        if (in_array($explicit, ['email', 'phone'], true)) {
            return $explicit;
        }

        if (! empty($data['email_code']) || (! empty($data['verification_code']) && ! empty($data['email']))) {
            return 'email';
        }
        if (! empty($data['phone_code']) || (! empty($data['verification_code']) && ! empty($data['phone']))) {
            return 'phone';
        }

        // When verification is required and exactly one contact is supplied,
        // report the expected channel in the error rather than accepting an
        // unverified registration.
        if (! empty($data['email']) && empty($data['phone'])) {
            return 'email';
        }
        if (! empty($data['phone']) && empty($data['email'])) {
            return 'phone';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function registrationVerificationCode(array $data, ?string $channel): ?string
    {
        if ($channel === 'email') {
            return isset($data['email_code']) && $data['email_code'] !== ''
                ? (string) $data['email_code']
                : (isset($data['verification_code']) ? (string) $data['verification_code'] : null);
        }
        if ($channel === 'phone') {
            return isset($data['phone_code']) && $data['phone_code'] !== ''
                ? (string) $data['phone_code']
                : (isset($data['verification_code']) ? (string) $data['verification_code'] : null);
        }

        return null;
    }

    private function verificationErrorResponse(VerificationCodeException $exception): JsonResponse
    {
        $response = ApiResponse::error(
            $exception->errorCode,
            $exception->getMessage(),
            $exception->status,
            $exception->details,
        );
        if (isset($exception->details['retry_after'])) {
            $response->header('Retry-After', (string) max(1, (int) $exception->details['retry_after']));
        }

        return $response;
    }

    private function serializeUser(User $user): array
    {
        return [
            'id' => $user->id, 'username' => $user->username, 'email' => $user->email,
            'phone' => $user->phone, 'avatar' => $user->avatar, 'status' => $user->status,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'phone_verified_at' => $user->phone_verified_at?->toISOString(),
            'referral_code' => $user->referral_code,
            'roles' => $user->roles()->orderBy('code')->pluck('code')->all(),
            'permissions' => $user->permissionCodes(),
        ];
    }

    private function completeLogin(Request $request, User $user, AuditService $audit): JsonResponse
    {
        $user->forceFill(['last_login_at' => now()])->save();
        $audit->recordAs($user, 'auth.login.success', 'user', $user, null, '登录成功');
        $this->startBrowserSession($request, $user);

        return ApiResponse::success(['user' => $this->serializeUser($user)]);
    }

    /**
     * @param  array<int, string>  $keys
     * @param  array<string, mixed>|array<string, array<string, mixed>>  $limits
     */
    private function rateLimitResponse(
        RateLimiter $limiter,
        array $keys,
        array $limits,
        string $code,
        string $message
    ): ?JsonResponse {
        $retryAfter = 0;
        foreach ($keys as $key) {
            $limit = isset($limits[$key]) && is_array($limits[$key]) ? $limits[$key] : $limits;
            if ($limiter->tooManyAttempts($key, max(1, (int) ($limit['max_attempts'] ?? 1)))) {
                $retryAfter = max($retryAfter, $limiter->availableIn($key));
            }
        }
        if ($retryAfter < 1) {
            return null;
        }

        return ApiResponse::error($code, $message, 429, ['retry_after' => $retryAfter])
            ->header('Retry-After', (string) $retryAfter);
    }

    /**
     * @param  array<int, string>  $keys
     * @param  array<string, mixed>  $limit
     */
    private function hitRateLimits(RateLimiter $limiter, array $keys, array $limit): void
    {
        foreach ($keys as $key) {
            $limiter->hit($key, max(1, (int) ($limit['decay_seconds'] ?? 60)));
        }
    }
}
