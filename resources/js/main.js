import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import i18n from './i18n';
import can from './directives/can';
import './styles/app.scss';

createApp(App)
    .use(createPinia())
    .use(router)
    .use(i18n)
    .directive('can', can)
    .mount('#app');
