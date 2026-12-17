<?php

namespace App\Http\Resources;

use App\Models\PaymentAttempt;
use App\Models\PaymentRefund;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentOrderResource extends JsonResource
{
    public function toArray($request): array
    {
        $order = $this->resource;
        $data = $order->attributesToArray();
        /** @var PaymentAttempt|null $payment */
        $payment = $order->relationLoaded('paymentAttempt') ? $order->paymentAttempt : null;

        $data['payment'] = $payment ? $this->paymentSummary($payment) : null;

        return $data;
    }

    private function paymentSummary(PaymentAttempt $payment): array
    {
        /** @var PaymentRefund|null $refund */
        $refund = $payment->relationLoaded('refund') ? $payment->refund : null;

        return [
            'id' => $payment->id,
            'payment_no' => $payment->payment_no,
            'channel' => $payment->channel,
            'channel_name' => $payment->channel === 'alipay' ? '支付宝' : '微信支付',
            'product_code' => $payment->product_code ?: $payment->channel.'.native',
            'product_name' => [
                'alipay.native' => '支付宝 Native 当面付',
                'alipay.page' => '支付宝电脑网站支付',
                'alipay.wap' => '支付宝手机网站支付',
                'wechat.native' => '微信 Native 扫码支付',
                'wechat.h5' => '微信 H5 支付',
                'wechat.jsapi' => '微信 JSAPI 支付',
                'wechat.app' => '微信 APP 支付',
            ][$payment->product_code ?: $payment->channel.'.native'] ?? '支付产品',
            'amount' => (string) $payment->amount,
            'currency' => $payment->currency,
            'status' => $payment->status,
            'status_text' => $this->paymentStatusText($payment->status),
            'provider_trade_no' => $payment->provider_trade_no,
            'last_error_code' => $payment->last_error_code,
            'last_error_message' => $payment->last_error_message,
            'expires_at' => $payment->expires_at?->toISOString(),
            'paid_at' => $payment->paid_at?->toISOString(),
            'closed_at' => $payment->closed_at?->toISOString(),
            'created_at' => $payment->created_at?->toISOString(),
            'refund' => $refund ? [
                'id' => $refund->id,
                'refund_no' => $refund->refund_no,
                'provider_refund_no' => $refund->provider_refund_no,
                'amount' => (string) $refund->amount,
                'status' => $refund->status,
                'status_text' => $this->refundStatusText($refund->status),
                'last_error_code' => $refund->last_error_code,
                'last_error_message' => $refund->last_error_message,
                'requested_at' => $refund->requested_at?->toISOString(),
                'succeeded_at' => $refund->succeeded_at?->toISOString(),
                'failed_at' => $refund->failed_at?->toISOString(),
            ] : null,
        ];
    }

    private function paymentStatusText(string $status): string
    {
        return match ($status) {
            'creating' => '正在创建',
            'pending' => '待支付',
            'settlement_pending' => '待入账',
            'paid' => '支付成功',
            'closed' => '已关闭',
            'failed' => '支付失败',
            default => '未知状态',
        };
    }

    private function refundStatusText(string $status): string
    {
        return match ($status) {
            'created' => '等待提交',
            'processing' => '退款处理中',
            'local_settlement_failed' => '退款成功，待本地冲正',
            'succeeded' => '退款成功',
            'failed' => '退款失败',
            'closed' => '退款已关闭',
            default => '未知状态',
        };
    }
}
