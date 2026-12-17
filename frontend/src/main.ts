import { createApp } from 'vue';
import router from './platform/router';
import { pinia } from './platform/store';
import dynamicIcons from './platform/dynamic-icons';
import App from './App.vue';
import './platform/styles/index.less';

const app = createApp(App);

Object.entries(dynamicIcons).forEach(([name, component]) => {
  app.component(name, component);
});
app.use(pinia);
app.use(router);

app.mount('#app');
