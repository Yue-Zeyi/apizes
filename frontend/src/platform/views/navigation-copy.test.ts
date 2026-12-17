import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const readPlatformFile = (relativePath: string) =>
  readFileSync(fileURLToPath(new URL(relativePath, import.meta.url)), 'utf8');

describe('platform navigation copy', () => {
  it('uses 接口市场 as the customer-facing market name', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const marketSource = readPlatformFile('./MarketView.vue');
    const productDetailSource = readPlatformFile('./ProductDetailView.vue');

    expect(routerSource).toContain("meta: { title: '接口市场' }");
    expect(shellSource).toContain("{ label: '接口市场', path: '/market'");
    expect(marketSource).toContain('<h2>接口市场</h2>');
    expect(productDetailSource).toContain('返回接口市场');
    expect(
      `${routerSource}${shellSource}${marketSource}${productDetailSource}`
    ).not.toMatch(/API 商品中心|返回商品中心/);
  });

  it('uses 密钥管理 and 密钥 for customer-facing API key operations', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const apiKeysSource = readPlatformFile('./ApiKeysView.vue');
    const dashboardSource = readPlatformFile('./DashboardView.vue');
    const productDetailSource = readPlatformFile('./ProductDetailView.vue');
    const debugConsoleSource = readPlatformFile('../utils/debug-console.ts');

    expect(routerSource).toContain("meta: { title: '密钥管理' }");
    expect(shellSource).toContain("{ label: '密钥管理', path: '/api-keys'");
    expect(apiKeysSource).toContain('<h2>密钥管理</h2>');
    expect(dashboardSource).toContain('管理密钥');
    expect(dashboardSource).toContain('<router-link to="/market"');
    expect(productDetailSource).toContain('管理密钥');
    expect(
      `${routerSource}${shellSource}${apiKeysSource}${dashboardSource}${productDetailSource}${debugConsoleSource}`
    ).not.toContain('API Key');
  });

  it('exposes the 对接说明 entry below 密钥管理', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const apiKeysSource = readPlatformFile('./ApiKeysView.vue');
    const docsSource = readPlatformFile('./DeveloperDocsView.vue');

    expect(routerSource).toContain("path: 'developer-docs'");
    expect(routerSource).toContain("meta: { title: '对接说明' }");
    expect(shellSource).toContain(
      "{ label: '对接说明', path: '/developer-docs', icon: 'icon-book' }"
    );
    expect(shellSource).toMatch(
      /label: '密钥管理', path: '\/api-keys'[\s\S]{0,160}label: '对接说明', path: '\/developer-docs'/
    );
    expect(shellSource).not.toMatch(
      /label: '对接说明', path: '\/developer-docs'[\s\S]{0,160}label: '密钥管理', path: '\/api-keys'/
    );
    expect(apiKeysSource).toContain("router.push('/developer-docs')");
    expect(apiKeysSource).toContain('对接说明');
    expect(shellSource).toContain('content="对接说明"');
    expect(shellSource).toContain('aria-label="打开对接说明"');
    expect(docsSource).toContain('<h2>对接说明</h2>');
    expect(docsSource).toContain('新手接入');
    expect(docsSource).not.toContain('完整接口规范');
    expect(docsSource).not.toContain('openOpenApi');
  });

  it('keeps seeded customer instructions on the 密钥管理 terminology', () => {
    const seedSource = readPlatformFile(
      '../../../../backend/database/seeders/DatabaseSeeder.php'
    );

    expect(seedSource).toContain('在密钥管理中创建调用密钥');
    expect(seedSource).toContain("'name' => '演示调用密钥'");
    expect(seedSource).not.toContain('创建 API Key');
    expect(seedSource).not.toContain('API Key 页面');
  });

  it('uses 财务订单 as the customer-facing wallet and order name', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const walletSource = readPlatformFile('./WalletView.vue');

    expect(routerSource).toContain("meta: { title: '财务订单' }");
    expect(shellSource).toContain("{ label: '财务订单', path: '/wallet'");
    expect(walletSource).toContain('<h2>财务订单</h2');
    expect(`${routerSource}${shellSource}${walletSource}`).not.toContain(
      '钱包与订单'
    );
  });

  it('uses 推广中心 as the customer-facing referral name', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const referralSource = readPlatformFile('./ReferralView.vue');

    expect(routerSource).toContain("meta: { title: '推广中心' }");
    expect(shellSource).toContain("{ label: '推广中心', path: '/referral'");
    expect(referralSource).toContain('<h2>推广中心</h2');
    expect(`${routerSource}${shellSource}${referralSource}`).not.toContain(
      '推广与佣金'
    );
  });

  it('uses 供应渠道 as the supplier operations page name', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const providerSource = readPlatformFile('./ProviderManagementView.vue');

    expect(routerSource).toContain("title: '供应渠道'");
    expect(shellSource).toContain("label: '供应渠道'");
    expect(providerSource).toContain('<h2>供应渠道</h2>');
    expect(`${routerSource}${shellSource}`).not.toContain('供应商管理');
  });

  it('uses 实名审核 as the identity review menu name', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const identitySource = readPlatformFile('./IdentityReviewView.vue');

    expect(routerSource).toContain("title: '实名审核'");
    expect(shellSource).toContain("label: '实名审核'");
    expect(identitySource).toContain('<h2>实名审核</h2');
    expect(`${routerSource}${shellSource}${identitySource}`).not.toContain(
      '实名认证审核'
    );
  });

  it('keeps customer shortcuts on canonical market routes', () => {
    const dashboardSource = readPlatformFile('./DashboardView.vue');
    const packagesSource = readPlatformFile('./MyPackagesView.vue');

    expect(dashboardSource).not.toContain('to="/products"');
    expect(packagesSource).toContain("$router.push('/market')");
    expect(packagesSource).not.toContain("$router.push('/packages')");
  });

  it('does not expose demo accounts in the login bundle', () => {
    const loginSource = readPlatformFile('./LoginView.vue');

    expect(loginSource).not.toContain('演示账户');
    expect(loginSource).not.toContain('fillDemo');
    expect(loginSource).not.toContain('Demo123!');
    expect(loginSource).not.toContain('Admin123!');
    expect(loginSource).not.toContain('SuperAdmin2026!');
  });

  it('does not hard-code backend access to built-in role names', () => {
    const routerSource = readPlatformFile('../router/index.ts');
    const shellSource = readPlatformFile('../layouts/AppShell.vue');
    const accessSource = readPlatformFile('./AccessManagementView.vue');

    expect(routerSource).not.toContain("roles: ['operator'");
    expect(shellSource).not.toContain("roles: ['operator'");
    expect(accessSource).not.toContain("roles.includes('super_admin')");
  });
});
