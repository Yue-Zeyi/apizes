/* eslint-disable no-use-before-define */

export interface UserInfo {
  id: number;
  username: string;
  email: string | null;
  phone: string | null;
  avatar: string | null;
  status: string;
  referral_code: string;
  roles: string[];
  permissions: string[];
  last_login_at?: string | null;
}

export interface AccountProfile extends UserInfo {
  created_at?: string;
}

export interface IdentityVerification {
  id: number;
  status: 'pending' | 'approved' | 'rejected';
  id_number_masked: string;
  mobile_masked: string | null;
  reject_reason: string | null;
  submitted_at: string | null;
  reviewed_at: string | null;
}

export interface AccountSession {
  id: string;
  name: string;
  type: 'browser' | 'token';
  type_name: string;
  device_name: string;
  ip_address: string | null;
  user_agent: string | null;
  is_current: boolean;
  last_used_at: string | null;
  last_activity_at: string | null;
  expires_at: string | null;
  created_at: string | null;
}

export interface AccountActivity {
  id: number;
  action: string;
  target_type: string;
  target_id: number | null;
  ip_address: string | null;
  remark: string | null;
  created_at: string;
}

export interface AccountCenterData {
  profile: AccountProfile;
  identity: IdentityVerification | null;
  security: {
    sessions: AccountSession[];
    activities: AccountActivity[];
  };
}

export interface AccessPermission {
  id: number;
  code: string;
  resource: string;
  operation: string;
  name: string;
  description: string | null;
  is_system: boolean;
  status: 'active' | 'inactive';
  roles_count: number;
  created_at?: string;
  updated_at?: string;
}

export interface AccessPermissionGroup {
  group: string;
  permissions: AccessPermission[];
}

export interface AccessRole {
  id: number;
  code: string;
  name: string;
  description: string | null;
  is_system: boolean;
  permissions_count: number;
  users_count: number;
  permissions: AccessPermission[];
  created_at?: string;
  updated_at?: string;
}

export interface SystemSetting {
  id: number;
  key: string;
  group: string;
  label: string;
  type:
    | 'string'
    | 'int'
    | 'decimal'
    | 'bool'
    | 'json'
    | 'password'
    | 'url'
    | 'enum'
    | string;
  value: unknown;
  configured: boolean;
  options: string[];
  description: string | null;
  is_sensitive: boolean;
  is_public: boolean;
  is_system: boolean;
  editable: boolean;
  status: 'active' | 'inactive' | string;
  updated_at?: string | null;
}

export interface SystemSettingGroup {
  group: string;
  items: SystemSetting[];
}

export interface SystemIntegrationCheckResult {
  /**
   * Integration probes use a small, provider-agnostic status vocabulary.
   * Storage returns `available`, payment/SMS dry-runs return `ready`, and
   * configuration-only probes may return `incomplete` without an HTTP error.
   * A real SMS test can additionally return `sent`.
   */
  status: 'available' | 'ready' | 'incomplete' | 'sent' | string;
  status_text: string;
  checked_at: string;
  disk?: string;
  provider?: string;
  bucket?: string | null;
  endpoint_host?: string | null;
  read_verified?: boolean;
  cleanup_verified?: boolean;
  latency_ms?: number;
  channel?: 'alipay' | 'wechat';
  channel_name?: string;
  enabled?: boolean;
  products?: Array<{
    code: string;
    label: string;
    enabled: boolean;
    implemented: boolean;
    available: boolean;
  }>;
  gateway_host?: string | null;
  notify_host?: string | null;
  transaction_created?: boolean;
  credentials_exposed?: boolean;
  provider_name?: string;
  configured?: boolean;
  test_mode?: 'dry_run' | 'send' | string;
  errors?: Record<string, string[]>;
  provider_request_id?: string | null;
}

export interface ApiEnvelope<T> {
  request_id: string;
  code: string;
  message: string;
  data: T;
  meta: Record<string, unknown>;
}

export interface PageData<T> {
  data: T[];
  current_page?: number;
  last_page?: number;
  next_cursor?: string | null;
  total?: number;
}

export interface ApiProduct {
  id: number;
  category_id?: number | null;
  code: string;
  name: string;
  version?: string;
  endpoint: string;
  http_method?: string;
  request_content_type?: string;
  short_description?: string | null;
  description: string | null;
  usage_guide?: string | null;
  tags?: string[];
  request_schema?: Record<string, unknown>;
  response_schema?: Record<string, unknown>;
  request_example?: Record<string, unknown>;
  response_example?: Record<string, unknown>;
  default_retail_price: string;
  billing_mode: string;
  is_featured?: boolean;
  sort_order?: number;
  status: string;
  calls_count?: number;
  category?: ApiCategory | null;
  packages?: ApiPackage[];
  prices?: ApiProductPrice[];
  pricing_summary?: MarketPricingSummary;
}

export interface DebugProductResult {
  request_id: string;
  status: string;
  result_code: string;
  data: unknown;
  billing_source?: string;
  selling_amount?: string;
  latency_ms?: number | null;
  created_at?: string | null;
  idempotency_key: string;
  error_message?: string | null;
}

export interface DebugHistoryRow {
  request_id: string;
  result_code: string;
  status: string;
  billing_source: string | null;
  selling_amount: string;
  latency_ms: number | null;
  created_at: string;
}

export interface ApiKeySummary {
  id: number;
  name: string;
  key_prefix: string;
  status: 'active' | 'disabled' | 'revoked' | string;
  scope?: string[] | null;
  expires_at?: string | null;
}

export interface ApiCategory {
  id: number;
  code: string;
  name: string;
  description: string | null;
  icon: string;
  color: string;
  sort_order?: number;
  status?: string;
  product_count?: number;
}

export interface MarketPricingSummary {
  customer_type: string;
  retail_unit_price: string;
  lowest_package_unit_price: string | null;
  active_package_count: number;
}

export interface ApiProductPrice {
  id: number;
  customer_type: string;
  unit_price: string;
  effective_from: string;
  effective_to: string | null;
  status: string;
}

export interface ProductOptionsData {
  categories: ApiCategory[];
  products: ProductOption[];
}

export interface AdminProductDetail {
  product: ApiProduct;
  packages: ApiPackage[];
  prices: ApiProductPrice[];
  routes: RouteRow[];
}

export interface ApiPackage {
  id: number;
  code: string;
  name: string;
  description: string | null;
  sale_price: string;
  total_units: number;
  validity_days: number;
  badge?: string | null;
  is_recommended?: boolean;
  sort_order?: number;
  unit_price?: string;
  status?: string;
  product?: ApiProduct;
}

export interface UserPackage {
  id: number;
  entitlement_no: string;
  package_name_snapshot: string;
  total_units: number;
  available_units: number;
  reserved_units: number;
  consumed_units: number;
  expired_units: number;
  expires_at: string;
  status: string;
}

export interface AdminRoleOption {
  code: string;
  name: string;
  description: string | null;
  assignable: boolean;
}

export interface AdminUserRole {
  code: string;
  name: string;
}

export interface AdminUser {
  id: number;
  username: string;
  email: string | null;
  phone: string | null;
  status: 'active' | 'frozen' | 'closed';
  referral_code: string;
  wallet: {
    balance: string;
    frozen_balance: string;
    currency: string;
    status: string;
  } | null;
  stats: {
    api_key_count: number;
    calls_total: number;
    calls_success: number;
    spend_amount: string;
    active_package_count: number;
  };
  identity_status?: 'pending' | 'approved' | 'rejected' | null;
  last_login_at?: string | null;
  last_operation_at?: string | null;
  roles: AdminUserRole[];
  created_at: string;
  updated_at: string;
}

export interface ProductOption {
  id: number;
  code: string;
  name: string;
  status: string;
}

export interface ProviderOption {
  id: number;
  code: string;
  name: string;
  status: string;
  health_status: string;
  base_url?: string | null;
  description?: string | null;
  adapter?: string;
  default_content_type?: string;
  default_headers?: Record<string, string> | null;
  timeout_ms?: number;
  updated_at?: string;
}

export interface CredentialOption {
  id: number;
  provider_id: number;
  name: string;
  credential_keys: string[];
  status: string;
  last_checked_at?: string | null;
  created_at?: string;
  updated_at?: string;
}

export interface ProviderOptionsData {
  products: ProductOption[];
  providers: ProviderOption[];
  credentials: CredentialOption[];
}

export interface RouteRow {
  id: number;
  product_id: number;
  provider_id: number;
  credential_id: number | null;
  priority: number;
  cost_price: string;
  timeout_ms: number;
  retry_limit: number;
  config: Record<string, unknown> | null;
  status: string;
  product: ProductOption;
  provider: ProviderOption;
  credential: Pick<
    CredentialOption,
    'id' | 'provider_id' | 'name' | 'status'
  > | null;
  created_at: string;
  updated_at: string;
}

export interface AdminTrendPoint {
  date: string;
  total_calls: number;
  success_calls: number;
  failed_calls: number;
  success_rate: number;
  revenue: string;
  provider_cost: string;
  profit: string;
  p95_latency_ms?: number;
}

export interface AdminDashboardMetrics {
  calls_today: number;
  revenue_today: string;
  profit_today: string;
  success_rate_today: number;
  pending_payouts: number;
  unhealthy_providers: number;
  package_sold_orders: number;
  package_consumed_units: number;
  package_breakage_revenue: string;
}

export interface AdminProviderStatus extends ProviderOption {
  route_count: number;
  updated_at: string;
  metrics: {
    total_calls: number;
    success_rate: number;
    provider_cost: string;
    p95_latency_ms: number;
  };
}

export interface AdminFailureRow {
  id: number;
  request_id: string;
  status: string;
  result_code: string;
  error_message: string | null;
  latency_ms: number | null;
  created_at: string;
  product_name: string;
  provider_name: string | null;
}

export interface AdminDashboardData {
  metrics: AdminDashboardMetrics;
  trend: AdminTrendPoint[];
  providers: AdminProviderStatus[];
  recent_failures: AdminFailureRow[];
  packages: AdminPackageMetric[];
  stats_updated_at: string | null;
}

export interface AdminPackageMetric {
  package_id: number;
  name: string;
  sold_orders: number;
  sold_units: number;
  consumed_units: number;
  expired_units: number;
  refunded_orders: number;
  allocated_revenue: string;
  breakage_revenue: string;
}

export interface CallDetailData {
  call: Record<string, unknown> & {
    provider?: { id: number; code: string; name: string } | null;
  };
  payload: {
    request_snapshot: Record<string, unknown> | null;
    response_snapshot: Record<string, unknown> | null;
    upstream_request_snapshot?: Record<string, unknown> | null;
    upstream_http_status?: number | null;
    upstream_response_headers?: Record<string, string[]> | null;
    upstream_response_body?: string | null;
    upstream_response_size_bytes?: number | null;
    upstream_response_truncated?: boolean;
    upstream_response_is_json?: boolean | null;
    upstream_transport_error?: string | null;
    payload_size_bytes?: number | null;
    is_archived_record_available?: boolean;
    archived_at: string | null;
    archive_path?: string | null;
    archive_line?: number | null;
    archive_checksum?: string | null;
  } | null;
}
