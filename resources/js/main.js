import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import i18n, { restoreLocale } from './i18n';
import can from './directives/can';
import Vue3Toastify from 'vue3-toastify';
import 'vue3-toastify/dist/index.css';
import '@fontsource-variable/inter';
import '@fontsource/noto-sans-tamil/400.css';
import '@fontsource/noto-sans-tamil/600.css';
import '@fontsource/noto-sans-devanagari/400.css';
import '@fontsource/noto-sans-devanagari/600.css';
import './styles/app.scss';
import { setClientHooks } from './api/client';
import { useSessionStore } from './stores/session';
import { notifyError } from './utils/notify';

const pinia = createPinia();

setClientHooks({
    // The session ended on the server: go to the sign-in page, then come back here.
    onSignedOut() {
        const session = useSessionStore(pinia);
        if (!session.signedIn) return;
        session.ended();
        const here = router.currentRoute.value;
        router.replace({ name: 'sign-in', query: here.meta.requiresAuth ? { next: here.fullPath } : {} });
    },
    onServerError(requestId) {
        const t = i18n.global.t;
        notifyError(requestId ? t('errors.serverWithReference', { reference: requestId.slice(0, 8) }) : t('errors.network'));
    },
});

restoreLocale().finally(() => {
    createApp(App)
        .use(pinia)
        .use(router)
        .use(i18n)
        .directive('can', can)
        .use(Vue3Toastify, { position: 'top-right', theme: 'colored', limit: 3 })
        .mount('#app');
});
