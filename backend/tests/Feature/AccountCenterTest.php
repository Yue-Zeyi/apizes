<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Models\UserIdentityVerification;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AccountCenterTest extends PlatformTestCase
{
    public function test_profile_update_is_validated_and_audited(): void
    {
        $user = $this->createUser('profile_user', 'profile_user@example.com', '13800138001');
        $other = $this->createUser('profile_other', 'profile_other@example.com', '13800138002');

        $this->actingAs($user, 'sanctum')->putJson('/api/account/profile', [
            'email' => $other->email,
            'phone' => 'not-a-phone',
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone']);
        $this->actingAs($user, 'sanctum')->putJson('/api/account/profile', [
            'email' => null,
            'phone' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors(['email', 'phone']);

        $this->actingAs($user, 'sanctum')->putJson('/api/account/profile', [
            'email' => 'updated_profile@example.com',
            'phone' => '13900139000',
        ])->assertOk()
            ->assertJsonPath('data.profile.email', 'updated_profile@example.com')
            ->assertJsonPath('data.profile.phone', '13900139000');

        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $user->id,
            'action' => 'account.profile.update',
        ]);
    }

    public function test_identity_submission_is_encrypted_masked_and_cannot_be_reviewed_twice(): void
    {
        $user = $this->createUser('identity_account', 'identity_account@example.com', '13800138003');
        $plainName = '张三';
        $plainId = '310101199001011234';

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/account/identity', [
            'real_name' => $plainName,
            'id_number' => $plainId,
            'mobile' => '13800138003',
        ])->assertCreated()
            ->assertJsonPath('data.identity.status', 'pending')
            ->assertJsonPath('data.identity.id_number_masked', '3101**********1234');

        $verification = UserIdentityVerification::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame($plainName, Crypt::decryptString($verification->real_name_ciphertext));
        $this->assertSame($plainId, Crypt::decryptString($verification->id_number_ciphertext));
        $this->assertStringNotContainsString($plainName, $verification->real_name_ciphertext);
        $this->assertStringNotContainsString($plainId, $verification->id_number_ciphertext);
        $this->assertStringNotContainsString($plainName, json_encode($response->json(), JSON_UNESCAPED_UNICODE));
        $this->assertStringNotContainsString($plainId, json_encode($response->json(), JSON_UNESCAPED_UNICODE));

        $audit = AuditLog::query()->where('action', 'account.identity.submit')->latest('id')->firstOrFail();
        $auditJson = json_encode([$audit->before_snapshot, $audit->after_snapshot], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($plainName, $auditJson);
        $this->assertStringNotContainsString($plainId, $auditJson);
        $this->assertStringNotContainsString('ciphertext', $auditJson);

        $admin = $this->createUser('identity_reviewer', 'identity_reviewer@example.com', '13800138004', 'admin');
        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/identity-verifications/{$verification->id}/review", [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.status', 'approved');
        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/identity-verifications/{$verification->id}/review", [
            'status' => 'rejected',
            'reject_reason' => '重复审核',
        ])->assertUnprocessable()->assertJsonPath('code', 'IDENTITY_REVIEWED');
        $this->actingAs($user, 'sanctum')->postJson('/api/account/identity', [
            'real_name' => '李四',
            'id_number' => '110101199001011237',
            'mobile' => '13900139000',
        ])->assertUnprocessable()->assertJsonPath('code', 'IDENTITY_ALREADY_APPROVED');
    }

    public function test_identity_review_locks_the_record_inside_the_write_transaction(): void
    {
        $user = $this->createUser('identity_lock_user', 'identity_lock_user@example.com', '13800138101');
        $admin = $this->createUser('identity_lock_admin', 'identity_lock_admin@example.com', '13800138102', 'admin');
        $verification = $this->createPendingIdentity($user, '320101199001011234');
        $baselineLevel = DB::transactionLevel();
        $lockingLevels = [];
        $recordQueries = true;

        DB::listen(function ($event) use (&$lockingLevels, &$recordQueries): void {
            $sql = strtolower(preg_replace('/\s+/', ' ', $event->sql));
            if ($recordQueries
                && str_contains($sql, 'from `user_identity_verifications`')
                && str_contains($sql, 'for update')) {
                $lockingLevels[] = DB::transactionLevel();
            }
        });

        try {
            $response = $this->actingAs($admin, 'sanctum')->putJson(
                "/api/admin/v1/identity-verifications/{$verification->id}/review",
                ['status' => 'approved']
            );
        } finally {
            $recordQueries = false;
        }

        $response->assertOk();
        $this->assertSame([$baselineLevel + 1], $lockingLevels);
    }

    public function test_identity_review_rolls_back_when_the_audit_write_fails(): void
    {
        $user = $this->createUser('identity_audit_user', 'identity_audit_user@example.com', '13800138103');
        $admin = $this->createUser('identity_audit_admin', 'identity_audit_admin@example.com', '13800138104', 'admin');
        $verification = $this->createPendingIdentity($user, '320101199001011235');
        $this->app->instance(AuditService::class, new class extends AuditService
        {
            public function record(
                string $action,
                string $targetType,
                ?Model $target,
                ?array $before = null,
                ?string $remark = null
            ): void {
                throw new RuntimeException('AUDIT_WRITE_FAILED');
            }
        });

        $this->actingAs($admin, 'sanctum')->putJson(
            "/api/admin/v1/identity-verifications/{$verification->id}/review",
            ['status' => 'approved']
        )->assertStatus(500);

        $verification->refresh();
        $this->assertSame('pending', $verification->status);
        $this->assertNull($verification->reviewed_at);
        $this->assertNull($verification->reviewer_user_id);
    }

    public function test_identity_hash_is_unique_across_users_but_a_rejected_owner_can_resubmit(): void
    {
        $owner = $this->createUser('identity_hash_owner', 'identity_hash_owner@example.com', '13800138105');
        $challenger = $this->createUser('identity_hash_other', 'identity_hash_other@example.com', '13800138106');
        $admin = $this->createUser('identity_hash_admin', 'identity_hash_admin@example.com', '13800138107', 'admin');
        $idNumber = '320101199001011236';

        $this->actingAs($owner, 'sanctum')->postJson('/api/account/identity', [
            'real_name' => '原用户', 'id_number' => $idNumber, 'mobile' => '13800138105',
        ])->assertCreated();
        $verification = UserIdentityVerification::query()->where('user_id', $owner->id)->firstOrFail();
        $this->actingAs($admin, 'sanctum')->putJson(
            "/api/admin/v1/identity-verifications/{$verification->id}/review",
            ['status' => 'rejected', 'reject_reason' => '资料需要重新提交']
        )->assertOk();

        $this->actingAs($owner, 'sanctum')->postJson('/api/account/identity', [
            'real_name' => '原用户', 'id_number' => $idNumber, 'mobile' => '13800138105',
        ])->assertCreated()->assertJsonPath('data.identity.status', 'pending');

        $this->actingAs($challenger, 'sanctum')->postJson('/api/account/identity', [
            'real_name' => '其他用户', 'id_number' => $idNumber, 'mobile' => '13800138106',
        ])->assertUnprocessable()->assertJsonPath('code', 'IDENTITY_ID_IN_USE');
        $this->assertDatabaseMissing('user_identity_verifications', ['user_id' => $challenger->id]);
    }

    public function test_user_can_revoke_owned_sessions_but_not_current_or_another_users_session(): void
    {
        $user = $this->createUser('session_user', 'session_user@example.com', '13800138005');
        $otherUser = $this->createUser('session_other', 'session_other@example.com', '13800138006');
        $current = $user->createToken('当前控制台', ['console'], now()->addHours(12));
        $other = $user->createToken('办公电脑', ['console'], now()->addHours(12));
        $foreign = $otherUser->createToken('其他账户', ['console'], now()->addHours(12));

        $security = $this->withToken($current->plainTextToken)->getJson('/api/account/security')->assertOk();
        $sessions = collect($security->json('data.sessions'))->keyBy('id');
        $currentPublicId = 'token_'.$current->accessToken->id;
        $otherPublicId = 'token_'.$other->accessToken->id;
        $foreignPublicId = 'token_'.$foreign->accessToken->id;
        $this->assertTrue($sessions->get($currentPublicId)['is_current']);
        $this->assertFalse($sessions->get($otherPublicId)['is_current']);

        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/account/sessions/'.$foreignPublicId)
            ->assertNotFound();
        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/account/sessions/'.$currentPublicId)
            ->assertUnprocessable()->assertJsonPath('code', 'CURRENT_SESSION_REVOKE_FORBIDDEN');
        $this->withToken($current->plainTextToken)
            ->deleteJson('/api/account/sessions/'.$otherPublicId)
            ->assertOk()->assertJsonPath('data.revoked', true);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $other->accessToken->id]);

        $third = $user->createToken('家用电脑', ['console'], now()->addHours(12));
        $this->withToken($current->plainTextToken)
            ->postJson('/api/account/sessions/revoke-others')
            ->assertOk()->assertJsonPath('data.revoked_count', 1);
        $this->assertDatabaseHas('personal_access_tokens', ['id' => $current->accessToken->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $third->accessToken->id]);
    }

    public function test_browser_sessions_are_opaque_owned_and_revocable_with_device_metadata(): void
    {
        $sessionConnectionName = $this->configureNamedDatabaseSessionConnection();
        $sessionQueryConnections = [];
        $this->listenForSessionQueries($sessionQueryConnections);
        $user = $this->createUser('browser_session_user', 'browser_session@example.com', '13800138008');
        $otherUser = $this->createUser('browser_session_other', 'browser_session_other@example.com', '13800138009');
        $origin = 'http://127.0.0.1:5173';

        $login = $this->withHeader('Origin', $origin)
            ->withHeader('User-Agent', 'Mozilla/5.0 Chrome/140.0 macOS')
            ->postJson('/api/auth/login', [
                'login' => $user->username,
                'password' => 'Secret123!',
            ])->assertOk();
        $sessionCookie = $login->getCookie((string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);
        $currentRawId = (string) $sessionCookie->getValue();
        $this->withCredentials()->withCookie((string) config('session.cookie'), $currentRawId);
        $this->app['auth']->forgetGuards();
        DB::connection($sessionConnectionName)->table('sessions')->insert([
            [
                'id' => 'owned-browser-session-id',
                'user_id' => $user->id,
                'ip_address' => '203.0.113.10',
                'user_agent' => 'Mozilla/5.0 Chrome/139.0 Windows',
                'payload' => 'serialized-session',
                'last_activity' => now()->subMinute()->timestamp,
            ],
            [
                'id' => 'foreign-browser-session-id',
                'user_id' => $otherUser->id,
                'ip_address' => '203.0.113.11',
                'user_agent' => 'Mozilla/5.0 Safari/18.0 macOS',
                'payload' => 'foreign-session',
                'last_activity' => now()->timestamp,
            ],
        ]);

        $sessionQueryConnections = [];
        $security = $this->withHeader('Origin', $origin)
            ->getJson('/api/account/security')
            ->assertOk();
        $this->assertSessionsOnlyUseConnection($sessionQueryConnections, $sessionConnectionName);
        $sessions = collect($security->json('data.sessions'));
        $current = $sessions->firstWhere('is_current', true);
        $owned = $sessions->firstWhere('ip_address', '203.0.113.10');
        $this->assertNotNull($current);
        $this->assertStringStartsWith('session_', $current['id']);
        $this->assertNotSame($currentRawId, $current['id']);
        $this->assertSame('浏览器会话', $current['type_name']);
        $this->assertNotNull($owned);
        $this->assertSame('Chrome · Windows', $owned['device_name']);
        $this->assertArrayHasKey('last_activity_at', $owned);
        $this->assertArrayNotHasKey('payload', $owned);
        $securityJson = json_encode($security->json(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString($currentRawId, $securityJson);
        $this->assertStringNotContainsString('owned-browser-session-id', $securityJson);
        $this->assertStringNotContainsString('serialized-session', $securityJson);

        $foreignPublicId = 'session_'.hash_hmac('sha256', 'foreign-browser-session-id', (string) config('app.key'));
        $sessionQueryConnections = [];
        $this->withHeader('Origin', $origin)
            ->deleteJson('/api/account/sessions/'.$foreignPublicId)
            ->assertNotFound();
        $this->withHeader('Origin', $origin)
            ->deleteJson('/api/account/sessions/'.$current['id'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'CURRENT_SESSION_REVOKE_FORBIDDEN');
        $this->withHeader('Origin', $origin)
            ->deleteJson('/api/account/sessions/'.$owned['id'])
            ->assertOk()
            ->assertJsonPath('data.revoked', true);
        $this->assertSessionsOnlyUseConnection($sessionQueryConnections, $sessionConnectionName);
        $this->assertDatabaseMissing('sessions', ['id' => 'owned-browser-session-id']);

        DB::connection($sessionConnectionName)->table('sessions')->insert([
            'id' => 'second-owned-browser-session-id',
            'user_id' => $user->id,
            'ip_address' => '203.0.113.12',
            'user_agent' => 'Mozilla/5.0 Firefox/141.0 Linux',
            'payload' => 'second-serialized-session',
            'last_activity' => now()->timestamp,
        ]);
        $sessionQueryConnections = [];
        $this->withHeader('Origin', $origin)
            ->postJson('/api/account/sessions/revoke-others')
            ->assertOk()
            ->assertJsonPath('data.revoked_count', 1);
        $this->assertSessionsOnlyUseConnection($sessionQueryConnections, $sessionConnectionName);
        $this->assertDatabaseHas('sessions', ['id' => $currentRawId, 'user_id' => $user->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'second-owned-browser-session-id']);
        $this->assertDatabaseHas('sessions', ['id' => 'foreign-browser-session-id', 'user_id' => $otherUser->id]);
    }

    public function test_password_change_validates_current_password_and_revokes_all_sessions(): void
    {
        $sessionConnectionName = $this->configureNamedDatabaseSessionConnection();
        $sessionQueryConnections = [];
        $this->listenForSessionQueries($sessionQueryConnections);
        $user = $this->createUser('password_account', 'password_account@example.com', '13800138007');
        $otherUser = $this->createUser('password_other', 'password_other@example.com', '13800138010');
        $oldToken = $user->createToken('办公电脑', ['console'], now()->addHours(12));
        $user->createToken('家用电脑', ['console'], now()->addHours(12));
        $origin = 'http://127.0.0.1:5173';

        $login = $this->withHeader('Origin', $origin)->postJson('/api/auth/login', [
            'login' => $user->username,
            'password' => 'Secret123!',
        ])->assertOk();
        $sessionCookie = $login->getCookie((string) config('session.cookie'));
        $this->assertNotNull($sessionCookie);
        $currentRawId = (string) $sessionCookie->getValue();
        $this->withCredentials()->withCookie((string) config('session.cookie'), $currentRawId);
        $this->app['auth']->forgetGuards();
        DB::connection($sessionConnectionName)->table('sessions')->insert([
            [
                'id' => 'password-other-session-id',
                'user_id' => $user->id,
                'ip_address' => '203.0.113.20',
                'user_agent' => 'Mozilla/5.0 Chrome/140.0 Windows',
                'payload' => 'password-other-session',
                'last_activity' => now()->timestamp,
            ],
            [
                'id' => 'password-foreign-session-id',
                'user_id' => $otherUser->id,
                'ip_address' => '203.0.113.21',
                'user_agent' => 'Mozilla/5.0 Safari/18.0 macOS',
                'payload' => 'password-foreign-session',
                'last_activity' => now()->timestamp,
            ],
        ]);

        $this->withHeader('Origin', $origin)->putJson('/api/account/password', [
            'current_password' => 'Wrong123!',
            'password' => 'UpdatedPass2026!',
            'password_confirmation' => 'UpdatedPass2026!',
        ])->assertUnprocessable()->assertJsonPath('code', 'PASSWORD_INVALID');

        $sessionQueryConnections = [];
        $changed = $this->withHeader('Origin', $origin)->putJson('/api/account/password', [
            'current_password' => 'Secret123!',
            'password' => 'UpdatedPass2026!',
            'password_confirmation' => 'UpdatedPass2026!',
        ])->assertOk()
            ->assertJsonPath('data.password_updated', true)
            ->assertJsonPath('data.sessions_revoked', true);
        $this->assertSessionsOnlyUseConnection($sessionQueryConnections, $sessionConnectionName);

        $this->assertGuest('web');
        $this->assertTrue(Hash::check('UpdatedPass2026!', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'password-foreign-session-id', 'user_id' => $otherUser->id]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $oldToken->accessToken->id]);

        $nextCookie = $changed->getCookie((string) config('session.cookie'));
        $this->app['auth']->forgetGuards();
        $this->withCookie(
            (string) config('session.cookie'),
            (string) ($nextCookie?->getValue() ?? $currentRawId)
        )->withHeader('Origin', $origin)
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_UNAUTHENTICATED');

        $this->app['auth']->forgetGuards();
        $this->withToken($oldToken->plainTextToken)
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'AUTH_UNAUTHENTICATED');
    }

    public function test_password_change_uses_the_shared_strong_password_policy(): void
    {
        $user = $this->createUser('account_policy_user', 'account-policy@example.com', '13800138108');

        $this->actingAs($user, 'sanctum')->putJson('/api/account/password', [
            'current_password' => 'Secret123!',
            'password' => 'Weakpass1!',
            'password_confirmation' => 'Weakpass1!',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);

        $this->assertTrue(Hash::check('Secret123!', $user->fresh()->password));
    }

    private function createUser(
        string $username,
        string $email,
        string $phone,
        string $role = 'user'
    ): User {
        $user = User::query()->create([
            'username' => $username,
            'email' => $email,
            'phone' => $phone,
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr(hash('sha256', $username), 0, 12)),
            'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'));

        return $user;
    }

    private function createPendingIdentity(User $user, string $idNumber): UserIdentityVerification
    {
        return UserIdentityVerification::query()->create([
            'user_id' => $user->id,
            'real_name_ciphertext' => Crypt::encryptString('待审核用户'),
            'id_number_ciphertext' => Crypt::encryptString($idNumber),
            'id_number_hash' => hash('sha256', $idNumber),
            'id_number_masked' => substr($idNumber, 0, 4).'**********'.substr($idNumber, -4),
            'mobile_masked' => '138****0000',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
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
            'session.http_only' => true,
            'sanctum.stateful' => ['127.0.0.1:5173'],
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
