<template>
    <main class="container py-5" style="max-width: 760px">
        <SignUpHeader :title="$t('signup.title')" :intro="$t('signup.intro')" />

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="loadError" :message="loadError" @retry="load" />

        <div v-else-if="sentTo" class="alert alert-success" role="status">
            <h2 class="h5">{{ $t('signup.sentTitle') }}</h2>
            <p class="mb-2">{{ $t('signup.sent', { email: sentTo }) }}</p>
            <p class="mb-0 small">{{ $t('signup.sentNext') }}</p>
        </div>

        <form v-else novalidate @submit.prevent="send">
            <ol class="small text-body-secondary mb-4">
                <li>{{ $t('signup.steps.form') }}</li>
                <li>{{ $t('signup.steps.verify') }}</li>
                <li>{{ $t('signup.steps.documents') }}</li>
                <li>{{ $t('signup.steps.review') }}</li>
            </ol>
            <FormErrors :errors="errors" />
            <SignUpDetailsForm v-model="form" :options="options" :errors="errors" with-email />
            <!-- Left empty by people; bots fill in every field. -->
            <div class="visually-hidden" aria-hidden="true">
                <label for="signup-website">{{ $t('signup.website') }}</label>
                <input id="signup-website" v-model="form.website" type="text" tabindex="-1" autocomplete="off">
            </div>
            <button type="submit" class="btn btn-primary" :disabled="sending">{{ $t('signup.send') }}</button>
        </form>
    </main>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchSignUpOptions, startSignUp } from '@/api/signups';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import { fieldErrors } from '@/pages/console/console';
import SignUpDetailsForm from './SignUpDetailsForm.vue';
import SignUpHeader from './SignUpHeader.vue';

/** The public sign-up form on the app address (decision 74). */
export default {
    name: 'SignUpStart',
    components: { ErrorState, FormErrors, LoadingState, SignUpDetailsForm, SignUpHeader },
    data() {
        return {
            options: null,
            loading: true,
            loadError: null,
            form: {
                organization_name: '',
                organization_type: 'trust',
                school_name: '',
                board: 'cbse',
                affiliation_no: '',
                udise_code: '',
                address: '',
                city: '',
                state: '',
                pin_code: '',
                slug: '',
                contact_name: '',
                contact_designation: '',
                contact_mobile: '',
                contact_email: '',
                plan: '',
                website: '',
            },
            errors: {},
            sending: false,
            sentTo: null,
        };
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = true;
            this.loadError = null;
            try {
                this.options = await fetchSignUpOptions();
            } catch (error) {
                this.loadError = error.response?.status === 404 ? this.$t('signup.wrongAddress') : (errorMessage(error) || this.$t('errors.network'));
            } finally {
                this.loading = false;
            }
        },
        async send() {
            this.sending = true;
            this.errors = {};
            try {
                const { website, ...rest } = this.form;
                const result = await startSignUp({ ...rest, ...(website ? { website } : {}), plan: rest.plan || null, locale: this.$i18n.locale });
                this.sentTo = result.sent_to;
                window.scrollTo(0, 0);
            } catch (error) {
                this.errors = error.response?.status === 429 ? { _: this.$t('signup.tooMany') } : fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.sending = false;
            }
        },
    },
};
</script>
