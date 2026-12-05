<template>
    <main v-if="me" class="container py-5" style="max-width: 760px">
        <header class="d-flex justify-content-between align-items-start gap-3 mb-4">
            <div>
                <h1 class="h4 mb-1">{{ $t('home.greeting', { name: me.name }) }}</h1>
                <p class="text-body-secondary mb-0">
                    <template v-if="active">{{ $t(`home.memberTypes.${active.type}`) }} · {{ placeName(active) }}</template>
                </p>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" @click="signOut">{{ $t('home.signOut') }}</button>
        </header>

        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

        <section class="mb-5">
            <h2 class="h5">{{ $t('home.memberships.title') }}</h2>
            <p class="text-body-secondary small">{{ $t('home.memberships.help') }}</p>
            <ul class="list-group">
                <li v-for="membership in me.memberships" :key="membership.id" class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-semibold">{{ placeName(membership) }}</div>
                        <small class="text-body-secondary">{{ $t(`home.memberTypes.${membership.type}`) }}</small>
                    </div>
                    <span v-if="membership.id === me.active_membership" class="badge text-bg-primary">{{ $t('home.memberships.current') }}</span>
                    <button v-else-if="membership.host === currentHost" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="switchTo(membership)">
                        {{ $t('home.memberships.switch') }}
                    </button>
                    <button v-else-if="membership.host" type="button" class="btn btn-outline-primary btn-sm" :disabled="busy" @click="goTo(membership)">
                        {{ $t('home.memberships.open') }}
                    </button>
                </li>
            </ul>
        </section>

        <section v-can="'access.role.view'" class="mb-5">
            <h2 class="h5">{{ $t('access.title') }}</h2>
            <p class="text-body-secondary small">{{ $t('access.intro') }}</p>
            <RouterLink :to="{ name: 'access' }" class="btn btn-outline-primary btn-sm">{{ $t('home.openAccess') }}</RouterLink>
        </section>

        <TwoFactorPanel />

        <section>
            <div class="d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0">{{ $t('home.devices.title') }}</h2>
                <button v-if="devices.length > 1" type="button" class="btn btn-link btn-sm" :disabled="busy" @click="signOutOthers">
                    {{ $t('home.devices.signOutOthers') }}
                </button>
            </div>
            <p class="text-body-secondary small">{{ $t('home.devices.help') }}</p>
            <div v-if="devicesLoading" class="text-body-secondary" role="status">{{ $t('common.loading') }}</div>
            <ul v-else class="list-group">
                <li v-for="device in devices" :key="device.id" class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-semibold">
                            {{ device.name || $t(`home.devices.platforms.${device.platform}`) }}
                            <span v-if="device.current" class="badge text-bg-success ms-1">{{ $t('home.devices.thisDevice') }}</span>
                        </div>
                        <small class="text-body-secondary">
                            {{ device.host }} · {{ $t('home.devices.lastSeen', { time: formatTime(device.last_seen_at || device.signed_in_at) }) }}
                        </small>
                    </div>
                    <button type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="signOutDevice(device)">
                        {{ $t('home.devices.signOut') }}
                    </button>
                </li>
            </ul>
        </section>
    </main>
</template>

<script>
import { mapState } from 'pinia';
import { fetchDevices, signOutDevice, signOutOtherDevices, startHandoff, switchMembership } from '@/api/auth';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';
import TwoFactorPanel from './account/TwoFactorPanel.vue';

/**
 * The first screen after signing in, until the app shell arrives in M5:
 * who you are, where you can go, and where you are signed in.
 */
export default {
    name: 'HomePage',

    components: { TwoFactorPanel },

    data() {
        return {
            devices: [],
            devicesLoading: true,
            busy: false,
            error: null,
            currentHost: window.location.hostname,
        };
    },

    computed: {
        ...mapState(useSessionStore, { me: 'me', active: 'activeMembership' }),
    },

    created() {
        this.loadDevices();
    },

    methods: {
        placeName(membership) {
            if (membership.type === 'platform') return this.$t('home.platform');
            return membership.school?.name || membership.organization?.name || '';
        },

        formatTime(iso) {
            return new Intl.DateTimeFormat(this.$i18n.locale === 'en' ? 'en-IN' : this.$i18n.locale, {
                dateStyle: 'medium',
                timeStyle: 'short',
                timeZone: 'Asia/Kolkata',
            }).format(new Date(iso));
        },

        async run(action) {
            this.busy = true;
            this.error = null;
            try {
                await action();
            } catch (error) {
                if (error.response?.status === 401) {
                    this.$router.replace({ name: 'sign-in' });
                    return;
                }
                this.error = errorMessage(error) || this.$t('auth.errors.generic');
            } finally {
                this.busy = false;
            }
        },

        async loadDevices() {
            this.devicesLoading = true;
            await this.run(async () => {
                this.devices = await fetchDevices();
            });
            this.devicesLoading = false;
        },

        switchTo(membership) {
            return this.run(async () => useSessionStore().setMe(await switchMembership(membership.id)));
        },

        goTo(membership) {
            return this.run(async () => {
                window.location.assign(await startHandoff(membership.id));
            });
        },

        signOutDevice(device) {
            return this.run(async () => {
                await signOutDevice(device.id);
                if (device.current) {
                    useSessionStore().setMe(null);
                    this.$router.replace({ name: 'sign-in' });
                    return;
                }
                this.devices = this.devices.filter((d) => d.id !== device.id);
            });
        },

        signOutOthers() {
            return this.run(async () => {
                await signOutOtherDevices();
                this.devices = this.devices.filter((d) => d.current);
            });
        },

        signOut() {
            return this.run(async () => {
                await useSessionStore().signOut();
                this.$router.replace({ name: 'sign-in' });
            });
        },
    },
};
</script>
