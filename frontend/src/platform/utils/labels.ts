/**
 * Presentation labels for values returned by the API.
 * Backend values remain stable machine-readable codes; only their display
 * representation is translated here.
 */

type LabelMap = Record<string, string>;

const STATUS_LABELS: LabelMap = {
  active: '启用',
  inactive: '停用',
  disabled: '已禁用',
  revoked: '已撤销',
  frozen: '已冻结',
  closed: '已关闭',
  draft: '草稿',
  pending: '处理中',
  creating: '正在创建',
  settlement_pending: '待入账',
  success: '成功',
  failed: '失败',
  paid: '已支付',
  refunded: '已退款',
  available: '可用',
  settled: '已结算',
  rejected: '已驳回',
  approved: '已通过',
  expired: '已过期',
  cancelled: '已取消',
};

const RESULT_CODE_LABELS: LabelMap = {
  'OK': '成功',
  'SUCCESS': '成功',
  'MATCH': '匹配',
  'MISMATCH': '不匹配',
  'UNKNOWN': '结果未知',
  'PROCESSING': '处理中',
  'SETTLEMENT_PENDING': '待结算',
  'PENDING_RECONCILIATION': '待对账',
  'NON_BILLABLE': '不计费',
  'REFUNDED': '已退款',
  'REQUEST_INVALID': '请求参数无效',
  'REQUEST_DUPLICATED': '请求重复',
  'AUTH_INVALID_KEY': '调用密钥无效',
  'AUTH_FAILED': '鉴权失败',
  'AUTH_FORBIDDEN': '无权调用',
  'API_KEY_REVOKED': '调用密钥已撤销',
  'RATE_LIMITED': '请求过于频繁',
  'INSUFFICIENT_BALANCE': '余额不足',
  'PACKAGE_QUOTA_INSUFFICIENT': '套餐次数不足',
  'PACKAGE_QUOTA_EXHAUSTED': '套餐次数已用尽',
  'PACKAGE_RESERVATION_PENDING': '套餐次数预占中',
  'PAYMENT_REQUIRED': '需要完成支付',
  'PAYMENT_NOT_CONFIGURED': '支付暂未配置',
  'PAYMENT_CHANNEL_DISABLED': '支付渠道未启用',
  'PAYMENT_CONFIG_INCOMPLETE': '支付配置不完整',
  'PAYMENT_BRIDGE_DISABLED': '支付桥接已关闭',
  'PAYMENT_AMOUNT_INVALID': '支付金额无效',
  'PAYMENT_AMOUNT_SCALE_INVALID': '支付金额必须精确到分',
  'PAYMENT_REQUEST_CONFLICT': '支付请求参数不一致',
  'PAYMENT_SETTLEMENT_PENDING': '支付成功，正在入账',
  'PAYMENT_LOCAL_SETTLEMENT_FAILED': '支付成功但本地入账失败，等待处理',
  'PAYMENT_REFUND_STATE_INVALID': '当前订单状态不允许退款',
  'PAYMENT_REFUND_PROCESSING': '退款处理中',
  'PAYMENT_REFUND_FAILED': '退款失败',
  'PAYMENT_REFUND_AMOUNT_MISMATCH': '退款金额不一致',
  'PAYMENT_REFUND_ORDER_MISMATCH': '退款单号不一致',
  'PRODUCT_NOT_FOUND': '接口商品不存在',
  'UPSTREAM_TIMEOUT': '上游请求超时',
  'UPSTREAM_UNAVAILABLE': '上游服务不可用',
  'UPSTREAM_REJECTED': '上游拒绝请求',
  'UPSTREAM_BUSINESS_ERROR': '上游业务失败',
  'UPSTREAM_CREDENTIAL_INVALID': '上游凭证无效',
  'UPSTREAM_URL_INVALID': '上游地址无效',
  'UPSTREAM_NOT_CONFIGURED': '上游尚未配置',
  'UPSTREAM_ADAPTER_UNSUPPORTED': '上游适配器不支持',
  '403': '上游鉴权失败',
  '200': '上游返回成功',
  '0': '上游返回成功',
  '206501': '上游无数据（库无）',
  'INTERNAL_ERROR': '系统内部错误',
  'WALLET_NOT_FOUND': '钱包不存在',
  'WALLET_INACTIVE': '钱包不可用',
  'WALLET_RESERVATION_INVALID': '余额预占无效',
  'IDEMPOTENCY_KEY_REUSED': '幂等请求标识已使用',
  'CALL_STATE_INVALID': '调用状态不允许此操作',
  'PACKAGE_STATE_INVALID': '套餐状态不允许此操作',
  'PACKAGE_ALREADY_USED': '套餐已使用，无法退款',
  'PACKAGE_INACTIVE': '套餐未启用',
  'PACKAGE_CONSUMPTION_NOT_FOUND': '未找到套餐消费记录',
  'ORDER_STATE_INVALID': '订单状态不允许此操作',
  'PAYMENT_AMOUNT_MISMATCH': '支付金额不一致',
  'PAYMENT_CALLBACK_MISMATCH': '支付回调不匹配',
  'PAYMENT_CHANNEL_MISMATCH': '支付渠道不匹配',
  'PAYMENT_CHANNEL_UNSUPPORTED': '不支持的支付渠道',
  'PAYMENT_SIGNATURE_INVALID': '支付签名无效',
  'PAYMENT_TRADE_NO_DUPLICATED': '支付交易号重复',
  'PAYMENT_TRADE_NO_REQUIRED': '缺少支付交易号',
  'PAYOUT_AMOUNT_INVALID': '提现金额无效',
  'PAYOUT_AMOUNT_MUST_EQUAL_AVAILABLE': '提现金额必须等于可提现金额',
  'PAYOUT_STATUS_INVALID': '提现状态不允许此操作',
  'PAYOUT_TRADE_NO_DUPLICATED': '提现交易号重复',
  'PAYOUT_TRADE_NO_REQUIRED': '缺少提现交易号',
  'WALLET_ADJUSTMENT_BELOW_FROZEN': '调整后余额不能低于冻结余额',
  'USER_SCOPE_FORBIDDEN': '无权操作该用户',
  'ROLE_ASSIGNMENT_FORBIDDEN': '无权分配该角色',
  'SELF_STATUS_CHANGE_FORBIDDEN': '不能修改当前登录账户状态',
  'SELF_PROTECTED_ROLE_REMOVAL_FORBIDDEN': '不能移除自己的最高权限',
  'PERMISSION_DELEGATION_FORBIDDEN': '无权分配该权限',
  'PERMISSION_INACTIVE': '权限已停用',
  'PERMISSION_IN_USE': '权限正在使用中',
  'PERMISSION_DUPLICATED': '权限编码已存在',
  'ROLE_IN_USE': '角色正在使用中',
  'SYSTEM_PERMISSION_IMMUTABLE': '系统权限不可修改或删除',
  'SYSTEM_ROLE_IMMUTABLE': '系统角色不可修改或删除',
  'ACCOUNT_FROZEN': '账户已被冻结',
  'AUTH_RATE_LIMITED': '登录请求过于频繁',
  'PASSWORD_INVALID': '当前密码不正确',
  'PASSWORD_UNCHANGED': '新密码不能与旧密码相同',
  'PASSWORD_RESET_INVALID': '密码重置链接无效或已过期',
  'CURRENT_SESSION_REVOKE_FORBIDDEN': '不能撤销当前会话',
  'SESSION_CONTEXT_INVALID': '会话上下文无效',
  'IDENTITY_ALREADY_APPROVED': '实名认证已通过',
  'IDENTITY_ID_IN_USE': '该证件信息已被使用',
  'IDENTITY_REVIEWED': '实名认证已审核',
  'RECHARGE_STATE_INVALID': '充值订单状态不允许此操作',
  'PAYMENT_CALLBACK_REQUIRED': '需要支付回调确认',
  'HEALTH_DEGRADED': '服务健康度下降',
};

const BILLING_SOURCE_LABELS: LabelMap = {
  balance: '余额',
  wallet: '余额',
  package: '套餐次数',
  package_quota: '套餐次数',
  none: '未计费',
  null: '未计费',
};

const PAYMENT_METHOD_LABELS: LabelMap = {
  wallet: '余额支付',
  balance: '余额支付',
  demo: '演示支付',
  alipay: '支付宝',
  wechat: '微信支付',
  bank: '银行卡',
  manual: '人工处理',
};

const ENTRY_TYPE_LABELS: LabelMap = {
  recharge: '充值',
  consume: '消费',
  refund: '退款',
  adjust: '人工调整',
  reserve: '预占',
  release: '释放预占',
  grant: '发放次数',
  expire: '次数过期',
  rollback: '冲正',
  commission: '佣金入账',
  payout: '佣金提现',
};

const DETAILS_STATUS_LABELS: LabelMap = {
  none: '无详情',
  hot: '在线保存',
  archived: '已归档',
  cold: '已归档',
  pending: '归档中',
};

const HEALTH_STATUS_LABELS: LabelMap = {
  healthy: '健康',
  unhealthy: '异常',
  unknown: '未知',
  degraded: '降级',
};

const CUSTOMER_TYPE_LABELS: LabelMap = {
  retail: '零售客户',
  channel: '渠道客户',
  wholesale: '批发客户',
};

const TARGET_TYPE_LABELS: LabelMap = {
  user: '用户',
  account: '账户',
  identity: '实名认证',
  session: '登录会话',
  api_key: '调用密钥',
  wallet: '钱包',
  product: '接口商品',
  package: '次数套餐',
  provider: '供应商',
  route: '商品路由',
  call: '调用记录',
  order: '订单',
  payout: '提现申请',
};

const AUDIT_ACTION_LABELS: LabelMap = {
  'wallet.adjust': '调整用户余额',
  'user.update': '更新用户信息',
  'user.status.update': '更新用户状态',
  'account.profile.update': '修改个人资料',
  'account.password.update': '修改登录密码',
  'account.identity.submit': '提交实名认证',
  'account.identity.review': '审核实名申请',
  'account.security.session.revoke': '撤销登录会话',
  'api_key.create': '创建调用密钥',
  'api_key.update': '更新调用密钥',
  'api_key.revoke': '撤销调用密钥',
  'package.purchase': '购买次数套餐',
  'package.refund': '套餐退款',
  'call.refund': '调用退款',
  'payout.apply': '申请提现',
  'payout.review': '审核提现申请',
};

const ADAPTER_LABELS: LabelMap = {
  generic_http: '配置型 HTTP',
  mock: '本地模拟',
};

const OPERATION_LABELS: LabelMap = {
  view: '查看',
  list: '列表',
  read: '读取',
  create: '新建',
  update: '编辑',
  delete: '删除',
  manage: '管理',
  execute: '执行',
  adjust: '调整',
  review: '审核',
  approve: '通过',
  reject: '驳回',
  export: '导出',
};

const fallback = (_value: unknown, text: string): string => text;

export const statusLabel = (value: unknown): string =>
  STATUS_LABELS[String(value)] || fallback(value, '未知状态');

export const statusColor = (value: unknown): string => {
  const key = String(value);
  if (
    ['active', 'success', 'healthy', 'paid', 'approved', 'available'].includes(
      key
    )
  )
    return 'green';
  if (['pending', 'draft', 'frozen', 'package_first', 'degraded'].includes(key))
    return 'orange';
  if (['failed', 'inactive', 'revoked', 'rejected', 'closed'].includes(key))
    return 'red';
  return 'gray';
};

export const accountStatusLabel = (value: unknown): string => {
  const labels: LabelMap = {
    active: '账户正常',
    frozen: '账户已冻结',
    closed: '账户已关闭',
  };
  return labels[String(value)] || fallback(value, '未知状态');
};

export const callStatusLabel = (value: unknown): string => {
  const labels: LabelMap = {
    success: '成功',
    failed: '失败',
    pending: '待补偿',
    refunded: '已退款',
  };
  return labels[String(value)] || fallback(value, '未知状态');
};

export const packageOrderStatusLabel = (value: unknown): string => {
  const labels: LabelMap = {
    pending: '待支付',
    paid: '已支付',
    refunded: '已退款',
    cancelled: '已取消',
    closed: '已关闭',
    failed: '支付失败',
  };
  return labels[String(value)] || fallback(value, '未知订单状态');
};

export const commissionStatusLabel = (value: unknown): string => {
  const labels: LabelMap = {
    frozen: '冻结中',
    available: '可提现',
    applied: '提现申请中',
    settled: '已结算',
    refunded: '已冲正',
    cancelled: '已取消',
  };
  return labels[String(value)] || fallback(value, '未知佣金状态');
};

export const payoutStatusLabel = (value: unknown): string => {
  const labels: LabelMap = {
    pending: '审核中',
    approved: '待打款',
    paid: '已打款',
    rejected: '已驳回',
    cancelled: '已取消',
  };
  return labels[String(value)] || fallback(value, '未知提现状态');
};

export const resultCodeLabel = (value: unknown): string =>
  RESULT_CODE_LABELS[String(value)] || fallback(value, '未知结果');

export const apiErrorCodeLabel = (value: unknown): string =>
  RESULT_CODE_LABELS[String(value)] || '请求处理失败';

export const billingSourceLabel = (value: unknown): string =>
  BILLING_SOURCE_LABELS[String(value)] || fallback(value, '未计费');

export const paymentMethodLabel = (value: unknown): string =>
  PAYMENT_METHOD_LABELS[String(value)] || fallback(value, '其他支付方式');

export const entryTypeLabel = (value: unknown): string =>
  ENTRY_TYPE_LABELS[String(value)] || fallback(value, '其他流水');

export const detailsStatusLabel = (value: unknown): string =>
  DETAILS_STATUS_LABELS[String(value)] || fallback(value, '详情状态未知');

export const healthStatusLabel = (value: unknown): string =>
  HEALTH_STATUS_LABELS[String(value)] || fallback(value, '健康状态未知');

const customerTypeLabel = (value: unknown): string =>
  CUSTOMER_TYPE_LABELS[String(value)] || fallback(value, '其他客户');

export const targetTypeLabel = (value: unknown): string =>
  TARGET_TYPE_LABELS[String(value)] || fallback(value, '其他资源');

export const auditActionLabel = (value: unknown): string =>
  AUDIT_ACTION_LABELS[String(value)] || fallback(value, '其他操作');

export const adapterLabel = (value: unknown): string =>
  ADAPTER_LABELS[String(value)] || fallback(value, '其他适配方式');

export const operationLabel = (value: unknown): string =>
  OPERATION_LABELS[String(value)] || fallback(value, '自定义操作');

export const fieldLabel = (key: string, value: unknown): string => {
  switch (key) {
    case 'status':
      return statusLabel(value);
    case 'result_code':
      return resultCodeLabel(value);
    case 'billing_source':
      return billingSourceLabel(value);
    case 'payment_method':
    case 'payout_method':
      return paymentMethodLabel(value);
    case 'entry_type':
      return entryTypeLabel(value);
    case 'health_status':
      return healthStatusLabel(value);
    case 'details_status':
      return detailsStatusLabel(value);
    case 'customer_type':
      return customerTypeLabel(value);
    case 'target_type':
      return targetTypeLabel(value);
    case 'action':
      return auditActionLabel(value);
    case 'billing_mode':
      return (
        (
          {
            balance_only: '仅余额按次',
            package_first: '套餐优先',
            package_only: '仅次数套餐',
          } as LabelMap
        )[String(value)] || '计费模式未知'
      );
    case 'adapter':
      return adapterLabel(value);
    case 'operation':
      return operationLabel(value);
    default:
      return value === null || value === undefined || value === ''
        ? '-'
        : String(value);
  }
};
