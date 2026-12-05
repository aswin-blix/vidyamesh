<template>
    <AuthLayout :heading="welcome ? $t('auth.reset.welcomeTitle') : $t('auth.reset.title')">
        <div v-if="!token" class="alert alert-danger" role="alert">{{ $t('auth.reset.missing') }}</div>

        <div v-else-if="done" class="alert alert-success" role="status">
            <p class="mb-3">{{ welcome ? $t('auth.reset.welcomeDone') : $t('auth.reset.done') }}</p>
            <RouterLink :to="{ name: 'sign-in' }" class="btn btn-primary btn-sm">{{ $t('auth.signIn') }}</RouterLink>
        </div>

        <form v-else novalidate @submit.prevent="submit">
            <div v-if="error" class="alert alert-danger" role="alert">{{ error }}</div>
            <p class="text-body-secondary">{{ $t('auth.reset.help') }}</p>
            <div class="mb-3">
                <label for="new-password" class="form-label">{{ $t('auth.reset.newPassword') }}</label>
                <input id="new-password" v-model="password" type="password" class="form-control" autocomplete="new-password" required>
            </div>
            <div class="mb-3">
                <label for="confirm-password" class="form-label">{{ $t('auth.reset.confirm') }}</label>
                <input id="confirm-password" v-model="confirmation" type="password" class="form-control" autocomplete="new-password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100" :disabled="busy">{{ $t('auth.reset.save') }}</button>
        </form>
    </AuthLayout>
</template>

<script>
import AuthLayout from './AuthLayout.vue';
import { resetPassword } from '@/api/auth';
import { errorMessage } from '@/api/client';

export default {
    name: 'ResetPassword',

    components: { AuthLayout },

    data() {
        return {
            token: typeof this.$route.query.token === 'string' ? this.$route.query.token : null,
            // From the welcome email of a new workspace: a first password, not a reset (decision 74).
            welcome: this.$route.query.welcome === '1',
            password: '',
            confirmation: '',
            busy: false,
            done: false,
            error: null,
        };
    },

    created() {
        // Keep the token out of the address bar and the browser history.
        if (this.token) this.$router.replace({ query: {} });
    },

    methods: {
        async submit() {
            this.busy = true;
            this.error = null;
            try {
                await resetPassword(this.token, this.password, this.confirmation);
                this.done = true;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('auth.errors.generic');
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
