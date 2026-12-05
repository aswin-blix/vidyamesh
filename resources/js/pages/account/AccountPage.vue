<template>
    <div v-if="me">
        <PageHeader :title="$t('nav.account')" :subtitle="$t('account.intro')" />

        <section class="card card-body mb-4" aria-labelledby="account-details">
            <h2 id="account-details" class="h5">{{ $t('account.details.title') }}</h2>
            <dl class="row mb-0">
                <dt class="col-sm-3">{{ $t('account.details.name') }}</dt>
                <dd class="col-sm-9">{{ me.name }}</dd>
                <dt class="col-sm-3">{{ $t('auth.mobile') }}</dt>
                <dd class="col-sm-9">{{ me.mobile || '—' }}</dd>
                <dt class="col-sm-3">{{ $t('account.details.email') }}</dt>
                <dd class="col-sm-9 mb-0">{{ me.email || '—' }}</dd>
            </dl>
            <p class="small text-body-secondary mt-3 mb-0">{{ $t('account.details.help') }}</p>
        </section>

        <!-- In a support session the person's sign-in settings stay theirs (decision 76). -->
        <p v-if="me.impersonation" class="alert alert-info">{{ $t('account.supportSession') }}</p>

        <div v-if="!me.impersonation" class="card card-body mb-4">
            <TwoFactorPanel />
        </div>

        <div v-if="showPreferences" class="card card-body mb-4">
            <NotificationPreferencesPanel />
        </div>

        <section v-if="!me.impersonation" class="card card-body" aria-labelledby="account-devices">
            <div class="d-flex justify-content-between align-items-center gap-2">
                <h2 id="account-devices" class="h5 mb-0">{{ $t('home.devices.title') }}</h2>
                <button v-if="devices.length > 1" type="button" class="btn btn-link btn-sm" :disabled="busy" @click="signOutOthers">
                    {{ $t('home.devices.signOutOthers') }}
                </button>
            </div>
            <p class="text-body-secondary small">{{ $t('home.devices.help') }}</p>
            <LoadingState v-if="loading" />
            <ErrorState v-else-if="error" :message="error" @retry="loadDevices" />
            <ul v-else class="list-group">
                <li v-for="device in devices" :key="device.id" class="list-group-item d-flex justify-content-between align-items-center gap-3">
                    <div>
                        <div class="fw-semibold">
                            {{ device.name || $t(`home.devices.platforms.${device.platform}`) }}
                            <span v-if="device.current" class="badge text-bg-success ms-1">{{ $t('home.devices.thisDevice') }}</span>
                        </div>
                        <small class="text-body-secondary">
                            {{ device.host }} · {{ $t('home.devices.lastSeen', { time: formatDateTime(device.last_seen_at || device.signed_in_at) }) }}
                        </small>
                    </div>
                    <button
                        type="button"
                        class="btn btn-outline-danger btn-sm"
                        :disabled="busy"
                        :aria-label="$t('account.devices.signOutNamed', { device: device.name || $t(`home.devices.platforms.${device.platform}`) })"
                        @click="signOutDevice(device)"
                    >
                        {{ $t('home.devices.signOut') }}
                    </button>
                </li>
            </ul>
        </section>
    </div>
</template>

<script>
import { mapState } from 'pinia';
import { fetchDevices, signOutDevice, signOutOtherDevices } from '@/api/auth';
import { errorMessage } from '@/api/client';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import NotificationPreferencesPanel from './NotificationPreferencesPanel.vue';
import TwoFactorPanel from './TwoFactorPanel.vue';

/** The person's own account: their details, two-step sign-in, and where they are signed in. */
export default {
    name: 'AccountPage',
    components: { ErrorState, LoadingState, NotificationPreferencesPanel, PageHeader, TwoFactorPanel },
    data() {
        return { devices: [], loading: true, busy: false, error: null };
    },
    computed: {
        ...mapState(useSessionStore, ['me', 'activeMembership', 'feature']),
        /** Message choices are kept per organization, so they are shown in a school or organization, not on the platform. */
        showPreferences() {
            return this.feature('notifications') && this.activeMembership && this.activeMembership.type !== 'platform';
        },
    },
    created() {
        if (!this.me?.impersonation) this.loadDevices();
    },
    methods: {
        formatDateTime,

        async loadDevices() {
            this.loading = true;
            this.error = null;
            try {
                this.devices = await fetchDevices();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        async act(action, done) {
            this.busy = true;
            try {
                await action();
                if (done) notifySuccess(done);
            } catch (error) {
                if (error.response?.status !== 401) notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },

        async signOutDevice(device) {
            const ok = await confirmAction({
                title: this.$t('home.devices.signOut'),
                message: this.$t(device.current ? 'account.devices.confirmThis' : 'account.devices.confirmOther'),
                confirmLabel: this.$t('home.devices.signOut'),
                danger: true,
            });
            if (!ok) return;

            await this.act(async () => {
                await signOutDevice(device.id);
                if (device.current) {
                    useSessionStore().ended();
                    this.$router.replace({ name: 'sign-in' });
                    return;
                }
                this.devices = this.devices.filter((d) => d.id !== device.id);
            }, device.current ? null : this.$t('account.devices.signedOut'));
        },

        async signOutOthers() {
            const ok = await confirmAction({
                title: this.$t('home.devices.signOutOthers'),
                message: this.$t('account.devices.confirmOthers'),
                confirmLabel: this.$t('home.devices.signOutOthers'),
                danger: true,
            });
            if (!ok) return;

            await this.act(async () => {
                await signOutOtherDevices();
                this.devices = this.devices.filter((d) => d.current);
            }, this.$t('account.devices.signedOut'));
        },
    },
};
</script>
