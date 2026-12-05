<template>
    <AuthLayout>
        <div v-if="error" class="alert alert-danger" role="alert">
            <p class="mb-3">{{ error }}</p>
            <RouterLink :to="{ name: 'sign-in' }" class="btn btn-primary btn-sm">{{ $t('auth.signIn') }}</RouterLink>
        </div>
        <div v-else class="text-body-secondary text-center" role="status">
            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
            {{ $t('auth.handoff.working') }}
        </div>
    </AuthLayout>
</template>

<script>
import AuthLayout from './AuthLayout.vue';
import { redeemHandoff } from '@/api/auth';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';

/** Arriving from another school's address: trade the one-time ticket for a session here. */
export default {
    name: 'HandoffLanding',

    components: { AuthLayout },

    data() {
        return { error: null };
    },

    async created() {
        const token = typeof this.$route.query.token === 'string' ? this.$route.query.token : null;

        if (!token) {
            this.error = this.$t('auth.handoff.failed');
            return;
        }

        try {
            const result = await redeemHandoff(token);

            if (result.two_factor) {
                this.$router.replace({ name: 'sign-in', state: { challenge: result.challenge } });
                return;
            }

            useSessionStore().setMe(result.data);
            this.$router.replace({ name: 'home' });
        } catch (error) {
            this.error = errorMessage(error) || this.$t('auth.handoff.failed');
            this.$router.replace({ query: {} });
        }
    },
};
</script>
