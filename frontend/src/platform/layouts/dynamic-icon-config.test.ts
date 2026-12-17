import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import dynamicIcons from '../dynamic-icons';

const SOURCE_PATHS = [
  fileURLToPath(new URL('./AppShell.vue', import.meta.url)),
  ...[
    'AdminDashboardView.vue',
    'AccountCenterView.vue',
    'MarketView.vue',
    'ProductDetailView.vue',
    'ProductEditorView.vue',
    'ProductManagementView.vue',
    'SystemSettingsView.vue',
  ].map((name) => fileURLToPath(new URL(`../views/${name}`, import.meta.url))),
];

const ICON_ROOT = fileURLToPath(
  new URL(
    '../../../node_modules/@arco-design/web-vue/es/icon/',
    import.meta.url
  )
);
const SRC_ROOT = fileURLToPath(new URL('../../../src', import.meta.url));

const sourceFiles = (directory: string): string[] =>
  readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = `${directory}/${entry.name}`;
    if (entry.isDirectory()) return sourceFiles(path);
    return /\.(vue|ts)$/.test(entry.name) ? [path] : [];
  });

describe('dynamic Arco icon configuration', () => {
  it('registers every string-addressed platform icon explicitly', () => {
    const iconNames = sourceFiles(SRC_ROOT).flatMap((sourcePath) => {
      if (/\.test\.ts$/.test(sourcePath)) return [];
      const source = readFileSync(sourcePath, 'utf8');
      return [...source.matchAll(/icon:\s*'(icon-[^']+)'/g)].map(
        (match) => match[1]
      );
    });

    expect(iconNames.length).toBeGreaterThan(0);
    const missing = [...new Set(iconNames)].filter(
      (iconName) => !dynamicIcons[iconName]
    );
    expect(missing).toEqual([]);

    // A few category/product records predate Arco's current icon names and
    // intentionally use aliases (for example icon-building and icon-brackets).
    const registeredComponents = Object.values(dynamicIcons);
    expect(registeredComponents.length).toBeGreaterThan(0);
    expect(existsSync(`${ICON_ROOT}icon-code-block/index.js`)).toBe(true);
    expect(existsSync(`${ICON_ROOT}icon-home/index.js`)).toBe(true);
  });

  it('keeps nested admin routes attached to their visible menu item', () => {
    const shellSource = readFileSync(SOURCE_PATHS[0], 'utf8');

    expect(shellSource).toMatch(/path\.startsWith\(`\$\{item\.path\}\/`\)/);
    expect(shellSource).toContain("'.app-sidebar .arco-menu-selected'");
    expect(shellSource).toContain("scrollIntoView({ block: 'nearest' })");
  });

  it('uses only icon components shipped by Arco', () => {
    const iconNames = sourceFiles(SRC_ROOT).flatMap((sourcePath) => {
      const source = readFileSync(sourcePath, 'utf8');
      return [...source.matchAll(/<icon-([a-z0-9-]+)/g)].map(
        (match) => match[1]
      );
    });

    expect(
      [...new Set(iconNames)].filter(
        (iconName) => !existsSync(`${ICON_ROOT}icon-${iconName}/index.js`)
      )
    ).toEqual([]);
  });
});
