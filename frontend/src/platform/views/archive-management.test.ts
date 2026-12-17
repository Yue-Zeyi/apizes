import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

const VIEW_PATH = fileURLToPath(
  new URL('./ArchiveManagementView.vue', import.meta.url)
);

describe('archive management observability', () => {
  it('shows persisted archive batch and compression metadata in Chinese', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('归档批次');
    expect(source).toContain('压缩前大小');
    expect(source).toContain('archive_batch_count');
    expect(source).toContain('archived_original_bytes');
    expect(source).toContain('unmeasured_batch_count');
  });

  it('distinguishes the current target disk from the latest archive disk', () => {
    const source = readFileSync(VIEW_PATH, 'utf8');

    expect(source).toContain('当前写入磁盘');
    expect(source).toContain('最近文件磁盘');
    expect(source).toContain('latest_archive_disk');
    expect(source).toContain('历史归档批次缺少实际存储大小');
  });
});
