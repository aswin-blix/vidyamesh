<template>
    <section>
        <h2 class="h5">{{ $t('account.twoFactor.title') }}</h2>
        <p class="text-body-secondary small">{{ $t('account.twoFactor.help') }}</p>

        <div v-if="required && !enabled && step === 'idle'" class="alert alert-warning" role="alert">
            {{ $t('account.twoFactor.requiredHere') }}
        </div>
        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>

        <!-- Recovery codes, shown once -->
        <div v-if="recoveryCodes.length" class="card card-body">
            <p>{{ $t('account.twoFactor.saveCodes') }}</p>
            <ul class="list-unstyled font-monospace row row-cols-2 mb-3">
                <li v-for="item in recoveryCodes" :key="item" class="col">{{ item }}</li>
            </ul>
            <button type="button" class="btn btn-primary btn-sm align-self-start" @click="recoveryCodes = []">
                {{ $t('account.twoFactor.savedCodes') }}
            </button>
        </div>

        <!-- Password check before any change -->
        <form v-else-if="step === 'password'" class="card card-body" novalidate @submit.prevent="submitPassword">
            <label for="tf-password" class="form-label">{{ $t('account.twoFactor.confirmPassword') }}</label>
            <input id="tf-password" v-model="password" type="password" class="form-control mb-3" autocomplete="current-password" required>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ $t('auth.continue') }}</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="cancel">{{ $t('account.cancel') }}</button>
            </div>
        </form>

        <!-- Add the key to an authenticator app, then prove it -->
        <form v-else-if="step === 'scan'" class="card card-body" novalidate @submit.prevent="submitCode">
            <p class="mb-2">{{ $t('account.twoFactor.scan') }}</p>
            <img :src="setup.qr_code" :alt="$t('account.twoFactor.qrAlt')" width="200" height="200" class="mb-3 border rounded bg-white">
            <p class="mb-2">{{ $t('account.twoFactor.addKey') }}</p>
            <p class="font-monospace fs-5 mb-2 user-select-all">{{ groupedSecret }}</p>
            <p class="small mb-3"><a :href="setup.otpauth_uri">{{ $t('account.twoFactor.openApp') }}</a></p>
            <label for="tf-confirm" class="form-label">{{ $t('auth.twoFactor.code') }}</label>
            <input id="tf-confirm" v-model.trim="code" class="form-control mb-3" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm" :disabled="busy">{{ $t('account.twoFactor.turnOn') }}</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" @click="cancel">{{ $t('account.cancel') }}</button>
            </div>
        </form>

        <div v-else class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge" :class="enabled ? 'text-bg-success' : 'text-bg-secondary'">
                {{ enabled ? $t('account.twoFactor.on') : $t('account.twoFactor.off') }}
            </span>
            <template v-if="hasPassword">
                <button v-if="!enabled" type="button" class="btn btn-outline-primary btn-sm" @click="begin('enable')">{{ $t('account.twoFactor.turnOn') }}</button>
                <template v-else>
                    <button type="button" class="btn btn-outline-secondary btn-sm" @click="begin('codes')">{{ $t('account.twoFactor.newCodes') }}</button>
                    <button v-if="!required" type="button" class="btn btn-outline-danger btn-sm" @click="begin('disable')">{{ $t('account.twoFactor.turnOff') }}</button>
                </template>
            </template>
            <small v-else class="text-body-secondary">{{ $t('account.twoFactor.needsPassword') }}</small>
        </div>
    </section>
</template>

<script>
import { confirmTwoFactor, disableTwoFactor, newRecoveryCodes, startTwoFactor } from '@/api/auth';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';

/** Turning two-step sign-in on and off, and replacing recovery codes. */
export default {
    name: 'TwoFactorPanel',

    data() {
        return {
            step: 'idle',
            action: null,
            password: '',
            code: '',
            setup: null,
            recoveryCodes: [],
            busy: false,
            error: null,
        };
    },

    computed: {
        me() {
            return useSessionStore().me;
        },
        enabled() {
            return this.me.two_factor_enabled;
        },
        hasPassword() {
            return this.me.has_password;
        },
        required() {
            return this.me.two_factor_required;
        },
        groupedSecret() {
            return (this.setup?.secret || '').match(/.{1,4}/g)?.join(' ') || '';
        },
    },

    methods: {
        begin(action) {
            this.action = action;
            this.step = 'password';
            this.error = null;
        },

        cancel() {
            this.step = 'idle';
            this.password = '';
            this.code = '';
            this.setup = null;
            this.error = null;
        },

        async run(action) {
            this.busy = true;
            this.error = null;
            try {
                await action();
            } catch (error) {
                this.error = errorMessage(error) || this.$t('auth.errors.generic');
            } finally {
                this.busy = false;
            }
        },

        markEnabled(value) {
            const session = useSessionStore();
            session.setMe({ ...session.me, two_factor_enabled: value });
        },

        submitPassword() {
            return this.run(async () => {
                const password = this.password;
                if (this.action === 'enable') {
                    this.setup = await startTwoFactor(password);
                    this.step = 'scan';
                } else if (this.action === 'codes') {
                    this.recoveryCodes = await newRecoveryCodes(password);
                    this.step = 'idle';
                } else {
                    await disableTwoFactor(password);
                    this.markEnabled(false);
                    this.step = 'idle';
                }
                this.password = '';
            });
        },

        submitCode() {
            return this.run(async () => {
                this.recoveryCodes = await confirmTwoFactor(this.code);
                this.markEnabled(true);
                this.cancel();
            });
        },
    },
};
</script>
