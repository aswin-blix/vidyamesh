<template>
    <AppDropdown button-class="btn btn-light btn-sm d-flex align-items-center gap-2" :aria-label="$t('shell.profile')" end>
        <template #button>
            <span class="vm-avatar" aria-hidden="true">{{ initials }}</span>
            <span class="d-none d-md-inline">{{ me.name }}</span>
            <AppIcon name="chevronDown" />
        </template>
        <div class="px-3 py-2 border-bottom">
            <div class="fw-semibold">{{ me.name }}</div>
            <small class="text-body-secondary">{{ me.email || me.mobile }}</small>
        </div>
        <RouterLink :to="{ name: 'account' }" class="dropdown-item d-flex align-items-center gap-2">
            <AppIcon name="user" /> {{ $t('nav.account') }}
        </RouterLink>
        <RouterLink v-if="activeType === 'staff'" :to="{ name: 'my-record' }" class="dropdown-item d-flex align-items-center gap-2">
            <AppIcon name="file" /> {{ $t('staff.mine.title') }}
        </RouterLink>
        <h2 class="dropdown-header">{{ $t('common.language') }}</h2>
        <button
            v-for="locale in locales"
            :key="locale.code"
            type="button"
            class="dropdown-item d-flex justify-content-between"
            :lang="locale.code"
            :aria-pressed="$i18n.locale === locale.code"
            @click="chooseLocale(locale.code)"
        >
            {{ locale.name }}
            <AppIcon v-if="$i18n.locale === locale.code" name="check" />
        </button>
        <div class="dropdown-divider" />
        <button type="button" class="dropdown-item d-flex align-items-center gap-2" :disabled="busy" @click="signOut">
            <AppIcon name="logout" /> {{ $t('home.signOut') }}
        </button>
    </AppDropdown>
</template>

<script>
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { SUPPORTED_LOCALES, setLocale } from '@/i18n';
import { useSessionStore } from '@/stores/session';

/** The person's own menu: their account, the language of the screen, and signing out. */
export default {
    name: 'ProfileMenu',
    components: { AppDropdown, AppIcon },
    props: {
        me: { type: Object, required: true },
    },
    data() {
        return { busy: false, locales: SUPPORTED_LOCALES };
    },
    computed: {
        /** A member of staff has their own record (decision 103). */
        activeType() {
            return useSessionStore().activeMembership?.type ?? null;
        },
        initials() {
            return this.me.name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');
        },
    },
    methods: {
        chooseLocale(code) {
            setLocale(code);
        },
        async signOut() {
            this.busy = true;
            try {
                await useSessionStore().signOut();
            } finally {
                this.busy = false;
                this.$router.replace({ name: 'sign-in' });
            }
        },
    },
};
</script>
