export interface PaymentAttempt {
  id: number;
  payment_no: string;
  business_type: 'recharge' | 'package';
  business_order_id: number;
  business_order_no: string;
  channel: 'alipay' | 'wechat';
  channel_name: string;
  product_code?: string;
  product_name?: string;
  amount: string;
  currency: string;
  status: string;
  status_text: string;
  pay_url: string | null;
  /** qr for native products, html for支付宝电脑网站支付. */
  pay_mode?: 'qr' | 'html';
  provider_trade_no: string | null;
  expires_at: string | null;
  paid_at: string | null;
  closed_at: string | null;
  last_error_code: string | null;
  last_error_message: string | null;
}

export interface PaymentProductCapability {
  code: string;
  label: string;
  enabled: boolean;
  implemented: boolean;
  available: boolean;
  /** Permission is enabled and the product is implemented; retained for API compatibility. */
  orderable: boolean;
  /** Whether the credentials declared by this product are complete. */
  credential_ready?: boolean;
  /** Human-readable names of missing product credentials. */
  missing_credentials?: string[];
  status_text: string;
}

export interface PaymentProductOption extends PaymentProductCapability {
  channel: string;
}

export interface PaymentChannelCapability {
  code: 'alipay' | 'wechat' | string;
  name: string;
  enabled: boolean;
  credential_ready: boolean;
  credential_status_text: string;
  missing_credentials: string[];
  products: PaymentProductCapability[];
}

export interface PaymentCapabilities {
  enabled: boolean;
  default_channel: string;
  demo_enabled: boolean;
  channels: PaymentChannelCapability[];
}
