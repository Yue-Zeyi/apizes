import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./SystemSettingsView.vue', import.meta.url)
);

describe('system settings integration checks', () => {
  it('provides saved-configuration checks for storage and both payment channels', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('测试当前存储');
    expect(source).toContain('校验支付宝');
    expect(source).toContain('校验微信支付');
    expect(source).toContain("url: '/admin/v1/settings/tests/storage'");
    expect(source).toMatch(
      /url: `\/admin\/v1\/settings\/tests\/payment\/\$\{channel\}`/
    );
    expect(source).toContain('class="integration-check-result"');
    expect(source).toContain('测试不会创建真实支付订单');
  });

  it('uses the atomic batch endpoint for group and global saves', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /const saveItems = async[\s\S]*url: '\/admin\/v1\/settings'[\s\S]*method: 'put'[\s\S]*data: \{ settings \}/
    );
    expect(source).toMatch(
      /const saveGroup = async[\s\S]*await saveItems\(activeItems\.value/
    );
    expect(source).toMatch(
      /const saveAll = async[\s\S]*await saveItems\(\s*groups\.value\.flatMap/
    );
  });

  it('keeps payment products independently authorized and searchable', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('支付产品授权矩阵');
    expect(source).toContain('支付宝电脑网站支付');
    expect(source).toContain('navigateSettingGroup');
    expect(source).toContain('所需凭证');
    expect(source).toContain('只看未完成');
    expect(source).toContain('const paymentProductState = (');
    expect(source).toContain("return { label: '未授权', color: 'orange' }");
    expect(source).toContain('implemented: false');
    expect(source).toContain('const normalizeCredentialKey =');
    expect(source).toContain('凭证待完善');
  });

  it('provides dedicated channel pages so credentials are not mixed', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');
    const routerSource = readFileSync(
      fileURLToPath(new URL('../router/index.ts', import.meta.url)),
      'utf8'
    );

    expect(routerSource).toContain(
      "path: 'admin/settings/payment/:channel(alipay|wechat|common)'"
    );
    expect(source).toContain('仅展示该渠道的产品授权和商户凭证');
    expect(source).toContain('navigatePaymentChannel');
  });

  it('provides configurable SMS providers with a safe dry-run check', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('短信验证码服务');
    expect(source).toContain('阿里云短信');
    expect(source).toContain('腾讯云短信');
    expect(source).toContain('自定义 HTTP');
    expect(source).toContain("url: '/admin/v1/settings/tests/sms'");
    expect(source).toContain('data: { dry_run: true }');
    expect(source).toContain("'sms.custom_headers'");
    expect(source).toContain("'sms.custom_query'");
    expect(source).toContain("'sms.custom_body'");
    expect(source).toContain("slug === 'sms'");
    expect(source).toContain('query: { group: slug }');
    expect(source).toContain('slug === queryGroup');
  });

  it('keeps settings index cards in explicit icon, copy, and arrow slots', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /\.settings-index-icon\s*\{[^}]*grid-column:\s*1[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.settings-index-copy\s*\{[^}]*grid-column:\s*2[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toMatch(
      /\.settings-index-arrow\s*\{[^}]*grid-column:\s*3[^}]*grid-row:\s*1 \/ 3/s
    );
    expect(source).toContain('settings-empty-state');
  });
});
