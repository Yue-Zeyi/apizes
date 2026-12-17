import { describe, expect, it } from 'vitest';
import * as debugConsole from './debug-console';
import {
  buildCodeSamples,
  buildDebugFields,
  buildDebugPayload,
  validateDebugPayload,
} from './debug-console';

describe('online debug helpers', () => {
  it('builds copyable curl JavaScript PHP and Python samples with gateway headers', () => {
    const samples = buildCodeSamples({
      method: 'POST',
      endpoint: '/api/v1/logistics/query',
      payload: { tracking_number: 'SF123' },
      origin: 'https://api.example.com',
    });

    expect(samples.curl).toContain('Authorization: Bearer YOUR_CALL_SECRET');
    expect(Object.values(samples).join('\n')).not.toContain('YOUR_API_KEY');
    expect(samples.curl).toContain('Idempotency-Key: request_');
    expect(samples.curl).toContain(
      'https://api.example.com/api/v1/logistics/query'
    );
    expect(samples.javascript).toContain("fetch('https://api.example.com");
    expect(samples.php).toContain("CURLOPT_URL => 'https://api.example.com");
    expect(samples.php).toContain("'tracking_number' => 'SF123'");
    expect(samples.python).toContain('requests.request(');
    expect(samples.python).toContain(
      "'Authorization': 'Bearer YOUR_CALL_SECRET'"
    );
    expect(samples.python).toContain("json={'tracking_number': 'SF123'}");
    expect(samples.curl).not.toMatch(/\n\+/);
  });

  it('places GET payload fields in the query string without body headers', () => {
    const samples = buildCodeSamples({
      method: 'GET',
      endpoint: '/api/v1/logistics/query',
      payload: {
        tracking_number: 'SF 123',
        options: { latest: true },
      },
      origin: 'https://api.example.com',
    });

    Object.values(samples).forEach((sample) => {
      expect(sample).toContain('tracking_number=SF%20123');
      expect(sample).toContain('options%5Blatest%5D=true');
      expect(sample).not.toContain('Content-Type');
    });
    expect(samples.curl).not.toContain('--data');
    expect(samples.javascript).not.toContain('body:');
    expect(samples.php).not.toContain('CURLOPT_POSTFIELDS');
    expect(samples.python).not.toMatch(/\n\s+(json|data|files)=/);
  });

  it('generates a fresh idempotency key in every language sample', () => {
    const samples = buildCodeSamples({
      method: 'POST',
      endpoint: '/api/v1/identity/check',
      payload: { realName: '张三' },
      origin: 'https://api.example.com',
    });

    expect(samples.curl).toContain('openssl rand -hex 16');
    expect(samples.javascript).toContain('crypto.randomUUID()');
    expect(samples.php).toContain('random_bytes(16)');
    expect(samples.python).toContain('uuid4().hex');
    expect(Object.values(samples).join('\n')).not.toContain('request_001');
  });

  it('uses the configured form, multipart, and query transports', () => {
    const input = {
      method: 'POST',
      endpoint: '/api/v1/form/submit',
      payload: { name: '张三', count: 2 },
      origin: 'https://api.example.com',
    };
    const formSamples = buildCodeSamples({
      ...input,
      contentType: 'application/x-www-form-urlencoded',
    });
    const multipartSamples = buildCodeSamples({
      ...input,
      contentType: 'multipart/form-data',
    });
    const querySamples = buildCodeSamples({
      ...input,
      contentType: 'query',
    });

    expect(formSamples.curl).toContain(
      'Content-Type: application/x-www-form-urlencoded'
    );
    expect(formSamples.curl).toContain('--data-urlencode');
    expect(formSamples.javascript).toContain('new URLSearchParams');
    expect(formSamples.php).toContain('http_build_query($payload)');
    expect(formSamples.python).toContain('data=payload');

    expect(multipartSamples.curl).toContain('--form');
    expect(multipartSamples.javascript).toContain('new FormData()');
    expect(multipartSamples.php).toContain('CURLOPT_POSTFIELDS => $payload');
    expect(multipartSamples.python).toContain('files=files');
    expect(Object.values(multipartSamples).join('\n')).not.toContain(
      'Content-Type: multipart/form-data'
    );

    Object.values(querySamples).forEach((sample) => {
      expect(sample).toContain('name=%E5%BC%A0%E4%B8%89');
      expect(sample).toContain('count=2');
    });
    expect(querySamples.curl).not.toContain('--data');
  });

  it('extracts metered call metadata from a failed debugger response', () => {
    expect(debugConsole).toHaveProperty('extractDebugResult');
    const { extractDebugResult } = debugConsole as typeof debugConsole & {
      extractDebugResult: (value: unknown) => Record<string, unknown> | null;
    };

    expect(
      extractDebugResult({
        request_id: 'req_http_envelope',
        code: 'OK',
        message: 'success',
        data: {
          request_id: 'req_debug_failed',
          status: 'failed',
          result_code: 'UPSTREAM_REJECTED',
          data: { message: '上游拒绝请求' },
          billing_source: null,
          selling_amount: '0.000000',
          latency_ms: 32,
          idempotency_key: 'debug_01',
        },
      })
    ).toEqual(
      expect.objectContaining({
        request_id: 'req_debug_failed',
        status: 'failed',
        result_code: 'UPSTREAM_REJECTED',
      })
    );
    expect(extractDebugResult({ code: 'NETWORK_ERROR' })).toBeNull();
    expect(
      extractDebugResult({
        code: '403',
        message: '请求密钥KEY不正确！',
        data: null,
        meta: {
          debug_result: {
            request_id: 'req_debug_invalid_key',
            status: 'failed',
            result_code: '403',
            data: [],
            idempotency_key: 'debug_02',
            error_message: '请求密钥KEY不正确！',
          },
        },
      })
    ).toEqual(
      expect.objectContaining({
        result_code: '403',
        error_message: '请求密钥KEY不正确！',
      })
    );
  });

  it('hydrates top-level schema fields from examples and safe type defaults', () => {
    expect(
      buildDebugPayload(
        {
          type: 'object',
          properties: {
            name: { type: 'string' },
            count: { type: 'integer' },
            active: { type: 'boolean' },
            tags: { type: 'array' },
          },
        },
        { name: '测试' }
      )
    ).toEqual({ name: '测试', count: 0, active: false, tags: [] });
  });

  it('builds schema form metadata and returns Chinese validation messages', () => {
    const schema = {
      type: 'object',
      required: ['tracking_number', 'count'],
      properties: {
        tracking_number: { type: 'string', title: '运单号' },
        count: { type: 'integer', title: '查询次数' },
        mode: {
          type: 'string',
          title: '查询模式',
          enum: ['latest', 'all'],
        },
        options: { type: 'object', title: '扩展配置' },
        tags: { type: 'array', title: '标签' },
        enabled: { type: 'boolean', title: '是否启用' },
      },
    };

    expect(buildDebugFields(schema)).toEqual([
      expect.objectContaining({ name: 'tracking_number', required: true }),
      expect.objectContaining({ name: 'count', required: true }),
      expect.objectContaining({ name: 'mode', control: 'enum' }),
      expect.objectContaining({ name: 'options', control: 'json' }),
      expect.objectContaining({ name: 'tags', control: 'json' }),
      expect.objectContaining({ name: 'enabled', control: 'boolean' }),
    ]);
    expect(
      validateDebugPayload(
        { tracking_number: '', count: 1.5, mode: 'invalid' },
        schema
      )
    ).toEqual({
      tracking_number: '运单号为必填项',
      count: '查询次数必须是整数',
      mode: '查询模式不是可选值',
    });
  });
});
