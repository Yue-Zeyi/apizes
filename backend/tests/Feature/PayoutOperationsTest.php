<?php

namespace Tests\Feature;

use App\Models\ApiCallLog;
use App\Models\ApiProduct;
use App\Models\CommissionLedger;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Wallet;
use App\Models\PayoutRequest;
use Illuminate\Support\Facades\Hash;

class PayoutOperationsTest extends PlatformTestCase
{
    public function test_available_commission_can_be_requested_and_marked_paid_by_finance(): void
    {
        $promoter = $this->createUser('payout_promoter', 'distributor');
        $consumer = $this->createUser('payout_consumer', 'user');
        $finance = $this->createUser('finance_user', 'finance');
        $product = ApiProduct::query()->create([
            'code' => 'payout.test', 'name' => '提现测试', 'version' => 'v1', 'endpoint' => '/api/v1/payout/test',
            'default_retail_price' => '0.030000', 'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $call = ApiCallLog::query()->create([
            'request_id' => 'req_payout_test', 'user_id' => $consumer->id, 'product_id' => $product->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'http_status' => 200,
            'result_code' => 'OK', 'status' => 'success', 'selling_amount' => '0.030000',
            'provider_cost' => '0.010000', 'payment_fee' => 0, 'platform_profit' => '0.020000',
            'refund_amount' => 0, 'details_status' => 'none',
        ]);
        $commission = CommissionLedger::query()->create([
            'beneficiary_user_id' => $promoter->id, 'source_user_id' => $consumer->id,
            'source_call_id' => $call->id, 'level' => 1, 'base_amount' => '0.020000',
            'rate' => '0.200000', 'amount' => '0.004000', 'status' => 'available', 'available_at' => now()->subMinute(),
        ]);

        $request = $this->actingAs($promoter, 'sanctum')->postJson('/api/console/v1/payout-requests', [
            'amount' => '0.004000', 'payout_method' => 'alipay', 'payout_account' => 'demo@example.com',
        ]);
        $request->assertCreated()->assertJsonPath('data.status', 'pending');
        $payoutId = $request->json('data.id');
        $this->assertSame('applied', $commission->fresh()->status);
        $this->assertDatabaseHas('payout_request_items', ['payout_request_id' => $payoutId, 'commission_ledger_id' => $commission->id]);

        $this->actingAs($finance, 'sanctum')->putJson('/api/admin/v1/payouts/'.$payoutId.'/review', [
            'action' => 'paid', 'external_trade_no' => 'PAY_DEMO_001', 'remark' => '本地演示打款',
        ])->assertOk()->assertJsonPath('data.status', 'paid');
        $this->assertSame('settled', $commission->fresh()->status);
    }

    public function test_rejected_payout_returns_commissions_to_available(): void
    {
        $promoter = $this->createUser('payout_reject_promoter', 'distributor');
        $consumer = $this->createUser('payout_reject_consumer', 'user');
        $product = ApiProduct::query()->create(['code' => 'payout.reject', 'name' => '拒绝提现', 'version' => 'v1', 'endpoint' => '/api/v1/payout/reject', 'default_retail_price' => '0.030000', 'billing_mode' => 'balance_only', 'status' => 'active']);
        $call = ApiCallLog::query()->create(['request_id' => 'req_payout_reject', 'user_id' => $consumer->id, 'product_id' => $product->id, 'customer_type' => 'retail', 'billing_source' => 'balance', 'http_status' => 200, 'result_code' => 'OK', 'status' => 'success', 'selling_amount' => '0.030000', 'provider_cost' => '0.010000', 'payment_fee' => 0, 'platform_profit' => '0.020000', 'refund_amount' => 0, 'details_status' => 'none']);
        $commission = CommissionLedger::query()->create(['beneficiary_user_id' => $promoter->id, 'source_user_id' => $consumer->id, 'source_call_id' => $call->id, 'level' => 1, 'base_amount' => '0.020000', 'rate' => '0.200000', 'amount' => '0.004000', 'status' => 'available', 'available_at' => now()->subMinute()]);
        $payout = $this->actingAs($promoter, 'sanctum')->postJson('/api/console/v1/payout-requests', ['amount' => '0.004000', 'payout_method' => 'alipay', 'payout_account' => 'demo@example.com'])->json('data');
        $finance = $this->createUser('payout_reject_finance', 'finance');
        $this->actingAs($finance, 'sanctum')->putJson('/api/admin/v1/payouts/'.$payout['id'].'/review', ['action' => 'rejected', 'remark' => '资料不完整'])->assertOk();
        $this->assertSame('available', $commission->fresh()->status);
    }

    public function test_payout_review_rejects_reused_external_trade_number(): void
    {
        $first = $this->createPayoutFixture('firsttradefixture');
        $second = $this->createPayoutFixture('secondtradefixure');
        $finance = $this->createUser('payout_trade_finance', 'finance');
        $this->actingAs($finance, 'sanctum')->putJson('/api/admin/v1/payouts/'.$first['payout']->id.'/review', [
            'action' => 'paid', 'external_trade_no' => 'TRADE_UNIQUE_1',
        ])->assertOk();
        $this->actingAs($finance, 'sanctum')->putJson('/api/admin/v1/payouts/'.$second['payout']->id.'/review', [
            'action' => 'paid', 'external_trade_no' => 'TRADE_UNIQUE_1',
        ])->assertStatus(422)->assertJsonPath('code', 'PAYOUT_TRADE_NO_DUPLICATED');
    }

    public function test_payout_review_requires_admin_console_access_in_addition_to_settlement_permission(): void
    {
        $fixture = $this->createPayoutFixture('payout_console_gate');
        $role = Role::query()->create([
            'code' => 'settlement_without_console',
            'name' => '仅结算权限',
            'is_system' => false,
        ]);
        $role->permissions()->attach(
            Permission::query()->where('code', 'commission.settle')->value('id')
        );
        $reviewer = $this->createUser('settlement_gate_user', $role->code);

        $this->actingAs($reviewer, 'sanctum')->putJson(
            '/api/admin/v1/payouts/'.$fixture['payout']->id.'/review',
            ['action' => 'approved']
        )->assertForbidden()->assertJsonPath('code', 'AUTH_FORBIDDEN');

        $this->assertSame('pending', $fixture['payout']->fresh()->status);
    }

    public function test_health_endpoint_skips_redis_when_no_runtime_driver_uses_it(): void
    {
        config([
            'cache.default' => 'array',
            'queue.default' => 'sync',
            'session.driver' => 'array',
        ]);

        $startedAt = microtime(true);
        $this->getJson('/api/health')->assertOk()
            ->assertJsonPath('data.database', 'ok')
            ->assertJsonPath('data.redis', 'disabled');

        $this->assertLessThan(1.0, microtime(true) - $startedAt);
    }

    private function createUser(string $username, string $role): User
    {
        $user = User::query()->create([
            'username' => $username, 'email' => $username.'@example.com', 'password' => Hash::make('Secret123!'),
            'referral_code' => strtoupper(substr($username, 0, 16)), 'status' => 'active',
        ]);
        $user->roles()->attach(Role::query()->where('code', $role)->value('id'), ['created_at' => now()]);
        Wallet::query()->create(['user_id' => $user->id, 'balance' => 0, 'frozen_balance' => 0, 'currency' => 'CNY', 'status' => 'active']);
        return $user;
    }

    private function createPayoutFixture(string $prefix): array
    {
        $promoter = $this->createUser(substr($prefix, 0, 10).'p_'.random_int(100, 999), 'distributor');
        $consumer = $this->createUser(substr($prefix, 0, 10).'c_'.random_int(100, 999), 'user');
        $product = ApiProduct::query()->create([
            'code' => $prefix, 'name' => $prefix, 'version' => 'v1', 'endpoint' => '/api/v1/'.$prefix,
            'default_retail_price' => '0.030000', 'billing_mode' => 'balance_only', 'status' => 'active',
        ]);
        $call = ApiCallLog::query()->create([
            'request_id' => 'req_'.$prefix, 'user_id' => $consumer->id, 'product_id' => $product->id,
            'customer_type' => 'retail', 'billing_source' => 'balance', 'http_status' => 200,
            'result_code' => 'OK', 'status' => 'success', 'selling_amount' => '0.030000',
            'provider_cost' => '0.010000', 'payment_fee' => 0, 'platform_profit' => '0.020000', 'refund_amount' => 0,
            'details_status' => 'none',
        ]);
        $commission = CommissionLedger::query()->create([
            'beneficiary_user_id' => $promoter->id, 'source_user_id' => $consumer->id, 'source_call_id' => $call->id,
            'level' => 1, 'base_amount' => '0.020000', 'rate' => '0.200000', 'amount' => '0.004000',
            'status' => 'available', 'available_at' => now()->subMinute(),
        ]);
        $payout = $this->actingAs($promoter, 'sanctum')->postJson('/api/console/v1/payout-requests', [
            'amount' => '0.004000', 'payout_method' => 'alipay', 'payout_account' => $prefix.'@example.com',
        ])->json('data');
        return ['payout' => PayoutRequest::query()->findOrFail($payout['id']), 'commission' => $commission];
    }
}
