<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class PaymentAttemptResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'payment_no' => $this->payment_no,
            'business_type' => $this->business_type,
            'business_order_id' => $this->business_order_id,
            'business_order_no' => $this->business_order_no,
            'channel' => $this->channel,
            'channel_name' => $this->channel === 'alipay' ? '支付宝' : '微信支付',
            'product_code' => $this->product_code ?: $this->channel.'.native',
            'product_name' => $this->productName(),
            'amount' => (string) $this->amount,
            'currency' => $this->currency,
            'status' => $this->status,
            'status_text' => match ($this->status) {
                'creating' => '正在创建', 'pending' => '待支付', 'settlement_pending' => '待入账',
                'paid' => '支付成功', 'closed' => '已关闭', 'failed' => '支付失败', default => '未知状态',
            },
            'pay_url' => $this->pay_url,
            'pay_mode' => $this->product_code === 'alipay.page' ? 'html' : 'qr',
            'provider_trade_no' => $this->provider_trade_no,
            'expires_at' => $this->expires_at?->toISOString(),
            'paid_at' => $this->paid_at?->toISOString(),
            'closed_at' => $this->closed_at?->toISOString(),
            'last_error_code' => $this->last_error_code,
            'last_error_message' => $this->last_error_message,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    private function productName(): string
    {
        return [
            'alipay.native' => '支付宝 Native 当面付',
            'alipay.page' => '支付宝电脑网站支付',
            'alipay.wap' => '支付宝手机网站支付',
            'wechat.native' => '微信 Native 扫码支付',
            'wechat.h5' => '微信 H5 支付',
            'wechat.jsapi' => '微信 JSAPI 支付',
            'wechat.app' => '微信 APP 支付',
        ][$this->product_code ?: $this->channel.'.native'] ?? '支付产品';
    }
}
