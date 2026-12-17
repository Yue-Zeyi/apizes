import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const COMPOSABLE_PATH = fileURLToPath(
  new URL('./use-site-runtime.ts', import.meta.url)
);

describe('站点配置与运行状态共享读取层', () => {
  it('exists and reads only the public site and health endpoints', () => {
    expect(existsSync(COMPOSABLE_PATH)).toBe(true);
    const source = readFileSync(COMPOSABLE_PATH, 'utf8');

    expect(source).toContain("url: '/site-config'");
    expect(source).toContain("url: '/health'");
    expect(source).toContain("name: 'Apizes'");
    expect(source).toMatch(/document\.title = `\$\{siteName\.value\} 控制台`/);
  });

  it('keeps public branding non-blocking and exposes a retryable health error', () => {
    const source = readFileSync(COMPOSABLE_PATH, 'utf8');

    expect(source).toMatch(
      /loadSiteConfig[\s\S]*catch[\s\S]*return siteConfig\.value/
    );
    expect(source).toContain('healthError.value = true');
    expect(source).toContain('healthCheckedAt.value = new Date()');
    expect(source).toContain('loadHealth');
  });
});
