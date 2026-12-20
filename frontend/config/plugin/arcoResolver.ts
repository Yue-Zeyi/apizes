/**
 * Arco Design Vue 组件按需引入：模板里直接写 <a-xxx>，不需要逐个注册。
 * https://github.com/antfu/unplugin-vue-components
 * https://arco.design/vue/docs/start
 */
import Components from 'unplugin-vue-components/vite';
import { ArcoResolver } from 'unplugin-vue-components/resolvers';

export default function configArcoResolverPlugin() {
  return Components({
    dirs: [], // 不扫描 src/components，只解析 Arco 组件
    deep: false,
    resolvers: [ArcoResolver()],
  });
}
