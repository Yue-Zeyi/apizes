import { describe, expect, it } from 'vitest';
import {
  buildRoutePayload,
  providerHeaderRowsToRecord,
  providerHeadersToRows,
  routeConfigToForm,
  routeFormToConfig,
  validateRouteVisualConfig,
} from './provider-config';

describe('provider visual configuration helpers', () => {
  it('hydrates visual route rows from stored configuration', () => {
    const form = routeConfigToForm({
      adapter: 'generic_http',
      upstream_method: 'POST',
      upstream_path: '/v2/verify',
      response_mode: 'mapped',
      request_mappings: [
        { source: 'mobile', target: 'phone', location: 'body' },
      ],
      response_mappings: [{ source_path: 'data.ok', target: 'matched' }],
      success_rule: 'code=200',
      billable_rule: 'code=200',
      provider_order_path: 'data.orderNo',
      business_code_path: 'code',
      message_path: 'message',
      custom_flag: true,
    });

    expect(form.upstreamMethod).toBe('POST');
    expect(form.requestMappings[0]).toMatchObject({
      source: 'mobile',
      target: 'phone',
      location: 'body',
    });
    expect(form.extraConfig).toEqual({
      adapter: 'generic_http',
      custom_flag: true,
    });
  });

  it('serializes visual fields while preserving advanced keys', () => {
    const config = routeFormToConfig({
      upstreamMethod: 'GET',
      upstreamPath: '/v1/query',
      contentType: '',
      responseMode: 'raw',
      requestMappings: [
        {
          source: 'number',
          target: 'no',
          location: 'query',
          default_value: '',
        },
      ],
      responseMappings: [],
      successRule: 'code=0',
      billableRule: '',
      providerOrderPath: '',
      businessCodePath: 'code',
      messagePath: 'message',
      extraConfig: { adapter: 'generic_http' },
    });

    expect(config).toMatchObject({
      adapter: 'generic_http',
      upstream_method: 'GET',
      upstream_path: '/v1/query',
      request_mappings: [{ source: 'number', target: 'no', location: 'query' }],
      success_rule: 'code=0',
      billable_rule: null,
    });
  });

  it('creates the save and preview payload from one normalized route form', () => {
    const payload = buildRoutePayload({
      productId: 1,
      providerId: 2,
      credentialId: undefined,
      priority: 10,
      costPrice: 0.02,
      timeoutMs: 5000,
      retryLimit: 1,
      status: 'active',
      sampleRequest: { mobile: '13800138000' },
      config: {
        upstreamMethod: 'POST',
        upstreamPath: '/verify',
        contentType: 'application/json',
        responseMode: 'mapped',
        requestMappings: [],
        responseMappings: [],
        successRule: 'code=200',
        billableRule: 'code=200',
        providerOrderPath: '',
        businessCodePath: 'code',
        messagePath: 'message',
        extraConfig: {},
      },
    });

    expect(payload).toMatchObject({
      product_id: 1,
      provider_id: 2,
      credential_id: null,
      cost_price: '0.020000',
      sample_request: { mobile: '13800138000' },
      config: { upstream_method: 'POST', upstream_path: '/verify' },
    });
  });

  it('converts supplier headers to editable rows and trims them on save', () => {
    expect(
      providerHeadersToRows({
        'X-Client-Version': ' 2026-08 ',
        'Accept': 'application/json',
      }).map(({ name, value }) => ({ name, value }))
    ).toEqual([
      { name: 'X-Client-Version', value: ' 2026-08 ' },
      { name: 'Accept', value: 'application/json' },
    ]);

    expect(
      providerHeaderRowsToRecord([
        { rowId: 1, name: ' X-Client-Version ', value: ' 2026-08 ' },
        { rowId: 2, name: '', value: '' },
      ])
    ).toEqual({ 'X-Client-Version': '2026-08' });
  });

  it('rejects duplicate or secret supplier headers before saving', () => {
    expect(() =>
      providerHeaderRowsToRecord([
        { rowId: 1, name: 'X-Trace', value: 'one' },
        { rowId: 2, name: 'x-trace', value: 'two' },
      ])
    ).toThrow('请求头名称不能重复');
    expect(() =>
      providerHeaderRowsToRecord([
        { rowId: 1, name: 'Authorization', value: 'Bearer secret' },
      ])
    ).toThrow('密钥型请求头');
  });

  it('reports incomplete visual route fields before preview or save', () => {
    const form = routeConfigToForm({
      upstream_method: 'POST',
      upstream_path: '',
      response_mode: 'mapped',
      request_mappings: [{ source: 'mobile', target: '', location: 'body' }],
      response_mappings: [{ source_path: '', target: 'matched' }],
      success_rule: '',
    });

    expect(validateRouteVisualConfig(form)).toEqual([
      '请填写上游路径',
      '请完整填写第 1 条请求参数映射',
      '请完整填写第 1 条响应字段映射',
      '请填写成功判定规则',
    ]);
  });
});
