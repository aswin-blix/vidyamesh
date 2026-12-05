<template>
    <AuthLayout :heading="step === 'two-factor' ? $t('auth.twoFactor.title') : null">
        <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
        <div v-if="notice" class="alert alert-info" role="status">{{ notice }}</div>

        <!-- Two-step code after a correct password or OTP -->
        <form v-if="step === 'two-factor'" novalidate @submit.prevent="submitTwoFactor">
            <p class="text-body-secondary">{{ useRecovery ? $t('auth.twoFactor.recoveryHelp') : $t('auth.twoFactor.help') }}</p>
            <div class="mb-3">
                <label for="tf-code" class="form-label">{{ useRecovery ? $t('auth.twoFactor.recoveryCode') : $t('auth.twoFactor.code') }}</label>
                <input
                    id="tf-code"
                    v-model.trim="twoFactorCode"
                    class="form-control"
                    :inputmode="useRecovery ? 'text' : 'numeric'"
                    autocomplete="one-time-code"
                    required
                >
            </div>
            <button type="submit" class="btn btn-primary w-100" :disabled="busy">{{ $t('auth.continue') }}</button>
            <button type="button" class="btn btn-link w-100 mt-2" @click="useRecovery = !useRecovery">
                {{ useRecovery ? $t('auth.twoFactor.useApp') : $t('auth.twoFactor.useRecovery') }}
            </button>
        </form>

        <!-- Forgot password -->
        <form v-else-if="step === 'forgot'" novalidate @submit.prevent="submitForgot">
            <p class="text-body-secondary">{{ $t('auth.forgot.help') }}</p>
            <div class="mb-3">
                <label for="forgot-login" class="form-label">{{ $t('auth.login') }}</label>
                <input id="forgot-login" v-model.trim="login" class="form-control" autocomplete="username" required>
            </div>
            <button type="submit" class="btn btn-primary w-100" :disabled="busy">{{ $t('auth.forgot.send') }}</button>
            <button type="button" class="btn btn-link w-100 mt-2" @click="goTo('password')">{{ $t('auth.back') }}</button>
        </form>

        <template v-else>
            <ul class="nav nav-tabs mb-3" role="tablist">
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" :class="{ active: step === 'password' }" role="tab" :aria-selected="step === 'password'" @click="goTo('password')">
                        {{ $t('auth.tabs.password') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button type="button" class="nav-link" :class="{ active: step === 'otp' }" role="tab" :aria-selected="step === 'otp'" @click="goTo('otp')">
                        {{ $t('auth.tabs.otp') }}
                    </button>
                </li>
            </ul>

            <!-- Password -->
            <form v-if="step === 'password'" novalidate @submit.prevent="submitPassword">
                <div class="mb-3">
                    <label for="login" class="form-label">{{ $t('auth.login') }}</label>
                    <input id="login" v-model.trim="login" class="form-control" autocomplete="username" required>
                </div>
                <div class="mb-3">
                    <label for="password" class="form-label">{{ $t('auth.password') }}</label>
                    <input id="password" v-model="password" type="password" class="form-control" autocomplete="current-password" required>
                </div>
                <button type="submit" class="btn btn-primary w-100" :disabled="busy">{{ $t('auth.signIn') }}</button>
                <button type="button" class="btn btn-link w-100 mt-2" @click="goTo('forgot')">{{ $t('auth.forgot.link') }}</button>
            </form>

            <!-- One-time code by SMS -->
            <form v-else novalidate @submit.prevent="codeSent ? submitCode() : sendCode()">
                <div class="mb-3">
                    <label for="mobile" class="form-label">{{ $t('auth.mobile') }}</label>
                    <input id="mobile" v-model.trim="mobile" class="form-control" type="tel" inputmode="tel" autocomplete="tel" :readonly="codeSent" required>
                </div>
                <div v-if="codeSent" class="mb-3">
                    <label for="otp" class="form-label">{{ $t('auth.otp.code') }}</label>
                    <input id="otp" v-model.trim="code" class="form-control" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                </div>
                <button type="submit" class="btn btn-primary w-100" :disabled="busy">
                    {{ codeSent ? $t('auth.signIn') : $t('auth.otp.send') }}
                </button>
                <div v-if="codeSent" class="d-flex justify-content-between mt-2">
                    <button type="button" class="btn btn-link px-0" @click="resetCode">{{ $t('auth.otp.changeNumber') }}</button>
                    <button type="button" class="btn btn-link px-0" :disabled="resendIn > 0 || busy" @click="sendCode">
                        {{ resendIn > 0 ? $t('auth.otp.resendIn', { seconds: resendIn }) : $t('auth.otp.resend') }}
                    </button>
                </div>
            </form>
        </template>
    </AuthLayout>
</template>

<script>
import AuthLayout from './AuthLayout.vue';
import { completeTwoFactor, forgotPassword, requestCode, signInWithCode, signInWithPassword } from '@/api/auth';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';

export default {
    name: 'SignIn',

    components: { AuthLayout },

    data() {
        return {
            step: 'password',
            login: '',
            password: '',
            mobile: '',
            code: '',
            codeSent: false,
            resendIn: 0,
            challenge: null,
            twoFactorCode: '',
            useRecovery: false,
            busy: false,
            error: null,
            notice: null,
            timer: null,
        };
    },

    created() {
        // Sent here by a handoff that still needs this school's two-step code.
        const challenge = window.history.state?.challenge;
        if (typeof challenge === 'string') {
            this.challenge = challenge;
            this.step = 'two-factor';
        }
    },

    beforeUnmount() {
        clearInterval(this.timer);
    },

    methods: {
        goTo(step) {
            this.step = step;
            this.error = null;
            this.notice = null;
        },

        async run(action) {
            this.busy = true;
            this.error = null;
            try {
                await action();
            } catch (error) {
                this.error = this.describe(error);
            } finally {
                this.busy = false;
            }
        },

        describe(error) {
            if (error.response?.status === 429) return this.$t('auth.errors.tooMany');
            if (!error.response) return this.$t('auth.errors.network');
            return errorMessage(error) || this.$t('auth.errors.generic');
        },

        /** Signed in, or asked for a two-step code. */
        finish(result) {
            if (result.two_factor) {
                this.challenge = result.challenge;
                this.twoFactorCode = '';
                this.goTo('two-factor');
                return;
            }

            useSessionStore().setMe(result.data);
            const next = typeof this.$route.query.next === 'string' && this.$route.query.next.startsWith('/') ? this.$route.query.next : '/';
            this.$router.replace(next);
        },

        submitPassword() {
            return this.run(async () => {
                const result = await signInWithPassword(this.login, this.password);
                this.password = '';
                this.finish(result);
            });
        },

        sendCode() {
            return this.run(async () => {
                const result = await requestCode(this.mobile);
                this.codeSent = true;
                this.notice = result.message;
                this.startResendTimer(result.resend_after || 30);
            });
        },

        submitCode() {
            return this.run(async () => this.finish(await signInWithCode(this.mobile, this.code)));
        },

        submitTwoFactor() {
            return this.run(async () => {
                const payload = this.useRecovery ? { recoveryCode: this.twoFactorCode } : { code: this.twoFactorCode };
                this.finish(await completeTwoFactor(this.challenge, payload));
            });
        },

        submitForgot() {
            return this.run(async () => {
                const result = await forgotPassword(this.login);
                this.notice = result.message;
            });
        },

        resetCode() {
            this.codeSent = false;
            this.code = '';
            this.notice = null;
        },

        startResendTimer(seconds) {
            clearInterval(this.timer);
            this.resendIn = seconds;
            this.timer = setInterval(() => {
                this.resendIn -= 1;
                if (this.resendIn <= 0) clearInterval(this.timer);
            }, 1000);
        },
    },
};
</script>
