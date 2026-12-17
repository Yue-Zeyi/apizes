<?php

namespace App\Services\Billing;

use App\Jobs\RebuildDailyStats;
use App\Models\ApiPackage;
use App\Models\PackageOrder;
use App\Models\PackageQuotaLedger;
use App\Models\ApiProduct;
use App\Models\User;
use App\Models\UserPackage;
use App\Models\WalletLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;
use RuntimeException;

class PackageOrderService
{
    public function __construct(private readonly WalletService $wallets)
    {
    }

    public function purchaseWithWallet(User $user, ApiPackage $package, int $quantity, string $idempotencyKey): PackageOrder
    {
        $idempotencyKey = trim($idempotencyKey);
        if (! $this->isPurchasable($package)) {
            throw new RuntimeException('PACKAGE_INACTIVE');
        }
        if ($quantity < 1 || $quantity > 100 || $idempotencyKey === '' || strlen($idempotencyKey) > 96) {
            throw new RuntimeException('REQUEST_INVALID');
        }

        return DB::transaction(function () use ($user, $package, $quantity, $idempotencyKey) {
            $ledgerKey = 'package_buy:'.$user->id.':'.$idempotencyKey;
            $existing = WalletLedger::query()->where('idempotency_key', $ledgerKey)->first();
            if ($existing) {
                $previous = PackageOrder::query()->findOrFail($existing->reference_id);
                if ((int) $previous->package_id !== (int) $package->id
                    || (int) $previous->quantity !== $quantity
                    || $previous->payment_method !== 'wallet') {
                    throw new RuntimeException('REQUEST_DUPLICATED');
                }
                return $previous;
            }

            $amount = bcmul((string) $package->sale_price, (string) $quantity, 6);
            $units = (int) $package->total_units * $quantity;
            $order = PackageOrder::query()->create([
                'order_no' => 'PO'.now()->format('Ymd').strtoupper(Str::random(14)),
                'user_id' => $user->id, 'package_id' => $package->id, 'product_id' => $package->product_id,
                'package_code_snapshot' => $package->code, 'package_name_snapshot' => $package->name,
                'unit_price' => $package->sale_price, 'quantity' => $quantity, 'total_units' => $units,
                'validity_days' => $package->validity_days, 'total_amount' => $amount,
                'payment_fee' => '0.000000', 'payment_method' => 'wallet', 'status' => 'pending',
            ]);
            $this->wallets->change($user->id, bcsub('0.000000', $amount, 6), 'consume', $ledgerKey, 'package_order', $order->id, '购买 API 套餐');
            $order->forceFill(['status' => 'paid', 'paid_at' => now()])->save();

            $this->grant($order);
            return $order;
        }, 3);
    }

    public function createExternal(User $user, ApiPackage $package, int $quantity, string $paymentMethod, ?string $idempotencyKey = null): PackageOrder
    {
        if (! $this->isPurchasable($package)) {
            throw new RuntimeException('PACKAGE_INACTIVE');
        }
        if ($quantity < 1 || $quantity > 100 || ! in_array($paymentMethod, ['alipay', 'wechat'], true)) {
            throw new RuntimeException('REQUEST_INVALID');
        }

        $amount = bcmul((string) $package->sale_price, (string) $quantity, 6);
        $idempotencyKey = trim((string) ($idempotencyKey ?: Str::ulid()));
        if (strlen($idempotencyKey) > 96) {
            throw new RuntimeException('REQUEST_INVALID');
        }

        try {
            return DB::transaction(function () use ($user, $package, $quantity, $paymentMethod, $amount, $idempotencyKey) {
            $existing = PackageOrder::query()->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->package_id !== (int) $package->id
                    || (int) $existing->quantity !== $quantity
                    || $existing->payment_method !== $paymentMethod) {
                    throw new RuntimeException('REQUEST_DUPLICATED');
                }
                return $existing;
            }
            return PackageOrder::query()->create([
                'order_no' => 'PO'.now()->format('Ymd').strtoupper(Str::random(14)),
                'user_id' => $user->id, 'idempotency_key' => $idempotencyKey,
                'package_id' => $package->id, 'product_id' => $package->product_id,
                'package_code_snapshot' => $package->code, 'package_name_snapshot' => $package->name,
                'unit_price' => $package->sale_price, 'quantity' => $quantity,
                'total_units' => (int) $package->total_units * $quantity,
                'validity_days' => $package->validity_days, 'total_amount' => $amount,
                'payment_fee' => '0.000000', 'payment_method' => $paymentMethod, 'status' => 'pending',
            ]);
            }, 3);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() !== '23000') {
                throw $exception;
            }
            $existing = PackageOrder::query()->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)->firstOrFail();
            if ((int) $existing->package_id !== (int) $package->id
                || (int) $existing->quantity !== $quantity
                || $existing->payment_method !== $paymentMethod) {
                throw new RuntimeException('REQUEST_DUPLICATED');
            }
            return $existing;
        }
    }

    public function confirmExternalPayment(PackageOrder $order, string $externalTradeNo, string $paymentFee, ?string $paidAmount = null): PackageOrder
    {
        $externalTradeNo = trim($externalTradeNo);
        if ($externalTradeNo === '') {
            throw new RuntimeException('PAYMENT_TRADE_NO_REQUIRED');
        }
        return DB::transaction(function () use ($order, $externalTradeNo, $paymentFee, $paidAmount) {
            $locked = PackageOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === 'paid' && $locked->external_trade_no === $externalTradeNo) {
                if (bccomp((string) $locked->payment_fee, (string) $paymentFee, 6) !== 0
                    || ($paidAmount !== null && bccomp((string) $locked->total_amount, (string) $paidAmount, 6) !== 0)) {
                    throw new RuntimeException('PAYMENT_CALLBACK_MISMATCH');
                }
                return $locked;
            }
            if ($locked->status !== 'pending' || $locked->payment_method === 'wallet') {
                throw new RuntimeException('ORDER_STATE_INVALID');
            }
            if ($paidAmount !== null && bccomp((string) $locked->total_amount, (string) $paidAmount, 6) !== 0) {
                throw new RuntimeException('PAYMENT_AMOUNT_MISMATCH');
            }
            if (PackageOrder::query()->where('external_trade_no', $externalTradeNo)->where('id', '<>', $locked->id)->exists()) {
                throw new RuntimeException('PAYMENT_TRADE_NO_DUPLICATED');
            }

            $locked->forceFill([
                'status' => 'paid',
                'external_trade_no' => $externalTradeNo,
                'payment_fee' => $paymentFee,
                'paid_at' => now(),
            ])->save();
            $this->grant($locked);

            return $locked;
        }, 3);
    }

    public function refundUnused(PackageOrder $order, int $operatorUserId, string $reason): PackageOrder
    {
        $refunded = DB::transaction(function () use ($order, $operatorUserId, $reason) {
            $locked = PackageOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status === 'refunded') {
                return $locked;
            }
            if ($locked->status !== 'paid') {
                throw new RuntimeException('ORDER_STATE_INVALID');
            }

            $entitlement = UserPackage::query()->where('order_id', $locked->id)->lockForUpdate()->firstOrFail();
            $adjusted = PackageQuotaLedger::query()->where('user_package_id', $entitlement->id)
                ->whereNotIn('entry_type', ['grant'])->exists();
            if ($adjusted || (int) $entitlement->available_units !== (int) $entitlement->total_units) {
                throw new RuntimeException('PACKAGE_ALREADY_USED');
            }

            $available = (int) $entitlement->available_units;
            $entitlement->available_units = 0;
            $entitlement->refunded_units = $available;
            $entitlement->status = 'refunded';
            $entitlement->assertInvariant();
            $entitlement->save();

            PackageQuotaLedger::query()->create([
                'user_package_id' => $entitlement->id, 'user_id' => $entitlement->user_id,
                'product_id' => $entitlement->product_id, 'order_id' => $locked->id,
                'entry_type' => 'refund', 'units' => -$available,
                'available_before' => $available, 'available_after' => 0,
                'reserved_before' => 0, 'reserved_after' => 0,
                'consumed_before' => 0, 'consumed_after' => 0,
                'expired_before' => 0, 'expired_after' => 0,
                'refunded_before' => 0, 'refunded_after' => $available,
                'allocated_revenue' => 0, 'allocated_payment_fee' => 0,
                'idempotency_key' => 'package_refund:'.$locked->id,
                'operator_user_id' => $operatorUserId, 'reason' => $reason, 'created_at' => now(),
            ]);
            if ($locked->payment_method === 'wallet') {
                $this->wallets->change(
                    $locked->user_id,
                    (string) $locked->total_amount,
                    'refund',
                    'package_refund:'.$locked->id,
                    'package_order',
                    $locked->id,
                    $reason,
                );
            }
            $locked->forceFill(['status' => 'refunded', 'refunded_at' => now()])->save();

            return $locked;
        }, 3);

        $dates = array_unique([
            $refunded->paid_at->toDateString(),
            $refunded->refunded_at->toDateString(),
        ]);
        foreach ($dates as $date) {
            RebuildDailyStats::dispatch($date);
        }

        return $refunded;
    }

    private function grant(PackageOrder $order): UserPackage
    {
        $existing = UserPackage::query()->where('order_id', $order->id)->first();
        if ($existing) {
            return $existing;
        }

        $entitlement = UserPackage::query()->create([
            'entitlement_no' => 'UP'.now()->format('Ymd').strtoupper(Str::random(14)),
            'order_id' => $order->id, 'user_id' => $order->user_id, 'package_id' => $order->package_id,
            'product_id' => $order->product_id, 'package_name_snapshot' => $order->package_name_snapshot,
            'paid_amount' => $order->total_amount, 'payment_fee' => $order->payment_fee, 'total_units' => $order->total_units,
            'available_units' => $order->total_units, 'reserved_units' => 0, 'consumed_units' => 0,
            'expired_units' => 0, 'refunded_units' => 0,
            'unit_revenue' => bcdiv((string) $order->total_amount, (string) $order->total_units, 6),
            'unit_payment_fee' => bcdiv((string) $order->payment_fee, (string) $order->total_units, 6),
            'effective_at' => now(), 'expires_at' => now()->addDays($order->validity_days), 'status' => 'active',
        ]);
        $entitlement->assertInvariant();
        PackageQuotaLedger::query()->create([
            'user_package_id' => $entitlement->id, 'user_id' => $order->user_id,
            'product_id' => $order->product_id, 'order_id' => $order->id,
            'entry_type' => 'grant', 'units' => $order->total_units,
            'available_before' => 0, 'available_after' => $order->total_units,
            'reserved_before' => 0, 'reserved_after' => 0,
            'consumed_before' => 0, 'consumed_after' => 0,
            'expired_before' => 0, 'expired_after' => 0,
            'refunded_before' => 0, 'refunded_after' => 0,
            'allocated_revenue' => 0, 'allocated_payment_fee' => 0,
            'idempotency_key' => 'package_grant:'.$order->id, 'created_at' => now(),
        ]);

        return $entitlement;
    }

    private function isPurchasable(ApiPackage $package): bool
    {
        if ($package->status !== 'active') {
            return false;
        }

        return ApiProduct::query()
            ->whereKey($package->product_id)
            ->where('status', 'active')
            ->exists();
    }
}
