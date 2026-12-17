import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const readView = (name: string): string =>
  readFileSync(fileURLToPath(new URL(`./${name}`, import.meta.url)), 'utf8');

describe('认证页面运行时品牌配置', () => {
  it.each(['LoginView.vue', 'RegisterView.vue', 'ResetPasswordView.vue'])(
    '%s loads and renders public site configuration',
    (viewName) => {
      const source = readView(viewName);

      expect(source).toContain(
        "import { useSiteRuntime } from '../composables/use-site-runtime'"
      );
      expect(source).toContain('siteConfig.logo_url ||');
      expect(source).toContain('{{ siteName }}');
      expect(source).toContain('onMounted(loadSiteConfig)');
      expect(source).not.toMatch(/<h1>\s*Apizes\s*<\/h1>/);
      expect(source).not.toContain('本地开发环境');
      expect(source).not.toContain('· 在线');
      expect(source).not.toContain('class="login-status"><i>');
    }
  );
});
