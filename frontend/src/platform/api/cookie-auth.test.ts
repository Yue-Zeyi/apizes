import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const read = (relative: string): string =>
  readFileSync(fileURLToPath(new URL(relative, import.meta.url)), 'utf8');

describe('console cookie authentication', () => {
  it('uses credentialed XSRF requests and retries one expired CSRF cookie', () => {
    const source = read('./client.ts');

    expect(source).toContain('withCredentials: true');
    expect(source).toContain('withXSRFToken: true');
    expect(source).toContain('/sanctum/csrf-cookie');
    expect(source).toContain('ensureCsrfCookie');
    expect(source).toMatch(/status\s*===\s*419/);
    expect(source).toContain('csrfRetried');
  });

  it('never stores or injects a JavaScript-readable console bearer token', () => {
    const source = [
      read('./client.ts'),
      read('../store/index.ts'),
      read('../views/RegisterView.vue'),
    ].join('\n');

    expect(source).not.toContain('TOKEN_KEY');
    expect(source).not.toContain('sessionStorage');
    expect(source).not.toMatch(/Authorization\s*=\s*`Bearer/);
    expect(source).toContain('acceptUser');
    expect(source).toContain('restoreAttempted');
  });
});
