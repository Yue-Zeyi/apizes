import { mergeConfig } from 'vite';
import eslint from 'vite-plugin-eslint';
import baseConfig from './vite.config.base';

export default mergeConfig(
  {
    mode: 'development',
    server: {
      host: '127.0.0.1',
      port: 5173,
      open: false,
      proxy: {
        '^/api(?:/|$)': {
          target: 'http://127.0.0.1:8000',
          changeOrigin: true,
        },
        '^/sanctum(?:/|$)': {
          target: 'http://127.0.0.1:8000',
          changeOrigin: true,
        },
      },
      fs: {
        strict: true,
      },
    },
    plugins: [
      eslint({
        cache: false,
        include: [
          'src/main.ts',
          'src/App.vue',
          'src/platform/**/*.ts',
          'src/platform/**/*.vue',
        ],
        exclude: ['node_modules'],
      }),
    ],
  },
  baseConfig
);
