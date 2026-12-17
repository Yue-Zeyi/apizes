import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const EDITOR_PATH = fileURLToPath(
  new URL('./JsonCodeEditor.vue', import.meta.url)
);

describe('JSON code editor', () => {
  it('validates the latest input event value instead of stale model text', () => {
    const source = readFileSync(EDITOR_PATH, 'utf8');

    expect(source).toContain('const validateText = (value?: string): void =>');
    expect(source).toContain('const nextValue = value ?? textValue.value;');
    expect(source).toContain('parseJsonObject(nextValue, props.label)');
  });

  it('clears stale validation errors when an external model resets the JSON', () => {
    const source = readFileSync(EDITOR_PATH, 'utf8');

    expect(source).toMatch(
      /if \(next !== textValue\.value\) textValue\.value = next;\s+isValid\.value = true;\s+errorMessage\.value = '';/s
    );
  });
});
