<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

class AuthFlowTest extends PlatformTestCase
{
    public function test_security_policy_endpoint_exposes_the_authoritative_password_requirements(): void
    {
        $this->getJson('/api/auth/security-policy')
            ->assertOk()
            ->assertJsonPath('data.password.min_length', 12)
            ->assertJsonPath('data.password.max_length', 128)
            ->assertJsonPath('data.password.require_lowercase', true)
            ->assertJsonPath('data.password.require_uppercase', true)
            ->assertJsonPath('data.password.require_number', true)
            ->assertJsonPath('data.password.require_symbol', true)
            ->assertJsonPath('data.password.forbid_account_identifiers', true);
    }

    public function test_registration_uses_the_strong_password_policy_and_rejects_account_identifiers(): void
    {
        $this->postJson('/api/auth/register', [
            'username' => 'weak_policy_user',
            'email' => 'weak-policy@example.com',
            'password' => 'Weakpass1!',
            'password_confirmation' => 'Weakpass1!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/register', [
            'username' => 'policy_user',
            'email' => 'policy-user@example.com',
            'password' => 'Policy_user123!',
            'password_confirmation' => 'Policy_user123!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->postJson('/api/auth/register', [
            'username' => 'strong_policy_user',
            'email' => 'strong-policy@example.com',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ])->assertCreated();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.register.success',
            'target_type' => 'user',
        ]);
    }

    public function test_reset_password_uses_the_same_strong_password_policy(): void
    {
        $user = User::query()->create([
            'username' => 'reset_policy_user',
            'email' => 'reset-policy@example.com',
            'password' => Hash::make('ExistingPass2026!'),
            'referral_code' => 'RESETPOLICY',
            'status' => 'active',
        ]);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'Weakpass1!',
            'password_confirmation' => 'Weakpass1!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertTrue(Hash::check('ExistingPass2026!', $user->fresh()->password));
    }

    public function test_login_ip_limit_blocks_password_spraying_across_different_accounts(): void
    {
        config([
            'apizes.limits.auth_login' => ['max_attempts' => 20, 'decay_seconds' => 60],
            'apizes.limits.auth_login_ip' => ['max_attempts' => 2, 'decay_seconds' => 60],
        ]);
        $ip = '198.51.100.31';
        RateLimiter::clear('auth:login:ip:'.hash('sha256', $ip));

        foreach (['spray_one', 'spray_two', 'spray_three'] as $username) {
            User::query()->create([
                'username' => $username,
                'email' => $username.'@example.com',
                'password' => Hash::make('ExistingPass2026!'),
                'referral_code' => strtoupper($username),
                'status' => 'active',
            ]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/login', ['login' => 'spray_one', 'password' => 'wrong'])
            ->assertUnprocessable();
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/login', ['login' => 'spray_two', 'password' => 'wrong'])
            ->assertUnprocessable();
        $limited = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/login', ['login' => 'spray_three', 'password' => 'wrong']);

        $limited->assertStatus(429)->assertJsonPath('code', 'AUTH_RATE_LIMITED');
        $this->assertNotEmpty($limited->headers->get('Retry-After'));
    }

    public function test_registration_forgot_and_reset_endpoints_are_independently_rate_limited(): void
    {
        config([
            'apizes.limits.auth_register' => ['max_attempts' => 1, 'decay_seconds' => 60],
            'apizes.limits.auth_forgot_password' => ['max_attempts' => 1, 'decay_seconds' => 60],
            'apizes.limits.auth_reset_password' => ['max_attempts' => 1, 'decay_seconds' => 60],
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.32'])
            ->postJson('/api/auth/register', [
                'username' => 'rate_register_one',
                'email' => 'rate-register-one@example.com',
                'password' => 'SecurePass2026!',
                'password_confirmation' => 'SecurePass2026!',
            ])->assertCreated();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.32'])
            ->postJson('/api/auth/register', [
                'username' => 'rate_register_two',
                'email' => 'rate-register-two@example.com',
                'password' => 'SecurePass2026!',
                'password_confirmation' => 'SecurePass2026!',
            ])->assertStatus(429)->assertJsonPath('code', 'AUTH_REGISTER_RATE_LIMITED');

        Notification::fake();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.33'])
            ->postJson('/api/auth/forgot-password', ['email' => 'known@example.com'])
            ->assertOk();
        $forgotLimited = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.33'])
            ->postJson('/api/auth/forgot-password', ['email' => 'unknown@example.com']);
        $forgotLimited->assertStatus(429)->assertJsonPath('code', 'AUTH_FORGOT_RATE_LIMITED');
        $this->assertNotEmpty($forgotLimited->headers->get('Retry-After'));

        $resetPayload = [
            'email' => 'missing@example.com',
            'token' => 'invalid-token',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ];
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.34'])
            ->postJson('/api/auth/reset-password', $resetPayload)
            ->assertUnprocessable();
        $resetLimited = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.34'])
            ->postJson('/api/auth/reset-password', $resetPayload);
        $resetLimited->assertStatus(429)->assertJsonPath('code', 'AUTH_RESET_RATE_LIMITED');
        $this->assertNotEmpty($resetLimited->headers->get('Retry-After'));
    }

    public function test_unauthenticated_api_requests_return_json_without_accept_header(): void
    {
        $this->get('/api/console/v1/market/categories')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_UNAUTHENTICATED')
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_login_rejects_brute_force_attempts_and_clears_after_success(): void
    {
        config(['apizes.limits.auth_login' => ['max_attempts' => 2, 'decay_seconds' => 60]]);
        $user = User::query()->create([
            'username' => 'throttle_user',
            'email' => 'throttle@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'THROTTLE1',
            'status' => 'active',
        ]);
        $key = 'auth:login:'.hash('sha256', 'throttle_user|127.0.0.1');
        RateLimiter::clear($key);

        $this->postJson('/api/auth/login', ['login' => $user->username, 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['login' => $user->username, 'password' => 'wrong'])->assertUnprocessable();
        $limited = $this->postJson('/api/auth/login', ['login' => $user->username, 'password' => 'wrong']);
        $limited->assertStatus(429)->assertJsonPath('code', 'AUTH_RATE_LIMITED');
        $this->assertNotEmpty($limited->headers->get('Retry-After'));

        RateLimiter::clear($key);
        $this->postJson('/api/auth/login', ['login' => $user->username, 'password' => 'Secret123!'])->assertOk();
        $this->postJson('/api/auth/login', ['login' => $user->username, 'password' => 'wrong'])->assertUnprocessable();
    }

    public function test_user_can_register_login_and_receive_permissions(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'username' => 'new_developer',
            'email' => 'new@example.com',
            'phone' => '13800138000',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.user.username', 'new_developer')
            ->assertJsonStructure(['data' => ['user' => ['roles', 'permissions']]])
            ->assertJsonMissingPath('data.token');

        $this->assertDatabaseHas('wallets', ['user_id' => $response->json('data.user.id')]);
        $this->assertNotEmpty($response->json('data.user.roles'));

        $login = $this->postJson('/api/auth/login', [
            'login' => 'new_developer',
            'password' => 'SecurePass2026!',
        ]);

        $login->assertOk()
            ->assertJsonStructure(['data' => ['user']])
            ->assertJsonMissingPath('data.token');
    }

    public function test_browser_login_uses_an_http_only_session_without_authorization_header(): void
    {
        config([
            'session.driver' => 'file',
            'session.http_only' => true,
            'sanctum.stateful' => ['127.0.0.1:5173'],
        ]);
        $user = User::query()->create([
            'username' => 'cookie_user',
            'email' => 'cookie@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'COOKIE01',
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        $origin = 'http://127.0.0.1:5173';

        $this->withHeader('Origin', $origin)->get('/sanctum/csrf-cookie')->assertNoContent();
        $beforeSessionId = app('session')->getId();
        $login = $this->withHeader('Origin', $origin)->postJson('/api/auth/login', [
            'login' => $user->username,
            'password' => 'Secret123!',
        ]);

        $login->assertOk()->assertJsonMissingPath('data.token');
        $sessionCookie = $login->getCookie((string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);
        $this->assertTrue($sessionCookie->isHttpOnly());
        $this->assertNotSame($beforeSessionId, app('session')->getId());
        $this->assertAuthenticatedAs($user, 'web');

        $this->app['auth']->forgetGuards();
        $this->withCredentials()
            ->withCookie((string) config('session.cookie'), (string) $sessionCookie->getValue())
            ->withHeader('Origin', $origin)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('data.user.id', $user->id);
    }

    public function test_logout_clears_database_session_user_metadata_and_authentication(): void
    {
        config([
            'session.driver' => 'database',
            'session.table' => 'sessions',
            'session.http_only' => true,
            'sanctum.stateful' => ['127.0.0.1:5173'],
        ]);
        $user = User::query()->create([
            'username' => 'logout_cookie_user',
            'email' => 'logout-cookie@example.com',
            'phone' => '13800138014',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'LOGOUT01',
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        $origin = 'http://127.0.0.1:5173';

        $login = $this->withHeader('Origin', $origin)->postJson('/api/auth/login', [
            'login' => $user->username,
            'password' => 'Secret123!',
        ])->assertOk();
        $sessionCookie = $login->getCookie((string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);
        $this->assertDatabaseHas('sessions', [
            'id' => (string) $sessionCookie->getValue(),
            'user_id' => $user->id,
        ]);

        $this->app['auth']->forgetGuards();
        $logout = $this->withCredentials()
            ->withCookie((string) config('session.cookie'), (string) $sessionCookie->getValue())
            ->withHeader('Origin', $origin)
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true);

        $anonymousCookie = $logout->getCookie((string) config('session.cookie'));
        $this->assertNotNull($anonymousCookie);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', [
            'id' => (string) $anonymousCookie->getValue(),
            'user_id' => null,
        ]);

        $this->app['auth']->forgetGuards();
        $this->withCookie((string) config('session.cookie'), (string) $anonymousCookie->getValue())
            ->withHeader('Origin', $origin)
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_cookie_logout_cannot_rebind_the_anonymous_session_from_a_bearer_token(): void
    {
        config([
            'session.driver' => 'database',
            'session.table' => 'sessions',
            'session.http_only' => true,
            'sanctum.stateful' => ['127.0.0.1:5173'],
        ]);
        $cookieUser = User::query()->create([
            'username' => 'mixed_cookie_user',
            'email' => 'mixed-cookie@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'MIXCOOKIE1',
            'status' => 'active',
        ]);
        $bearerUser = User::query()->create([
            'username' => 'mixed_bearer_user',
            'email' => 'mixed-bearer@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'MIXBEARER1',
            'status' => 'active',
        ]);
        $cookieUser->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        $bearerUser->roles()->attach(Role::query()->where('code', 'user')->value('id'));
        $bearerToken = $bearerUser->createToken('兼容令牌', ['console'], now()->addHours(12));
        $origin = 'http://127.0.0.1:5173';

        $login = $this->withHeader('Origin', $origin)->postJson('/api/auth/login', [
            'login' => $cookieUser->username,
            'password' => 'Secret123!',
        ])->assertOk();
        $sessionCookie = $login->getCookie((string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);

        // Model a fresh production request where auth:sanctum becomes the
        // default guard instead of reusing the login request's web guard.
        $this->app['auth']->forgetGuards();
        $this->app->forgetInstance('auth.driver');
        $logout = $this->withCredentials()
            ->withCookie((string) config('session.cookie'), (string) $sessionCookie->getValue())
            ->withHeaders([
                'Origin' => $origin,
                'Authorization' => 'Bearer '.$bearerToken->plainTextToken,
            ])
            ->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJsonPath('data.logged_out', true);

        $anonymousCookie = $logout->getCookie((string) config('session.cookie'));
        $this->assertNotNull($anonymousCookie);
        $this->assertDatabaseHas('sessions', [
            'id' => (string) $anonymousCookie->getValue(),
            'user_id' => null,
        ]);
        $this->assertDatabaseMissing('sessions', [
            'id' => (string) $anonymousCookie->getValue(),
            'user_id' => $bearerUser->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $bearerToken->accessToken->id,
            'tokenable_id' => $bearerUser->id,
        ]);
    }

    public function test_registration_accepts_either_email_or_phone_and_rejects_neither(): void
    {
        $password = ['password' => 'SecurePass2026!', 'password_confirmation' => 'SecurePass2026!'];

        $this->postJson('/api/auth/register', [
            'username' => 'phone_only',
            'phone' => '13800138001',
            ...$password,
        ])->assertCreated()
            ->assertJsonPath('data.user.email', null)
            ->assertJsonPath('data.user.phone', '13800138001');

        $this->postJson('/api/auth/register', [
            'username' => 'email_only',
            'email' => 'email-only@example.com',
            ...$password,
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'email-only@example.com')
            ->assertJsonPath('data.user.phone', null);

        $this->postJson('/api/auth/register', [
            'username' => 'missing_contact',
            ...$password,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone']);
    }

    public function test_forgot_password_response_does_not_enumerate_accounts(): void
    {
        Notification::fake();
        $user = User::query()->create([
            'username' => 'forgot_user',
            'email' => 'forgot@example.com',
            'phone' => '13800138002',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'FORGOT01',
            'status' => 'active',
        ]);

        $known = $this->postJson('/api/auth/forgot-password', ['email' => $user->email]);
        $unknown = $this->postJson('/api/auth/forgot-password', ['email' => 'absent@example.com']);

        $known->assertOk()->assertJsonPath('code', 'OK')->assertJsonPath('data.accepted', true);
        $unknown->assertOk()->assertJsonPath('code', 'OK')->assertJsonPath('data.accepted', true);
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $this->assertSame($known->json('data'), $unknown->json('data'));
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $query = [];
            parse_str((string) parse_url($mail->actionUrl, PHP_URL_QUERY), $query);

            $this->assertSame('/reset-password', parse_url($mail->actionUrl, PHP_URL_PATH));
            $this->assertSame($user->email, $query['email'] ?? null);
            $this->assertSame($notification->token, $query['token'] ?? null);

            return true;
        });
    }

    public function test_valid_reset_token_changes_password(): void
    {
        $sessionConnectionName = $this->configureNamedDatabaseSessionConnection();
        $sessionQueryConnections = [];
        $this->listenForSessionQueries($sessionQueryConnections);
        $user = User::query()->create([
            'username' => 'reset_user',
            'email' => 'reset@example.com',
            'phone' => '13800138003',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'RESET001',
            'status' => 'active',
        ]);
        $otherUser = User::query()->create([
            'username' => 'reset_other_user',
            'email' => 'reset-other@example.com',
            'phone' => '13800138013',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'RESET002',
            'status' => 'active',
        ]);
        $oldToken = $user->createToken('重置前令牌', ['console'], now()->addHours(12));
        DB::connection($sessionConnectionName)->table('sessions')->insert([
            [
                'id' => 'reset-user-session-id',
                'user_id' => $user->id,
                'ip_address' => '203.0.113.30',
                'user_agent' => 'Mozilla/5.0 Chrome/140.0 Windows',
                'payload' => 'reset-user-session',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'reset-foreign-session-id',
                'user_id' => $otherUser->id,
                'ip_address' => '203.0.113.31',
                'user_agent' => 'Mozilla/5.0 Safari/18.0 macOS',
                'payload' => 'reset-foreign-session',
                'last_activity' => now()->timestamp,
            ],
        ]);
        $token = Password::broker()->createToken($user);

        $sessionQueryConnections = [];
        $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'UpdatedPass2026!',
            'password_confirmation' => 'UpdatedPass2026!',
        ])->assertOk()->assertJsonPath('data.reset', true);
        $this->assertSessionsOnlyUseConnection($sessionQueryConnections, $sessionConnectionName);

        $this->assertTrue(Hash::check('UpdatedPass2026!', $user->fresh()->password));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldToken->accessToken->id]);
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'reset-foreign-session-id', 'user_id' => $otherUser->id]);
    }

    public function test_used_reset_token_cannot_be_replayed(): void
    {
        $user = User::query()->create([
            'username' => 'replay_user',
            'email' => 'replay@example.com',
            'phone' => '13800138004',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'REPLAY01',
            'status' => 'active',
        ]);
        $token = Password::broker()->createToken($user);
        $payload = [
            'email' => $user->email,
            'token' => $token,
            'password' => 'UpdatedPass2026!',
            'password_confirmation' => 'UpdatedPass2026!',
        ];

        $this->postJson('/api/auth/reset-password', $payload)->assertOk();
        $this->postJson('/api/auth/reset-password', [
            ...$payload,
            'password' => 'RetrySecure2026!',
            'password_confirmation' => 'RetrySecure2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'PASSWORD_RESET_INVALID');

        $this->assertTrue(Hash::check('UpdatedPass2026!', $user->fresh()->password));
    }

    public function test_reset_token_is_consumed_before_password_update_events_can_replay_it(): void
    {
        $user = User::query()->create([
            'username' => 'atomic_reset_user',
            'email' => 'atomic-reset@example.com',
            'phone' => '13800138005',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'ATOMIC01',
            'status' => 'active',
        ]);
        $token = Password::broker()->createToken($user);
        $replayResponse = null;
        $replayAttempted = false;

        User::updated(function (User $updatedUser) use ($user, $token, &$replayResponse, &$replayAttempted): void {
            if ($updatedUser->id !== $user->id || $replayAttempted) {
                return;
            }
            $replayAttempted = true;
            $replayResponse = $this->postJson('/api/auth/reset-password', [
                'email' => $user->email,
                'token' => $token,
                'password' => 'ReplayedPass2026!',
                'password_confirmation' => 'ReplayedPass2026!',
            ]);
        });

        $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'AtomicPass2026!',
            'password_confirmation' => 'AtomicPass2026!',
        ])->assertOk();

        $this->assertNotNull($replayResponse);
        $replayResponse->assertUnprocessable()->assertJsonPath('code', 'PASSWORD_RESET_INVALID');
        $this->assertTrue(Hash::check('AtomicPass2026!', $user->fresh()->password));
    }

    public function test_expired_reset_token_is_rejected(): void
    {
        $user = User::query()->create([
            'username' => 'expired_reset_user',
            'email' => 'expired-reset@example.com',
            'phone' => '13800138006',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'EXPIRED1',
            'status' => 'active',
        ]);
        $token = Password::broker()->createToken($user);
        DB::table('password_reset_tokens')
            ->where('email', $user->email)
            ->update(['created_at' => now()->subMinutes(61)]);

        $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'ExpiredPass2026!',
            'password_confirmation' => 'ExpiredPass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'PASSWORD_RESET_INVALID');

        $this->assertTrue(Hash::check('Secret123!', $user->fresh()->password));
    }

    public function test_frozen_user_cannot_login(): void
    {
        User::query()->create([
            'username' => 'frozen_user',
            'email' => 'frozen@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'FROZEN01',
            'status' => 'frozen',
        ]);

        $this->postJson('/api/auth/login', [
            'login' => 'frozen_user',
            'password' => 'Secret123!',
        ])->assertStatus(403)->assertJsonPath('code', 'ACCOUNT_FROZEN');
    }

    public function test_unknown_login_attempt_is_recorded_without_a_user_subject(): void
    {
        $this->postJson('/api/auth/login', [
            'login' => 'does_not_exist',
            'password' => 'Secret123!',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.login.failed',
            'target_type' => 'auth',
            'target_id' => null,
            'operator_user_id' => null,
        ]);
    }

    public function test_permission_middleware_rejects_normal_user(): void
    {
        $user = User::query()->create([
            'username' => 'plain_user',
            'email' => 'plain@example.com',
            'password' => Hash::make('Secret123!'),
            'referral_code' => 'PLAIN001',
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));

        $this->actingAs($user)
            ->postJson('/api/admin/v1/products', [])
            ->assertForbidden()
            ->assertJsonPath('code', 'AUTH_FORBIDDEN');
    }

    public function test_console_call_permission_does_not_grant_admin_call_access(): void
    {
        $user = User::query()->create([
            'username' => 'call_viewer', 'email' => 'call_viewer@example.com',
            'password' => Hash::make('Secret123!'), 'referral_code' => 'CALLVIEW', 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', 'user')->value('id'));

        $this->actingAs($user, 'sanctum')->getJson('/api/admin/v1/calls')
            ->assertForbidden()->assertJsonPath('code', 'AUTH_FORBIDDEN');
    }

    private function configureNamedDatabaseSessionConnection(): string
    {
        $connectionName = 'session_testing';
        $defaultConnectionName = (string) config('database.default');
        config([
            "database.connections.{$connectionName}" => config("database.connections.{$defaultConnectionName}"),
            'session.driver' => 'database',
            'session.connection' => $connectionName,
            'session.table' => 'sessions',
        ]);
        $defaultConnection = DB::connection($defaultConnectionName);
        DB::connection($connectionName)
            ->setPdo($defaultConnection->getPdo())
            ->setReadPdo($defaultConnection->getReadPdo());

        return $connectionName;
    }

    private function listenForSessionQueries(array &$connections): void
    {
        DB::listen(function ($event) use (&$connections): void {
            $sql = strtolower($event->sql);
            if (str_contains($sql, 'sessions') || str_contains($sql, 'information_schema.tables')) {
                $connections[] = $event->connectionName;
            }
        });
    }

    private function assertSessionsOnlyUseConnection(array $connections, string $expected): void
    {
        $this->assertNotEmpty($connections);
        $this->assertSame([$expected], array_values(array_unique($connections)));
    }
}
