import { toMoney6 } from './billing';

export type MappingLocation = 'query' | 'body' | 'header';

export interface RequestMappingForm {
  source: string;
  target: string;
  location: MappingLocation;
  default_value?: string;
}

export interface CredentialMappingForm {
  credential_key: string;
  target: string;
  location: MappingLocation;
}

export interface ResponseMappingForm {
  source_path: string;
  target: string;
}

export interface ProviderHeaderRow {
  rowId: number;
  name: string;
  value: string;
}

export interface RouteVisualConfigForm {
  upstreamMethod: string;
  upstreamPath: string;
  contentType: string;
  responseMode: string;
  requestMappings: RequestMappingForm[];
  credentialMappings?: CredentialMappingForm[];
  responseMappings: ResponseMappingForm[];
  successRule: string;
  billableRule: string;
  providerOrderPath: string;
  businessCodePath: string;
  messagePath: string;
  extraConfig: Record<string, unknown>;
}

export interface RouteEditorPayload {
  productId: number;
  providerId: number;
  credentialId?: number;
  priority: number;
  costPrice: string | number;
  timeoutMs: number;
  retryLimit: number;
  status: string;
  sampleRequest: Record<string, unknown>;
  config: RouteVisualConfigForm;
}

const VISUAL_KEYS = new Set([
  'upstream_method',
  'upstream_path',
  'content_type',
  'response_mode',
  'request_mappings',
  'credential_mappings',
  'response_mappings',
  'success_rule',
  'billable_rule',
  'provider_order_path',
  'business_code_path',
  'message_path',
  'method',
  'path',
]);

const SECRET_HEADER_PATTERN =
  /^(authorization|proxy-authorization|cookie|set-cookie|x-api-key|api-key)$/i;

export const providerHeadersToRows = (
  headers: Record<string, string> | null | undefined
): ProviderHeaderRow[] =>
  Object.entries(headers || {}).map(([name, value], index) => ({
    rowId: index + 1,
    name,
    value,
  }));

export const providerHeaderRowsToRecord = (
  rows: ProviderHeaderRow[]
): Record<string, string> => {
  const result: Record<string, string> = {};
  const normalizedNames = new Set<string>();

  rows.forEach((row) => {
    const name = row.name.trim();
    const value = row.value.trim();
    if (!name && !value) return;
    if (!name || !value) throw new Error('请完整填写请求头名称和值');
    if (SECRET_HEADER_PATTERN.test(name)) {
      throw new Error('密钥型请求头必须在加密访问凭证中配置');
    }
    const normalizedName = name.toLowerCase();
    if (normalizedNames.has(normalizedName)) {
      throw new Error('请求头名称不能重复');
    }
    normalizedNames.add(normalizedName);
    result[name] = value;
  });

  return result;
};

const requestMappings = (value: unknown): RequestMappingForm[] =>
  Array.isArray(value)
    ? value.filter(
        (item): item is RequestMappingForm =>
          Boolean(item) && typeof item === 'object'
      )
    : [];

const responseMappings = (value: unknown): ResponseMappingForm[] =>
  Array.isArray(value)
    ? value.filter(
        (item): item is ResponseMappingForm =>
          Boolean(item) && typeof item === 'object'
      )
    : [];

const credentialMappings = (value: unknown): CredentialMappingForm[] =>
  Array.isArray(value)
    ? value.filter(
        (item): item is CredentialMappingForm =>
          Boolean(item) && typeof item === 'object'
      )
    : [];

export const routeConfigToForm = (
  config: Record<string, unknown> | null | undefined
): RouteVisualConfigForm => {
  const source = config || {};
  const storedRequestMappings = requestMappings(source.request_mappings);
  const legacyCredentialMappings = storedRequestMappings
    .filter((mapping) => mapping.source.trim().startsWith('credential.'))
    .map((mapping) => ({
      credential_key: mapping.source.trim().slice('credential.'.length),
      target: mapping.target,
      location: mapping.location,
    }));
  return {
    upstreamMethod: String(source.upstream_method ?? source.method ?? 'POST'),
    upstreamPath: String(source.upstream_path ?? source.path ?? ''),
    contentType: String(source.content_type ?? ''),
    responseMode: String(source.response_mode ?? 'mapped'),
    requestMappings: storedRequestMappings.filter(
      (mapping) => !mapping.source.trim().startsWith('credential.')
    ),
    credentialMappings: [
      ...credentialMappings(source.credential_mappings),
      ...legacyCredentialMappings,
    ],
    responseMappings: responseMappings(source.response_mappings),
    successRule: String(source.success_rule ?? 'code=200'),
    billableRule: String(source.billable_rule ?? ''),
    providerOrderPath: String(source.provider_order_path ?? ''),
    businessCodePath: String(source.business_code_path ?? 'code'),
    messagePath: String(source.message_path ?? 'message'),
    extraConfig: Object.fromEntries(
      Object.entries(source).filter(([key]) => !VISUAL_KEYS.has(key))
    ),
  };
};

export const routeFormToConfig = (
  form: RouteVisualConfigForm
): Record<string, unknown> => ({
  ...form.extraConfig,
  upstream_method: form.upstreamMethod.toUpperCase(),
  upstream_path: form.upstreamPath.trim(),
  ...(form.contentType.trim() ? { content_type: form.contentType.trim() } : {}),
  response_mode: form.responseMode,
  request_mappings: form.requestMappings.map((mapping) => ({
    source: mapping.source.trim(),
    target: mapping.target.trim(),
    location: mapping.location,
    ...(mapping.default_value === '' || mapping.default_value === undefined
      ? {}
      : { default_value: mapping.default_value }),
  })),
  credential_mappings: (form.credentialMappings || []).map((mapping) => ({
    credential_key: mapping.credential_key.trim(),
    target: mapping.target.trim(),
    location: mapping.location,
  })),
  response_mappings: form.responseMappings.map((mapping) => ({
    source_path: mapping.source_path.trim(),
    target: mapping.target.trim(),
  })),
  success_rule: form.successRule.trim(),
  billable_rule: form.billableRule.trim() || null,
  provider_order_path: form.providerOrderPath.trim() || null,
  business_code_path: form.businessCodePath.trim() || null,
  message_path: form.messagePath.trim() || null,
});

export const validateRouteVisualConfig = (
  form: RouteVisualConfigForm
): string[] => {
  const errors: string[] = [];
  if (!form.upstreamPath.trim()) errors.push('请填写上游路径');
  form.requestMappings.forEach((mapping, index) => {
    if (!mapping.source.trim() || !mapping.target.trim()) {
      errors.push(`请完整填写第 ${index + 1} 条请求参数映射`);
    }
  });
  (form.credentialMappings || []).forEach((mapping, index) => {
    if (!mapping.credential_key.trim() || !mapping.target.trim()) {
      errors.push(`请完整填写第 ${index + 1} 条供应商凭证注入`);
    }
  });
  form.responseMappings.forEach((mapping, index) => {
    if (!mapping.source_path.trim() || !mapping.target.trim()) {
      errors.push(`请完整填写第 ${index + 1} 条响应字段映射`);
    }
  });
  if (!form.successRule.trim()) errors.push('请填写成功判定规则');
  return errors;
};

export const buildRoutePayload = (
  form: RouteEditorPayload
): Record<string, unknown> => ({
  product_id: form.productId,
  provider_id: form.providerId,
  credential_id: form.credentialId || null,
  priority: form.priority,
  cost_price: toMoney6(form.costPrice),
  timeout_ms: form.timeoutMs,
  retry_limit: form.retryLimit,
  status: form.status,
  config: routeFormToConfig(form.config),
  sample_request: form.sampleRequest,
});
