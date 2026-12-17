import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const CONFIG_PATH = fileURLToPath(
  new URL('./vite.config.dev.ts', import.meta.url)
);

describe('development API proxy', () => {
  it('proxies exact API and CSRF boundaries while leaving /api-keys to the SPA', () => {
    const source = readFileSync(CONFIG_PATH, 'utf8');

    expect(source).toContain("'^/api(?:/|$)':");
    expect(source).toContain("'^/sanctum(?:/|$)':");
    expect(source).not.toContain("'/api':");
    expect(source).not.toContain("'/sanctum':");
  });
});
