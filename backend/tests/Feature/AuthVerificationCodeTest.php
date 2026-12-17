<?php

namespace Tests\Feature;

use App\Models\AuthVerificationCode;
use App\Notifications\VerificationCodeNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use ReflectionProperty;

class AuthVerificationCodeTest extends PlatformTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.env' => 'testing',
            'apizes.security.registration_verification_required' => true,
            'apizes.security.verification_code_ttl_seconds' => 600,
            'apizes.security.verification_code_cooldown_seconds' => 60,
            'apizes.security.verification_code_max_attempts' => 3,
        ]);
        Notification::fake();
    }

    public function test_email_code_is_sent_without_persisting_plaintext_and_registration_consumes_it_once(): void
    {
        $email = 'verify-'.uniqid('', true).'@example.com';
        $ip = '198.51.100.80';
        $sent = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/verification-codes', [
                'contact' => $email,
                'purpose' => 'register',
            ]);

        $sent->assertStatus(202)
            ->assertJsonPath('code', 'OK')
            ->assertJsonPath('data.channel', 'email')
            ->assertJsonPath('data.expires_in', 600)
            ->assertJsonPath('data.cooldown', 60);

        $record = AuthVerificationCode::query()->latest('id')->firstOrFail();
        $this->assertSame('email', $record->channel);
        $this->assertSame('register', $record->purpose);
        $this->assertStringNotContainsString($email, $record->target_hash);
        $this->assertStringNotContainsString($email, $record->code_hash);

        $code = $this->notificationCode();
        $this->assertNotSame('', $code);

        $registered = $this->postJson('/api/auth/register', [
            'username' => 'verified_'.strtolower(Str::random(8)),
            'email' => $email,
            'email_code' => $code,
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ]);
        $registered->assertCreated();
        $this->assertIsString($registered->json('data.user.email_verified_at'));
        $this->assertNotNull($record->fresh()->consumed_at);

        // A consumed code cannot be replayed for another account.
        $this->postJson('/api/auth/register', [
            'username' => 'replay_'.strtolower(Str::random(8)),
            'email' => 'replay-'.uniqid('', true).'@example.com',
            'email_code' => $code,
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'VERIFICATION_CODE_INVALID');
    }

    public function test_invalid_code_is_counted_and_expired_code_is_rejected(): void
    {
        $email = 'invalid-'.uniqid('', true).'@example.com';
        $this->postJson('/api/auth/verification-codes', ['contact' => $email, 'purpose' => 'register'])
            ->assertStatus(202);
        $this->postJson('/api/auth/register', [
            'username' => 'invalid_'.strtolower(Str::random(8)),
            'email' => $email,
            'email_code' => '000000',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'VERIFICATION_CODE_INVALID');
        $this->assertSame(1, (int) AuthVerificationCode::query()->where('target_hash', app(\App\Services\Auth\VerificationCodeService::class)->targetHash('email', strtolower($email), 'register'))->value('attempts'));

        DB::table('auth_verification_codes')->latest('id')->update(['expires_at' => now()->subSecond()]);
        $this->postJson('/api/auth/register', [
            'username' => 'expired_'.strtolower(Str::random(8)),
            'email' => 'expired-'.uniqid('', true).'@example.com',
            'email_code' => '111111',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'VERIFICATION_CODE_INVALID');
    }

    public function test_send_is_rate_limited_and_sms_reports_not_configured(): void
    {
        $email = 'cooldown-'.uniqid('', true).'@example.com';
        $this->postJson('/api/auth/verification-codes', ['contact' => $email, 'purpose' => 'register'])
            ->assertStatus(202);
        $this->postJson('/api/auth/verification-codes', ['contact' => $email, 'purpose' => 'register'])
            ->assertStatus(429)
            ->assertJsonPath('code', 'VERIFICATION_CODE_COOLDOWN')
            ->assertHeader('Retry-After');

        $this->postJson('/api/auth/verification-codes', [
            'channel' => 'phone',
            'target' => '13800138000',
            'purpose' => 'register',
        ])->assertStatus(503)->assertJsonPath('code', 'SMS_NOT_CONFIGURED');
    }

    public function test_non_delivery_mailer_is_rejected_outside_testing(): void
    {
        config([
            'app.env' => 'production',
            'mail.default' => 'log',
        ]);

        $this->postJson('/api/auth/verification-codes', [
            'contact' => 'mail-config-'.uniqid('', true).'@example.com',
            'purpose' => 'register',
        ])->assertStatus(503)->assertJsonPath('code', 'MAIL_NOT_CONFIGURED');
    }

    public function test_production_registration_requires_a_verification_code(): void
    {
        $this->postJson('/api/auth/register', [
            'username' => 'missing_code_'.strtolower(Str::random(8)),
            'email' => 'missing-code-'.uniqid('', true).'@example.com',
            'password' => 'SecurePass2026!',
            'password_confirmation' => 'SecurePass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'VERIFICATION_CODE_REQUIRED');
    }

    private function notificationCode(): string
    {
        $code = '';
        Notification::assertSentOnDemand(VerificationCodeNotification::class, function (VerificationCodeNotification $notification) use (&$code): bool {
            $property = new ReflectionProperty($notification, 'code');
            $property->setAccessible(true);
            $code = (string) $property->getValue($notification);
            return true;
        });

        return $code;
    }
}
