import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./ProductEditorView.vue', import.meta.url)
);

describe('product editor mobile layout', () => {
  it('keeps the editor loading surface full width across every tab', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /<a-spin\s+:loading="loading"\s+class="editor-spin"/
    );
    expect(source).toMatch(
      /:deep\(\.editor-spin\)\s*{[^}]*display:\s*block[^}]*width:\s*100%/s
    );
  });

  it('stacks Arco grid fields into readable full-width rows', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /@media \(max-width:\s*620px\)[\s\S]*\.editor-content\s+:deep\(\.arco-grid\)\s*{[^}]*display:\s*block/s
    );
    expect(source).toMatch(
      /\.editor-content\s+:deep\(\.arco-grid-item\)\s*{[^}]*width:\s*100%/s
    );
  });

  it('contains wide package and route tables inside horizontal scrollers', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain(':scroll="{ x: 950 }"');
    expect(source).toContain(':scroll="{ x: 960 }"');
    expect(source.match(/class="editor-table-scroll"/g) || []).toHaveLength(2);
    expect(source).toMatch(
      /\.editor-table-scroll\s*{[^}]*width:\s*100%[^}]*max-width:\s*100%[^}]*overflow-x:\s*auto/s
    );
  });
});
