import { createI18n } from 'vue-i18n';
import en from './locales/en';

export const SUPPORTED_LOCALES = [
    { code: 'en', name: 'English' },
    { code: 'ta', name: 'தமிழ்' },
    { code: 'hi', name: 'हिन्दी' },
];

const STORAGE_KEY = 'vidyamesh.locale';

// English comes with the first page; Tamil and Hindi load when someone chooses them (decision 123).
const LOADERS = {
    ta: () => import('./locales/ta'),
    hi: () => import('./locales/hi'),
};

const i18n = createI18n({
    legacy: true,
    locale: 'en',
    fallbackLocale: 'en',
    messages: { en },
});

async function load(code) {
    if (code === 'en' || i18n.global.availableLocales.includes(code)) return;
    const messages = await LOADERS[code]();
    i18n.global.setLocaleMessage(code, messages.default);
}

export async function setLocale(code) {
    if (!SUPPORTED_LOCALES.some((locale) => locale.code === code)) return;
    await load(code);
    i18n.global.locale = code;
    window.localStorage.setItem(STORAGE_KEY, code);
    document.documentElement.setAttribute('lang', code);
}

/** The language chosen last time on this device, loaded before the app is shown; English if it cannot load. */
export async function restoreLocale() {
    const saved = window.localStorage.getItem(STORAGE_KEY);
    if (!saved || saved === 'en') return;
    try {
        await setLocale(saved);
    } catch {
        i18n.global.locale = 'en';
    }
}

export default i18n;
