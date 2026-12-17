import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const source = readFileSync(
  fileURLToPath(new URL('./ApiDebugPanel.vue', import.meta.url)),
  'utf8'
);

describe('API debug panel', () => {
  it('contains form and JSON modes, real billing feedback, history, and code samples', () => {
    expect(source).toContain('参数表单');
    expect(source).toContain('JSON 模式');
    expect(source).toContain('真实调用');
    expect(source).toContain('debug-history');
    expect(source).toContain('cURL');
    expect(source).toContain('JavaScript');
    expect(source).toContain('PHP');
    expect(source).toContain('JsonCodeEditor');
    expect(source).toContain('复制代码');
    expect(source).toContain('<span>请求</span>');
    expect(source).toContain('<span>响应</span>');
    expect(source).not.toMatch(/<span>REQUEST<\/span>|<span>RESPONSE<\/span>/);
  });
});
