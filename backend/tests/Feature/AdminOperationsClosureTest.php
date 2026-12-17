<?php

namespace Tests\Feature;

use App\Http\Controllers\AdminController;
use App\Models\ApiProduct;
use App\Models\ApiCallLog;
use App\Models\PayoutRequest;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletLedger;
use App\Models\RechargeOrder;
use App\Services\Audit\AuditService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminOperationsClosureTest extends PlatformTestCase
{
    public function test_role_options_reflect_the_current_actors_assignment_scope(): void
    {
        $admin = $this->createUser('role_options_admin', 'admin');
        $superAdmin = $this->createUser('role_options_super', 'super_admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['code' => 'super_admin', 'assignable' => false])
            ->assertJsonFragment(['code' => 'operator', 'assignable' => true]);

        $this->actingAs($superAdmin, 'sanctum')->getJson('/api/admin/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['code' => 'super_admin', 'assignable' => true]);
    }

    public function test_high_privilege_role_assignment_is_controlled_by_permission_instead_of_actor_role_name(): void
    {
        $assignmentRole = Role::query()->create([
            'code' => 'custom_role_assigner',
            'name' => '自定义角色分配员',
            'description' => '通过可配置权限授予高权限角色',
            'is_system' => false,
        ]);
        $assignmentRole->permissions()->attach(DB::table('permissions')
            ->whereIn('code', ['admin.console.access', 'user.manage', 'access.system_role.assign'])
            ->pluck('id')->all(), ['created_at' => now()]);
        $actor = $this->createUser('permission_role_assigner', 'custom_role_assigner');
        $target = $this->createUser('permission_role_target', 'user');

        $this->actingAs($actor, 'sanctum')->getJson('/api/admin/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['code' => 'super_admin', 'assignable' => true]);

        $this->actingAs($actor, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'roles' => ['super_admin'],
        ])->assertOk()->assertJsonFragment(['code' => 'super_admin']);
    }

    public function test_role_assignment_cannot_delegate_permissions_the_actor_does_not_own(): void
    {
        $managerRole = Role::query()->create([
            'code' => 'limited_user_manager',
            'name' => '受限用户管理员',
            'description' => '只能授予自己拥有的权限组合',
            'is_system' => false,
        ]);
        $managerRole->permissions()->attach(DB::table('permissions')
            ->whereIn('code', ['admin.console.access', 'user.manage'])
            ->pluck('id')->all(), ['created_at' => now()]);
        $escalatedRole = Role::query()->create([
            'code' => 'custom_system_operator',
            'name' => '自定义系统运营',
            'description' => '包含用户管理员未拥有的系统配置权限',
            'is_system' => false,
        ]);
        $escalatedRole->permissions()->attach(DB::table('permissions')
            ->whereIn('code', ['admin.console.access', 'system.settings'])
            ->pluck('id')->all(), ['created_at' => now()]);
        $actor = $this->createUser('limited_role_actor', 'limited_user_manager');
        $target = $this->createUser('limited_role_target', 'user');

        $this->actingAs($actor, 'sanctum')->getJson('/api/admin/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['code' => 'custom_system_operator', 'assignable' => false]);

        $this->actingAs($actor, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'roles' => ['custom_system_operator'],
        ])->assertForbidden()->assertJsonPath('code', 'ROLE_ASSIGNMENT_FORBIDDEN');

        $this->assertSame(['user'], $target->fresh()->roles()->pluck('code')->all());
    }

    public function test_user_role_updates_block_privilege_escalation_and_unsafe_self_changes(): void
    {
        $admin = $this->createUser('guarded_admin', 'admin');
        $superAdmin = $this->createUser('guarded_super', 'super_admin');
        $target = $this->createUser('guarded_target', 'user');

        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'roles' => ['super_admin'],
        ])->assertForbidden();

        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/users/{$admin->id}", [
            'status' => 'frozen',
        ])->assertUnprocessable();

        $this->actingAs($superAdmin, 'sanctum')->putJson("/api/admin/v1/users/{$superAdmin->id}", [
            'roles' => ['admin'],
        ])->assertUnprocessable();

        $this->actingAs($superAdmin, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'status' => 'active',
            'roles' => ['operator', 'finance'],
        ])->assertOk()
            ->assertJsonFragment(['code' => 'operator'])
            ->assertJsonFragment(['code' => 'finance']);

        $this->assertDatabaseHas('audit_logs', [
            'operator_user_id' => $superAdmin->id,
            'action' => 'user.update',
            'target_type' => 'user',
            'target_id' => $target->id,
        ]);
    }

    public function test_user_roles_cannot_be_empty(): void
    {
        $superAdmin = $this->createUser('empty_role_super', 'super_admin');
        $target = $this->createUser('empty_role_target', 'user');

        $this->actingAs($superAdmin, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'roles' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('roles');
    }

    public function test_limited_manager_cannot_freeze_or_demote_a_target_with_higher_permissions(): void
    {
        $manager = $this->createUser('scope_manager', 'admin');
        $target = $this->createUser('scope_super_target', 'super_admin');

        $this->actingAs($manager, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'status' => 'frozen',
        ])->assertForbidden()->assertJsonPath('code', 'USER_SCOPE_FORBIDDEN');

        $this->actingAs($manager, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'roles' => ['admin'],
        ])->assertForbidden()->assertJsonPath('code', 'USER_SCOPE_FORBIDDEN');

        $this->assertSame('active', $target->fresh()->status);
        $this->assertSame(['super_admin'], $target->fresh()->roles()->pluck('code')->all());
    }

    public function test_users_can_be_filtered_by_keyword_status_and_role(): void
    {
        $admin = $this->createUser('filter_admin', 'admin');
        $matching = $this->createUser('filter_operator', 'operator', 'matched@example.com', '13800138001');
        $this->createUser('filter_finance', 'finance', 'other@example.com', '13800138002', 'frozen');

        $response = $this->actingAs($admin, 'sanctum')->getJson(
            '/api/admin/v1/users?keyword=matched%40example.com&status=active&role=operator'
        )->assertOk()->assertJsonCount(1, 'data.data');

        $response->assertJsonPath('data.data.0.id', $matching->id)
            ->assertJsonPath('data.data.0.roles.0.code', 'operator');
    }

    public function test_finance_can_adjust_user_wallet_with_accurate_ledger_and_idempotency(): void
    {
        $finance = $this->createUser('wallet_adjust_finance', 'finance');
        $customer = $this->createUser('wallet_adjust_customer', 'user');

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '10.500000', 'reason' => '活动赠送',
        ], ['Idempotency-Key' => 'wallet-adjust-test-1'])
            ->assertOk()
            ->assertJsonPath('data.balance_before', '0.000000')
            ->assertJsonPath('data.balance_after', '10.500000')
            ->assertJsonPath('data.replay', false);

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '10.500000', 'reason' => '重复请求',
        ], ['Idempotency-Key' => 'wallet-adjust-test-1'])
            ->assertOk()->assertJsonPath('data.replay', true);

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '-2.250000', 'reason' => '人工冲正',
        ], ['Idempotency-Key' => 'wallet-adjust-test-2'])
            ->assertOk()->assertJsonPath('data.balance_before', '10.500000')
            ->assertJsonPath('data.balance_after', '8.250000');

        $this->assertSame(2, WalletLedger::query()->where('user_id', $customer->id)->where('entry_type', 'adjust')->count());
        $this->assertDatabaseHas('wallet_ledger', [
            'user_id' => $customer->id, 'idempotency_key' => 'wallet-adjust-test-2',
            'balance_before' => '10.500000', 'balance_after' => '8.250000',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'wallet.adjust', 'target_type' => 'wallet']);
    }

    public function test_wallet_adjustment_obeys_frozen_balance_and_permission_boundary(): void
    {
        $finance = $this->createUser('wallet_frozen_finance', 'finance');
        $operator = $this->createUser('wallet_frozen_operator', 'operator');
        $customer = $this->createUser('wallet_frozen_customer', 'user');
        $customer->wallet->update(['balance' => '5.000000', 'frozen_balance' => '4.000000']);
        $this->assertTrue($finance->fresh()->hasPermission('wallet.adjust'));

        $this->actingAs($finance, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '-2.000000', 'reason' => '超过可用余额',
        ], ['Idempotency-Key' => 'wallet-adjust-test-3'])
            ->assertUnprocessable()->assertJsonPath('code', 'WALLET_ADJUSTMENT_BELOW_FROZEN');

        $this->actingAs($operator, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '1.000000', 'reason' => '无权限操作',
        ], ['Idempotency-Key' => 'wallet-adjust-test-4'])->assertForbidden();
    }

    public function test_wallet_adjustment_rolls_back_when_audit_write_fails(): void
    {
        $admin = $this->createUser('wallet_audit_admin', 'admin');
        $customer = $this->createUser('wallet_audit_customer', 'user');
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

        $this->actingAs($admin, 'sanctum')->postJson("/api/admin/v1/users/{$customer->id}/wallet-adjustments", [
            'amount' => '4.000000', 'reason' => '审计失败回滚',
        ], ['Idempotency-Key' => 'wallet-adjust-test-audit-fail'])
            ->assertStatus(500);

        $this->assertSame('0.000000', $customer->wallet->fresh()->balance);
        $this->assertDatabaseMissing('wallet_ledger', ['idempotency_key' => 'wallet-adjust-test-audit-fail']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'wallet.adjust']);
    }

    public function test_user_list_and_detail_include_operational_account_data(): void
    {
        $admin = $this->createUser('account_data_admin', 'admin');
        $customer = $this->createUser('account_data_customer', 'user');
        $customer->wallet->update(['balance' => '7.250000']);
        ApiCallLog::query()->create([
            'request_id' => 'req_account_data', 'user_id' => $customer->id, 'product_id' => $this->createProduct('account.data')->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'status' => 'success', 'result_code' => 'OK',
            'selling_amount' => '1.250000', 'provider_cost' => '0.500000', 'payment_fee' => '0.000000', 'platform_profit' => '0.750000', 'refund_amount' => '0.000000', 'details_status' => 'none',
        ]);

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/users?keyword=account_data_customer')
            ->assertOk()->assertJsonPath('data.data.0.wallet.balance', '7.250000')
            ->assertJsonPath('data.data.0.stats.calls_total', 1)
            ->assertJsonPath('data.data.0.stats.spend_amount', '1.250000');
        $this->actingAs($admin, 'sanctum')->getJson("/api/admin/v1/users/{$customer->id}")
            ->assertOk()->assertJsonPath('data.user.id', $customer->id)
            ->assertJsonStructure(['data' => ['user', 'wallet_ledger', 'audits']]);
    }

    public function test_user_update_rolls_back_when_the_audit_write_fails(): void
    {
        $admin = $this->createUser('atomic_user_admin', 'admin');
        $target = $this->createUser('atomic_user_target', 'user');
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

        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/users/{$target->id}", [
            'status' => 'frozen',
            'roles' => ['operator'],
        ])->assertStatus(500);

        $target->refresh();
        $this->assertSame('active', $target->status);
        $this->assertSame(['user'], $target->roles()->pluck('code')->all());
    }

    public function test_user_update_checks_role_assignment_permission_inside_the_write_transaction(): void
    {
        $superAdmin = $this->createUser('transaction_super', 'super_admin');
        $target = $this->createUser('transaction_target', 'user');
        $baselineLevel = DB::transactionLevel();
        $authorizationQueryLevels = [];
        $recordQueries = true;
        DB::listen(function ($event) use (&$authorizationQueryLevels, &$recordQueries, $superAdmin): void {
            if ($recordQueries
                && str_contains($event->sql, 'from `permissions`')
                && str_contains($event->sql, 'inner join `role_permissions`')
                && in_array($superAdmin->id, $event->bindings, true)) {
                $authorizationQueryLevels[] = DB::transactionLevel();
            }
        });

        try {
            $response = $this->invokeUserUpdate($superAdmin, $target, ['roles' => ['operator']]);
        } finally {
            $recordQueries = false;
        }

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([$baselineLevel + 1], $authorizationQueryLevels);
    }

    public function test_user_update_locks_actor_and_target_in_primary_key_order(): void
    {
        $superAdmin = $this->createUser('locking_super', 'super_admin');
        $target = $this->createUser('locking_target', 'user');
        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->invokeUserUpdate($superAdmin, $target, ['status' => 'frozen']);

        $queries = collect(DB::getQueryLog())->pluck('query')->map(
            fn (string $query) => strtolower(preg_replace('/\s+/', ' ', $query))
        );
        DB::disableQueryLog();
        $lockingQuery = $queries->first(fn (string $query) => str_contains($query, 'from `users`')
            && str_contains($query, 'for update'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($lockingQuery);
        $this->assertStringContainsString('where `id` in (?, ?)', $lockingQuery);
        $this->assertStringContainsString('order by `id` asc', $lockingQuery);
    }

    public function test_provider_options_and_routes_expose_display_data_without_secret_values(): void
    {
        $admin = $this->createUser('provider_options_admin', 'admin');
        $product = $this->createProduct('provider.options');
        $provider = $this->createProvider('provider_options');

        $credentialResponse = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $provider->id,
            'name' => '生产凭证',
            'credentials' => ['app_key' => 'visible-key', 'app_secret' => 'never-return-this'],
            'status' => 'active',
        ])->assertCreated();
        $credentialId = $credentialResponse->json('data.id');

        $options = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/provider-options')
            ->assertOk()
            ->assertJsonFragment(['id' => $product->id, 'name' => $product->name])
            ->assertJsonFragment(['id' => $provider->id, 'name' => $provider->name])
            ->assertJsonFragment(['id' => $credentialId, 'credential_keys' => ['app_key', 'app_secret']]);
        $this->assertStringNotContainsString('never-return-this', $options->getContent());

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/routes', [
            'product_id' => $product->id,
            'provider_id' => $provider->id,
            'credential_id' => $credentialId,
            'priority' => 10,
            'cost_price' => '0.010000',
            'timeout_ms' => 3000,
            'retry_limit' => 1,
            'config' => ['adapter' => 'mock'],
            'status' => 'active',
        ])->assertCreated();

        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/routes')
            ->assertOk()
            ->assertJsonPath('data.data.0.product.name', $product->name)
            ->assertJsonPath('data.data.0.provider.name', $provider->name)
            ->assertJsonPath('data.data.0.credential.name', '生产凭证');
    }

    public function test_route_credentials_must_belong_to_the_selected_provider(): void
    {
        $admin = $this->createUser('route_integrity_admin', 'admin');
        $product = $this->createProduct('route.integrity');
        $providerA = $this->createProvider('route_integrity_a');
        $providerB = $this->createProvider('route_integrity_b');
        $credentialId = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $providerB->id,
            'name' => '错误供应商凭证',
            'credentials' => ['token' => 'secret-token'],
            'status' => 'active',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/routes', [
            'product_id' => $product->id,
            'provider_id' => $providerA->id,
            'credential_id' => $credentialId,
            'priority' => 10,
            'cost_price' => '0.010000',
            'timeout_ms' => 3000,
            'retry_limit' => 0,
            'config' => [],
            'status' => 'active',
        ])->assertUnprocessable()->assertJsonValidationErrors('credential_id');
    }

    public function test_credential_metadata_update_preserves_the_encrypted_secret_payload(): void
    {
        $admin = $this->createUser('credential_preserve_admin', 'admin');
        $provider = $this->createProvider('credential_preserve');
        $credentialId = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $provider->id,
            'name' => '原凭证名称',
            'credentials' => ['client_id' => 'demo-id', 'client_secret' => 'demo-secret'],
            'status' => 'active',
        ])->assertCreated()->json('data.id');
        $before = DB::table('provider_credentials')->where('id', $credentialId)->value('credentials_encrypted');

        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/provider-credentials/{$credentialId}", [
            'name' => '更新后的名称',
            'status' => 'inactive',
        ])->assertOk()
            ->assertJsonPath('data.name', '更新后的名称')
            ->assertJsonMissing(['demo-secret']);

        $this->assertSame($before, DB::table('provider_credentials')->where('id', $credentialId)->value('credentials_encrypted'));
    }

    public function test_credential_provider_cannot_be_changed_after_creation(): void
    {
        $admin = $this->createUser('credential_owner_admin', 'admin');
        $providerA = $this->createProvider('credential_owner_a');
        $providerB = $this->createProvider('credential_owner_b');
        $credentialId = $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $providerA->id,
            'name' => '固定归属凭证',
            'credentials' => ['token' => 'fixed-owner-secret'],
            'status' => 'active',
        ])->assertCreated()->json('data.id');

        $this->actingAs($admin, 'sanctum')->putJson("/api/admin/v1/provider-credentials/{$credentialId}", [
            'provider_id' => $providerB->id,
            'name' => '尝试改绑',
        ])->assertUnprocessable()->assertJsonValidationErrors('provider_id');

        $this->assertDatabaseHas('provider_credentials', [
            'id' => $credentialId,
            'provider_id' => $providerA->id,
            'name' => '固定归属凭证',
        ]);
    }

    public function test_credential_audit_snapshots_never_store_or_return_secret_material(): void
    {
        $admin = $this->createUser('credential_audit_admin', 'admin');
        $provider = $this->createProvider('credential_audit');

        $this->actingAs($admin, 'sanctum')->postJson('/api/admin/v1/provider-credentials', [
            'provider_id' => $provider->id,
            'name' => '审计脱敏凭证',
            'credentials' => ['app_key' => 'audit-key', 'app_secret' => 'audit-secret-value'],
            'status' => 'active',
        ])->assertCreated();

        $storedSnapshot = (string) DB::table('audit_logs')
            ->where('action', 'api.provider.credential.create')
            ->value('after_snapshot');
        $credential = ProviderCredential::query()->where('name', '审计脱敏凭证')->firstOrFail();
        $this->assertArrayNotHasKey('credentials_encrypted', $credential->toArray());
        $this->assertStringNotContainsString('audit-secret-value', $storedSnapshot);
        $this->assertStringNotContainsString('ciphertext', $storedSnapshot);
        $this->assertStringNotContainsString('credentials_encrypted', $storedSnapshot);

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/v1/audits')->assertOk();
        $this->assertStringNotContainsString('audit-secret-value', $response->getContent());
        $this->assertStringNotContainsString('ciphertext', $response->getContent());
        $this->assertStringNotContainsString('credentials_encrypted', $response->getContent());
    }

    public function test_operations_dashboard_uses_aggregate_series_and_bounded_operational_details(): void
    {
        $operator = $this->createUser('dashboard_operator', 'operator');
        $customer = $this->createUser('dashboard_customer', 'user');
        $product = $this->createProduct('dashboard.metrics');
        $healthyProvider = $this->createProvider('dashboard_healthy');
        $unhealthyProvider = $this->createProvider('dashboard_unhealthy');
        $unhealthyProvider->update(['health_status' => 'unhealthy']);
        DB::table('api_product_providers')->insert([
            'product_id' => $product->id,
            'provider_id' => $healthyProvider->id,
            'priority' => 10,
            'cost_price' => '0.010000',
            'timeout_ms' => 3000,
            'retry_limit' => 0,
            'config' => json_encode(['adapter' => 'mock']),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->insertDailyCallStats($product->id, now()->subDay()->toDateString(), 4, 4, '0.400000', '0.240000');
        $this->insertDailyCallStats($product->id, now()->toDateString(), 10, 8, '1.500000', '0.500000');

        PayoutRequest::query()->create([
            'request_no' => 'PO_DASHBOARD_PENDING',
            'user_id' => $customer->id,
            'amount' => '1.000000',
            'fee' => '0.000000',
            'payout_method' => 'alipay',
            'payout_account_masked' => 'de***@example.com',
            'status' => 'pending',
        ]);
        ApiCallLog::query()->create([
            'request_id' => 'req_dashboard_failure',
            'user_id' => $customer->id,
            'product_id' => $product->id,
            'provider_id' => $unhealthyProvider->id,
            'customer_type' => 'retail',
            'billing_source' => 'balance',
            'http_status' => 502,
            'result_code' => 'UPSTREAM_FAILED',
            'status' => 'failed',
            'selling_amount' => '0.000000',
            'provider_cost' => '0.000000',
            'payment_fee' => '0.000000',
            'platform_profit' => '0.000000',
            'refund_amount' => '0.000000',
            'details_status' => 'none',
            'error_message' => 'upstream unavailable',
        ]);

        $response = $this->actingAs($operator, 'sanctum')
            ->getJson('/api/admin/v1/dashboard?range=7')
            ->assertOk()
            ->assertJsonCount(7, 'data.trend')
            ->assertJsonPath('data.metrics.calls_today', 10)
            ->assertJsonPath('data.metrics.revenue_today', '1.500000')
            ->assertJsonPath('data.metrics.profit_today', '0.500000')
            ->assertJsonPath('data.metrics.success_rate_today', 80)
            ->assertJsonPath('data.metrics.pending_payouts', 1)
            ->assertJsonPath('data.metrics.unhealthy_providers', 1)
            ->assertJsonPath('data.recent_failures.0.status', 'failed')
            ->assertJsonPath('data.recent_failures.0.product_name', $product->name);

        $response->assertJsonFragment([
            'date' => now()->subDays(2)->toDateString(),
            'total_calls' => 0,
            'revenue' => '0.000000',
            'profit' => '0.000000',
        ])->assertJsonFragment([
            'id' => $healthyProvider->id,
            'route_count' => 1,
        ]);

        $this->actingAs($operator, 'sanctum')->getJson('/api/admin/v1/dashboard?range=30')
            ->assertOk()->assertJsonCount(30, 'data.trend');
        $this->actingAs($operator, 'sanctum')->getJson('/api/admin/v1/dashboard?range=14')
            ->assertUnprocessable()->assertJsonValidationErrors('range');
    }

    public function test_normal_users_cannot_access_the_operations_dashboard(): void
    {
        $user = $this->createUser('dashboard_normal_user', 'user');

        $this->actingAs($user, 'sanctum')->getJson('/api/admin/v1/dashboard?range=7')
            ->assertForbidden();
    }

    public function test_finance_can_list_and_refund_paid_recharge_once(): void
    {
        $finance = $this->createUser('recharge_finance', 'finance');
        $customer = $this->createUser('recharge_customer', 'user');
        $order = RechargeOrder::query()->create([
            'order_no' => 'RO_TEST_REFUND', 'user_id' => $customer->id, 'amount' => '10.000000',
            'payment_fee' => '0.000000', 'payment_method' => 'demo', 'status' => 'paid',
            'external_trade_no' => 'DEMO_REFUND', 'paid_at' => now(),
        ]);
        app(\App\Services\Billing\WalletService::class)->change($customer->id, '10.000000', 'recharge', 'recharge:'.$order->id, 'recharge_order', $order->id, '测试充值');

        $this->actingAs($finance, 'sanctum')->getJson('/api/admin/v1/recharge-orders')->assertOk()->assertJsonPath('data.data.0.order_no', 'RO_TEST_REFUND');
        $this->actingAs($finance, 'sanctum')->postJson('/api/admin/v1/recharge-orders/'.$order->id.'/refund', ['reason' => '用户申请退款'])
            ->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->assertSame('0.000000', $customer->wallet->fresh()->balance);
        $this->actingAs($finance, 'sanctum')->postJson('/api/admin/v1/recharge-orders/'.$order->id.'/refund', ['reason' => '重复退款'])
            ->assertUnprocessable();
    }

    private function createUser(
        string $username,
        string $role,
        ?string $email = null,
        ?string $phone = null,
        string $status = 'active'
    ): User {
        $user = User::query()->create([
            'username' => $username,
            'email' => $email ?? $username.'@example.com',
            'phone' => $phone,
            'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr(hash('sha256', $username), 0, 16)),
            'status' => $status,
        ]);
        $roleId = Role::query()->where('code', $role)->value('id');
        $user->roles()->attach($roleId, ['created_at' => now()]);
        if (in_array($role, ['finance', 'admin', 'super_admin'], true)) {
            $walletAdjustId = DB::table('permissions')->where('code', 'wallet.adjust')->value('id');
            if ($walletAdjustId) {
                DB::table('role_permissions')->updateOrInsert(
                    ['role_id' => $roleId, 'permission_id' => $walletAdjustId],
                    ['created_at' => now()]
                );
            }
        }
        Wallet::query()->create([
            'user_id' => $user->id,
            'balance' => '0.000000',
            'frozen_balance' => '0.000000',
            'currency' => 'CNY',
            'status' => 'active',
        ]);

        return $user;
    }

    private function invokeUserUpdate(User $actor, User $target, array $payload)
    {
        $this->actingAs($actor, 'sanctum');
        $request = Request::create("/api/admin/v1/users/{$target->id}", 'PUT', $payload);
        $request->setUserResolver(fn () => $actor);

        return app(AdminController::class)->updateUser($request, $target, app(AuditService::class));
    }

    private function createProduct(string $code): ApiProduct
    {
        return ApiProduct::query()->create([
            'code' => $code,
            'name' => str_replace('.', ' ', $code),
            'version' => 'v1',
            'endpoint' => '/api/v1/'.str_replace('.', '/', $code),
            'default_retail_price' => '0.030000',
            'billing_mode' => 'balance_only',
            'status' => 'active',
        ]);
    }

    private function createProvider(string $code): Provider
    {
        return Provider::query()->create([
            'code' => $code,
            'name' => str_replace('_', ' ', $code),
            'base_url' => 'https://'.$code.'.example.com',
            'status' => 'active',
            'health_status' => 'healthy',
        ]);
    }

    private function insertDailyCallStats(
        int $productId,
        string $date,
        int $total,
        int $success,
        string $revenue,
        string $profit
    ): void {
        DB::table('api_call_daily_stats')->insert([
            'stat_date' => $date,
            'product_id' => $productId,
            'customer_type' => 'retail',
            'total_calls' => $total,
            'success_calls' => $success,
            'failed_calls' => $total - $success,
            'refunded_calls' => 0,
            'selling_amount' => $revenue,
            'provider_cost' => '0.100000',
            'payment_fee' => '0.000000',
            'platform_profit' => $profit,
            'updated_at' => now(),
        ]);
    }
}
