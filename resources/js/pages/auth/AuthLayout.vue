<template>
    <main class="container py-5" style="max-width: 440px">
        <header class="mb-4 text-center">
            <img v-if="logo" :src="logo" alt="" class="mb-3" style="max-height: 64px">
            <h1 class="h4 mb-1">{{ title }}</h1>
            <p v-if="subtitle" class="text-body-secondary mb-0">{{ subtitle }}</p>
        </header>
        <slot />
        <footer class="mt-4 d-flex justify-content-center">
            <label class="visually-hidden" for="auth-locale">{{ $t('common.language') }}</label>
            <select id="auth-locale" class="form-select form-select-sm w-auto" :value="$i18n.locale" @change="changeLocale">
                <option v-for="locale in locales" :key="locale.code" :value="locale.code">{{ locale.name }}</option>
            </select>
        </footer>
    </main>
</template>

<script>
import { applyAccent } from '@/app/branding';
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';
import { useSessionStore } from '@/stores/session';

/** The frame around every sign-in screen: the school's name and logo, and the language picker. */
export default {
    name: 'AuthLayout',

    props: {
        heading: { type: String, default: null },
    },

    data() {
        return { locales: SUPPORTED_LOCALES, workspace: null };
    },

    computed: {
        place() {
            return this.workspace?.school || this.workspace?.organization || null;
        },
        title() {
            return this.heading || this.place?.name || this.$t('auth.productName');
        },
        subtitle() {
            if (this.heading) return this.place?.name || null;
            return this.place?.name_local || null;
        },
        logo() {
            return this.place?.branding?.logo_url || null;
        },
    },

    async created() {
        try {
            this.workspace = await useSessionStore().loadWorkspace();
            applyAccent(this.workspace?.school?.branding?.accent);
        } catch {
            this.workspace = null;
        }
    },

    methods: {
        changeLocale(event) {
            setLocale(event.target.value);
        },
    },
};
</script>
