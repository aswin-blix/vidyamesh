<template>
    <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
        <div>
            <p class="text-body-secondary small mb-1">{{ $t('auth.productName') }}</p>
            <h1 class="h3 mb-1">{{ title }}</h1>
            <p v-if="intro" class="text-body-secondary mb-0">{{ intro }}</p>
        </div>
        <div>
            <label for="signup-locale" class="form-label small mb-1">{{ $t('common.language') }}</label>
            <select id="signup-locale" class="form-select form-select-sm" :value="$i18n.locale" @change="changeLocale">
                <option v-for="locale in locales" :key="locale.code" :value="locale.code">{{ locale.name }}</option>
            </select>
        </div>
    </div>
</template>

<script>
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';

/** Title and language choice for the public sign-up pages, which have no app shell. */
export default {
    name: 'SignUpHeader',
    props: {
        title: { type: String, required: true },
        intro: { type: String, default: null },
    },
    data() {
        return { locales: SUPPORTED_LOCALES };
    },
    methods: {
        changeLocale(event) {
            setLocale(event.target.value);
        },
    },
};
</script>
