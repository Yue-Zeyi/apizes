<?php

namespace App\Http\Controllers;

use App\Models\PackageOrder;
use App\Models\PaymentAttempt;
use App\Models\RechargeOrder;
use App\Services\Payments\PaymentResult;
use App\Services\Payments\PaymentSettlementService;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Provider-neutral payment callback boundary.
 *
 * Payment SDKs should translate their signed callback into this contract. The
 * platform never trusts a browser or an admin form to settle production money.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $channel, PaymentSettlementService $settlements)
    {
        if (! in_array($channel, ['alipay', 'wechat'], true)) {
            return ApiResponse::error('PAYMENT_CHANNEL_UNSUPPORTED', '支付渠道不受支持', 404);
        }
        if (! config('apizes.payments.bridge_enabled', false)) {
            return ApiResponse::error('PAYMENT_BRIDGE_DISABLED', '支付桥接回调已关闭', 503);
        }

        $data = $request->validate([
            'type' => ['required', Rule::in(['package', 'recharge'])],
            'order_no' => ['required', 'string', 'max:64'],
            'external_trade_no' => ['required', 'string', 'max:128'],
            'amount' => ['required', 'decimal:0,6', 'min:0'],
            'payment_fee' => ['nullable', 'decimal:0,6', 'min:0'],
            'timestamp' => ['required', 'integer'],
            'signature' => ['required', 'string', 'max:128'],
        ]);

        if (! $this->validSignature($channel, $data)) {
            return ApiResponse::error('PAYMENT_SIGNATURE_INVALID', '支付回调签名无效或已过期', 401);
        }

        try {
            $order = $data['type'] === 'package'
                ? PackageOrder::query()->where('order_no', $data['order_no'])->firstOrFail()
                : RechargeOrder::query()->where('order_no', $data['order_no'])->firstOrFail();
            if ($order->payment_method !== $channel) {
                throw new RuntimeException('PAYMENT_CHANNEL_MISMATCH');
            }
            $attempt = PaymentAttempt::query()->where('business_type', $data['type'])
                ->where('business_order_id', $order->id)->first();
            $attempt ??= $settlements->ensureAttemptForOrder($data['type'], $order, $channel);
            $confirmed = $settlements->settle($attempt, new PaymentResult(
                status: 'paid',
                outTradeNo: $order->order_no,
                amount: (string) $data['amount'],
                providerTradeNo: (string) $data['external_trade_no'],
                notificationId: (string) ($data['external_trade_no'] ?? null),
                summary: ['payment_fee' => (string) ($data['payment_fee'] ?? '0.000000')],
                channel: $channel,
            ), (string) ($data['payment_fee'] ?? '0.000000'));
        } catch (RuntimeException $exception) {
            $code = $exception->getMessage();
            // 保留旧支付桥对“已结算订单回调内容变化”的稳定错误契约。
            if ($code === 'PAYMENT_AMOUNT_MISMATCH' && isset($attempt) && $attempt->fresh()->status === 'paid') {
                $code = 'PAYMENT_CALLBACK_MISMATCH';
            }
            $status = in_array($code, ['PAYMENT_AMOUNT_MISMATCH', 'PAYMENT_CALLBACK_MISMATCH', 'PAYMENT_CHANNEL_MISMATCH'], true)
                ? 422
                : 409;
            return ApiResponse::error($code, '支付回调未能确认订单', $status);
        }

        return ApiResponse::success($confirmed);
    }

    private function validSignature(string $channel, array $data): bool
    {
        $secret = (string) config('apizes.payments.callback_secret', '');
        if ($secret === '') {
            return false;
        }
        $timestamp = (int) $data['timestamp'];
        $tolerance = max(30, (int) config('apizes.payments.callback_tolerance_seconds', 300));
        if (abs(now()->timestamp - $timestamp) > $tolerance) {
            return false;
        }
        $canonical = implode('|', [
            $channel,
            $data['type'],
            $data['order_no'],
            $data['external_trade_no'],
            (string) $data['amount'],
            (string) ($data['payment_fee'] ?? '0.000000'),
            (string) $timestamp,
        ]);
        $expected = hash_hmac('sha256', $canonical, $secret);
        return hash_equals($expected, (string) $data['signature']);
    }
}
