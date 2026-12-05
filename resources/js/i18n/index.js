import { createI18n } from 'vue-i18n';
import en from './locales/en';
import ta from './locales/ta';
import hi from './locales/hi';

export const SUPPORTED_LOCALES = [
    { code: 'en', name: 'English' },
    { code: 'ta', name: 'தமிழ்' },
    { code: 'hi', name: 'हिन्दी' },
];

const STORAGE_KEY = 'vidyamesh.locale';

function initialLocale() {
    const saved = window.localStorage.getItem(STORAGE_KEY);

    return SUPPORTED_LOCALES.some((locale) => locale.code === saved) ? saved : 'en';
}

const i18n = createI18n({
    legacy: true,
    locale: initialLocale(),
    fallbackLocale: 'en',
    messages: { en, ta, hi },
});

export function setLocale(code) {
    i18n.global.locale = code;
    window.localStorage.setItem(STORAGE_KEY, code);
    document.documentElement.setAttribute('lang', code);
}

export default i18n;
