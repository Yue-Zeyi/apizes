import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./ProviderManagementView.vue', import.meta.url)
);

describe('provider credential form', () => {
  it('prevents browser password managers from filling upstream secrets', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toMatch(
      /<a-form\s+:model="credentialForm"\s+layout="vertical"\s+autocomplete="off"/
    );
    expect(source).toMatch(
      /<a-input\s+v-model="secret\.key"[^>]*:name="`credential-key-\$\{secret\.rowId\}`"[^>]*autocomplete="off"/s
    );
    expect(source).toMatch(
      /<a-input-password\s+v-model="secret\.value"[^>]*:name="`credential-secret-\$\{secret\.rowId\}`"[^>]*autocomplete="new-password"/s
    );
  });
});
