import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const MARKET_VIEW_PATH = fileURLToPath(
  new URL('./MarketView.vue', import.meta.url)
);

describe('market desktop layout', () => {
  it('uses a category strip and product cards with direct actions', () => {
    const source = readFileSync(MARKET_VIEW_PATH, 'utf8');

    expect(source).toContain('class="market-category-strip"');
    expect(source).toContain('class="market-product-list"');
    expect(source).toContain('market-product-row market-product-card');
    expect(source).toContain('market-product-card');
    expect(source).toContain('role="link"');
    expect(source).toContain('@click.stop="openDebug(product.id)"');
    expect(source).toContain('@click.stop="openDetail(product.id)"');
    expect(source).toContain('@press-enter="applyKeywordFromInputEvent"');
    expect(source).toMatch(/<a-select\s+[^>]*class="billing-mode-select"/s);
    expect(source).toMatch(
      /:deep\(\.billing-mode-select\)\s*{[^}]*flex:\s*0 0 180px[^}]*width:\s*180px/s
    );
    expect(source).toMatch(/\.result-count\s*{[^}]*white-space:\s*nowrap/s);
    expect(source).not.toContain('class="category-rail"');
  });
});
