/**
 * 生产构建为每个产物额外输出 .gz 压缩包。
 * https://github.com/anncwb/vite-plugin-compression
 */
import type { Plugin } from 'vite';
import compressPlugin from 'vite-plugin-compression';

export default function configCompressPlugin(): Plugin {
  return compressPlugin({ ext: '.gz' });
}
