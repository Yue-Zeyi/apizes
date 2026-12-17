import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const read = (relativePath: string): string =>
  readFileSync(fileURLToPath(new URL(relativePath, import.meta.url)), 'utf8');

describe('Arco 按需加载构建契约', () => {
  it('uses the resolver in shared Vite config without production duplication', () => {
    const baseConfig = read('../../config/vite.config.base.ts');
    const productionConfig = read('../../config/vite.config.prod.ts');

    expect(baseConfig).toContain(
      "import configArcoResolverPlugin from './plugin/arcoResolver'"
    );
    expect(baseConfig).toContain('configArcoResolverPlugin()');
    expect(productionConfig).not.toContain('configArcoResolverPlugin');
    expect(productionConfig).not.toContain("arco: ['@arco-design/web-vue']");
    expect(productionConfig).toContain(
      "id.includes('/node_modules/@arco-design/web-vue/')"
    );
  });

  it('keeps Chinese locale while rejecting full component and icon plugins', () => {
    const mainSource = read('../main.ts');
    const appSource = read('../App.vue');

    expect(mainSource).not.toContain(
      "import ArcoVue from '@arco-design/web-vue'"
    );
    expect(mainSource).not.toContain(
      "import ArcoVueIcon from '@arco-design/web-vue/es/icon'"
    );
    expect(mainSource).not.toContain('app.use(ArcoVue');
    expect(mainSource).not.toContain('app.use(ArcoVueIcon');
    expect(mainSource).toContain('Object.entries(dynamicIcons)');
    expect(appSource).toContain('<a-config-provider :locale="zhCN">');
    expect(appSource).toContain(
      "import zhCN from '@arco-design/web-vue/es/locale/lang/zh-cn'"
    );
  });

  it('provides an explicit dynamic icon registry module', () => {
    const registryPath = fileURLToPath(
      new URL('./dynamic-icons.ts', import.meta.url)
    );

    expect(existsSync(registryPath)).toBe(true);
  });
});
