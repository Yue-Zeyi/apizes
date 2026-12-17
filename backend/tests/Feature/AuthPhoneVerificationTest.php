<?php

namespace Tests\Feature;

use App\Models\AuthVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class AuthPhoneVerificationTest extends PlatformTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.env' => 'testing',
            'apizes.security.registration_verification_required' => true,
            'apizes.security.verification_code_ttl_seconds' => 600,
            'apizes.security.verification_code_cooldown_seconds' => 60,
            'apizes.sms.enabled' => true,
            'apizes.sms.provider' => 'custom_http',
            // ProviderUrlSafety explicitly permits the reserved example.com
            // namespace in the test environment while production remains
            // fail-closed for unresolved/private hosts.
            'apizes.sms.endpoint' => 'https://example.com/sms/send',
            'apizes.sms.custom_method' => 'POST',
            'apizes.sms.custom_headers' => [],
            'apizes.sms.custom_query' => [],
            'apizes.sms.custom_body' => [
                'mobile' => '${phone}',
                'verify_code' => '${code}',
            ],
            'apizes.sms.template_param' => 'code',
            'apizes.sms.phone_param' => 'phone',
        ]);

        Notification::fake();
    }

    public function test_phone_code_can_be_sent_and_consumed_during_registration(): void
    {
        Http::fake([
            'https://example.com/*' => Http::response(['success' => true], 200),
        ]);

        $phone = '1380013'.random_int(1000, 9999);
        $ip = '198.51.100.'.random_int(10, 220);
        $sent = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/verification-codes', [
                'channel' => 'phone',
                'target' => $phone,
                'purpose' => 'register',
            ]);

        $sent->assertStatus(202)
            ->assertJsonPath('code', 'OK')
            ->assertJsonPath('data.channel', 'phone')
            ->assertJsonPath('data.target_masked', substr($phone, 0, 3).'****'.substr($phone, -4));

        $providerCode = null;
        Http::assertSent(function (\Illuminate\Http\Client\Request $request) use (&$providerCode): bool {
            $body = json_decode($request->body(), true);
            $providerCode = is_array($body) ? ($body['verify_code'] ?? null) : null;
            return is_string($providerCode) && preg_match('/^\d{6}$/', $providerCode) === 1;
        });
        $this->assertIsString($providerCode);

        $username = 'phone_'.strtolower(Str::random(10));
        $registered = $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/auth/register', [
                'username' => $username,
                'phone' => $phone,
                'phone_code' => $providerCode,
                'password' => 'SecurePass2026!',
                'password_confirmation' => 'SecurePass2026!',
            ]);

        $registered->assertCreated()
            ->assertJsonPath('data.user.phone', $phone);

        $user = User::query()->where('username', $username)->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $record = AuthVerificationCode::query()
            ->where('channel', 'phone')
            ->latest('id')
            ->firstOrFail();
        $this->assertNotNull($record->consumed_at);
        $this->assertStringNotContainsString((string) $providerCode, (string) $record->code_hash);
    }
}
