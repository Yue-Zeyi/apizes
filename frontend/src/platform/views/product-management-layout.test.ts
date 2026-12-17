import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./ProductManagementView.vue', import.meta.url)
);

describe('product management filters', () => {
  it('keeps Arco filter controls bounded and the result count on one line', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /<a-input-search\s+[^>]*class="product-filter-search"/s
    );
    expect(source.match(/class="product-filter-select"/g)).toHaveLength(2);
    expect(source).toMatch(
      /\.product-admin-filters\s+:deep\(\.product-filter-search\)\s*{[^}]*flex:\s*0 0 280px[^}]*width:\s*280px/s
    );
    expect(source).toMatch(
      /:deep\(\.product-filter-select\)\s*{[^}]*flex:\s*0 0 170px[^}]*width:\s*170px/s
    );
    expect(source).toMatch(
      /\.product-admin-filters\s*>\s*span\s*{[^}]*white-space:\s*nowrap/s
    );
  });
});
