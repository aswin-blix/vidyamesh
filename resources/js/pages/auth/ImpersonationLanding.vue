<template>
    <AuthLayout>
        <div v-if="error" class="alert alert-danger" role="alert">
            <p class="mb-0">{{ error }}</p>
        </div>
        <div v-else class="text-body-secondary text-center" role="status">
            <span class="spinner-border spinner-border-sm me-2" aria-hidden="true" />
            {{ $t('auth.impersonation.working') }}
        </div>
    </AuthLayout>
</template>

<script>
import AuthLayout from './AuthLayout.vue';
import { redeemImpersonation } from '@/api/auth';
import { errorMessage } from '@/api/client';
import { useSessionStore } from '@/stores/session';

/** Arriving from the console's "Sign in as": trade the one-time link for a support session here (decision 76). */
export default {
    name: 'ImpersonationLanding',

    components: { AuthLayout },

    data() {
        return { error: null };
    },

    async created() {
        const token = typeof this.$route.query.token === 'string' ? this.$route.query.token : null;

        if (!token) {
            this.error = this.$t('auth.impersonation.failed');
            return;
        }

        try {
            const result = await redeemImpersonation(token);
            useSessionStore().setMe(result.data);
            this.$router.replace({ name: 'home' });
        } catch (error) {
            this.error = errorMessage(error) || this.$t('auth.impersonation.failed');
            this.$router.replace({ query: {} });
        }
    },
};
</script>
