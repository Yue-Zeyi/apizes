/**
 * 打包体积分析：执行 `pnpm report` 时生成
 * node_modules/.cache/visualizer/stats.html 并自动打开，普通构建不启用。
 */
import visualizer from 'rollup-plugin-visualizer';

export default function configVisualizerPlugin() {
  if (process.env.REPORT === 'true') {
    return visualizer({
      filename: './node_modules/.cache/visualizer/stats.html',
      open: true,
      gzipSize: true,
      brotliSize: true,
    });
  }
  return [];
}
