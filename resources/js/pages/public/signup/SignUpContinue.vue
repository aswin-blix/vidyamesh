<template>
    <main class="container py-5" style="max-width: 760px">
        <SignUpHeader :title="signUp ? signUp.organization_name : $t('signup.title')" :intro="signUp ? signUp.school_name : null" />

        <LoadingState v-if="loading" :rows="6" />

        <div v-else-if="notFound" class="alert alert-danger" role="alert">
            <h2 class="h5">{{ $t('signup.linkTitle') }}</h2>
            <p class="mb-2">{{ $t('signup.linkInvalid') }}</p>
            <router-link :to="{ name: 'sign-up' }">{{ $t('signup.startAgain') }}</router-link>
        </div>

        <ErrorState v-else-if="loadError" :message="loadError" @retry="load" />

        <template v-else-if="signUp">
            <div class="alert" :class="banner.tone" role="status">
                <h2 class="h5 mb-1">{{ $t(`signup.status.${signUp.status}.title`) }}</h2>
                <p class="mb-0">{{ $t(`signup.status.${signUp.status}.text`) }}</p>
                <p v-if="signUp.review_note" class="mb-0 mt-2 fw-semibold" style="white-space: pre-line">{{ signUp.review_note }}</p>
            </div>

            <template v-if="editable">
                <!-- 1. Mobile number -->
                <section class="card mb-4" aria-labelledby="step-mobile">
                    <div class="card-body">
                        <h2 id="step-mobile" class="h5">
                            {{ $t('signup.mobileTitle') }}
                            <span v-if="signUp.mobile_verified" class="badge text-bg-success ms-1">{{ $t('signup.done') }}</span>
                        </h2>
                        <p v-if="signUp.mobile_verified" class="mb-0">{{ $t('signup.mobileDone', { mobile: signUp.contact_mobile }) }}</p>
                        <template v-else>
                            <p>{{ $t('signup.mobileIntro', { mobile: signUp.contact_mobile }) }}</p>
                            <div class="d-flex flex-wrap align-items-end gap-2">
                                <button type="button" class="btn btn-outline-primary" :disabled="busy.code" @click="sendCode">{{ codeSent ? $t('signup.resendCode') : $t('signup.sendCode') }}</button>
                                <form v-if="codeSent" class="d-flex align-items-end gap-2" novalidate @submit.prevent="verifyCode">
                                    <div>
                                        <label for="signup-code" class="form-label">{{ $t('signup.code') }}</label>
                                        <input id="signup-code" v-model="code" class="form-control" :class="{ 'is-invalid': errors.code }" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary" :disabled="busy.verify">{{ $t('signup.confirm') }}</button>
                                </form>
                            </div>
                            <div v-if="errors.code || errors.mobile" class="invalid-feedback d-block">{{ errors.code || errors.mobile }}</div>
                        </template>
                    </div>
                </section>

                <!-- 2. Documents -->
                <section class="card mb-4" aria-labelledby="step-documents">
                    <div class="card-body">
                        <h2 id="step-documents" class="h5">{{ $t('signup.documentsTitle') }}</h2>
                        <p class="small text-body-secondary">{{ $t('signup.documentsIntro') }}</p>
                        <div v-for="kind in options.documents" :key="kind" class="border rounded p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <h3 class="h6 mb-1">{{ $t(`signup.documents.${kind}`) }}</h3>
                                    <p class="small text-body-secondary mb-2">{{ $t(`signup.documentHints.${kind}`) }}</p>
                                </div>
                                <span v-if="documentOf(kind)" class="badge" :class="scanTone(documentOf(kind).scan_status)">{{ $t(`signup.scan.${documentOf(kind).scan_status}`) }}</span>
                            </div>
                            <p v-if="documentOf(kind)" class="small mb-2">
                                <button type="button" class="btn btn-link btn-sm p-0 align-baseline" @click="openDocument(documentOf(kind))">{{ documentOf(kind).name }}</button>
                                · {{ formatBytes(documentOf(kind).size) }}
                            </p>
                            <FileUploader
                                :model-value="[]"
                                :label="documentOf(kind) ? $t('signup.replaceFile') : $t('signup.chooseFile')"
                                accept=".pdf,.jpg,.jpeg,.png"
                                :max-bytes="options.max_bytes"
                                :error="errors[`document_${kind}`]"
                                @update:model-value="(files) => upload(kind, files)"
                            />
                            <p v-if="busy[`document_${kind}`]" class="small text-body-secondary mb-0" role="status">
                                <span class="spinner-border spinner-border-sm me-1" aria-hidden="true" />{{ $t('signup.uploading') }}
                            </p>
                        </div>
                    </div>
                </section>

                <!-- 3. Details -->
                <section class="card mb-4" aria-labelledby="step-details">
                    <div class="card-body">
                        <h2 id="step-details" class="h5">{{ $t('signup.detailsTitle') }}</h2>
                        <p class="small text-body-secondary">{{ $t('signup.detailsIntro', { email: signUp.contact_email }) }}</p>
                        <form novalidate @submit.prevent="saveDetails">
                            <FormErrors :errors="detailErrors" />
                            <SignUpDetailsForm v-model="form" :options="options" :errors="detailErrors" />
                            <button type="submit" class="btn btn-outline-primary" :disabled="busy.details">{{ $t('signup.saveDetails') }}</button>
                        </form>
                    </div>
                </section>

                <!-- 4. Send -->
                <section class="card mb-4 border-primary" aria-labelledby="step-send">
                    <div class="card-body">
                        <h2 id="step-send" class="h5">{{ $t('signup.sendTitle') }}</h2>
                        <template v-if="signUp.missing.length">
                            <p class="mb-1">{{ $t('signup.stillMissing') }}</p>
                            <ul class="mb-3">
                                <li v-for="item in signUp.missing" :key="item">{{ $t(`signup.missing.${item}`) }}</li>
                            </ul>
                        </template>
                        <p v-else>{{ $t('signup.readyToSend') }}</p>
                        <div v-if="errors.signup || errors.slug" class="alert alert-danger py-2" role="alert">{{ errors.signup || errors.slug }}</div>
                        <button type="button" class="btn btn-primary" :disabled="busy.submit || signUp.missing.length > 0 || dirty" @click="submit">{{ $t('signup.sendForReview') }}</button>
                        <p v-if="dirty" class="small text-body-secondary mt-2 mb-0">{{ $t('signup.saveFirst') }}</p>
                    </div>
                </section>
            </template>

            <dl v-else class="row">
                <dt class="col-sm-4">{{ $t('signup.fields.schoolName') }}</dt>
                <dd class="col-sm-8">{{ signUp.school_name }}</dd>
                <dt class="col-sm-4">{{ $t('signup.fields.slug') }}</dt>
                <dd class="col-sm-8"><code>{{ signUp.slug }}</code></dd>
                <dt class="col-sm-4">{{ $t('signup.fields.contactName') }}</dt>
                <dd class="col-sm-8">{{ signUp.contact_name }} · {{ signUp.contact_email }}</dd>
                <dt class="col-sm-4">{{ $t('signup.sections.documents') }}</dt>
                <dd class="col-sm-8">
                    <span v-for="doc in signUp.documents" :key="doc.id" class="d-block">{{ $t(`signup.documents.${doc.kind}`) }}: {{ doc.name }}</span>
                </dd>
            </dl>
        </template>
    </main>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    fetchSignUp, fetchSignUpOptions, sendSignUpCode, signUpDocumentUrl, submitSignUp, updateSignUp, uploadSignUpDocument, verifySignUpCode,
} from '@/api/signups';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import { fieldErrors } from '@/pages/console/console';
import { formatBytes } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import SignUpDetailsForm from './SignUpDetailsForm.vue';
import SignUpHeader from './SignUpHeader.vue';

const DETAIL_FIELDS = [
    'organization_name', 'organization_type', 'school_name', 'board', 'affiliation_no', 'udise_code', 'address', 'city', 'state', 'pin_code', 'slug',
    'contact_name', 'contact_designation', 'contact_mobile', 'plan',
];

/** Where the private link leads: confirm the mobile, upload the documents, send for review (decision 74). */
export default {
    name: 'SignUpContinue',
    components: { ErrorState, FileUploader, FormErrors, LoadingState, SignUpDetailsForm, SignUpHeader },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return {
            key: '',
            options: null,
            signUp: null,
            form: null,
            loading: true,
            notFound: false,
            loadError: null,
            codeSent: false,
            code: '',
            errors: {},
            detailErrors: {},
            busy: {},
        };
    },
    computed: {
        editable() {
            return ['draft', 'changes_requested'].includes(this.signUp.status);
        },
        banner() {
            const tones = { draft: 'alert-info', changes_requested: 'alert-warning', submitted: 'alert-success', approved: 'alert-success', rejected: 'alert-danger' };
            return { tone: tones[this.signUp.status] || 'alert-info' };
        },
        dirty() {
            return this.form !== null && DETAIL_FIELDS.some((f) => (this.form[f] ?? '') !== (this.signUp[f] ?? ''));
        },
    },
    created() {
        // The key travels after # so it never reaches a server log. Keep it for this tab, and take it out of the address bar.
        const storageKey = `signup:${this.id}`;
        const fromLink = window.location.hash.slice(1);
        if (fromLink) {
            sessionStorage.setItem(storageKey, fromLink);
            window.history.replaceState(window.history.state, '', window.location.pathname);
        }
        this.key = fromLink || sessionStorage.getItem(storageKey) || '';
        this.load();
    },
    methods: {
        formatBytes,
        async load() {
            this.loading = true;
            this.loadError = null;
            this.notFound = false;
            if (!this.key) {
                this.notFound = true;
                this.loading = false;
                return;
            }
            try {
                const [options, signUp] = await Promise.all([fetchSignUpOptions(), fetchSignUp(this.id, this.key)]);
                this.options = options;
                this.show(signUp);
            } catch (error) {
                this.notFound = error.response?.status === 404;
                this.loadError = this.notFound ? null : (errorMessage(error) || this.$t('errors.network'));
            } finally {
                this.loading = false;
            }
        },
        show(signUp) {
            this.signUp = signUp;
            this.form = Object.fromEntries(DETAIL_FIELDS.map((f) => [f, signUp[f] ?? '']));
        },
        documentOf(kind) {
            return this.signUp.documents.find((d) => d.kind === kind) || null;
        },
        scanTone(status) {
            return { clean: 'text-bg-success', pending: 'text-bg-warning', infected: 'text-bg-danger' }[status];
        },
        async sendCode() {
            this.busy = { ...this.busy, code: true };
            this.errors = {};
            try {
                await sendSignUpCode(this.id, this.key);
                this.codeSent = true;
                notifySuccess(this.$t('signup.codeSent', { mobile: this.signUp.contact_mobile }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = { ...this.busy, code: false };
            }
        },
        async verifyCode() {
            this.busy = { ...this.busy, verify: true };
            this.errors = {};
            try {
                this.show(await verifySignUpCode(this.id, this.key, this.code.trim()));
                this.code = '';
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = { ...this.busy, verify: false };
            }
        },
        async upload(kind, files) {
            if (!files.length) return;
            const field = `document_${kind}`;
            this.busy = { ...this.busy, [field]: true };
            this.errors = { ...this.errors, [field]: null };
            try {
                await uploadSignUpDocument(this.id, this.key, kind, files[0]);
                this.show(await fetchSignUp(this.id, this.key));
            } catch (error) {
                const errors = error.response ? fieldErrors(error, this.$t('errors.generic')) : {};
                this.errors = { ...this.errors, [field]: errors.file || errors.size || errors._ || this.$t('signup.uploadFailed') };
            } finally {
                this.busy = { ...this.busy, [field]: false };
            }
        },
        async openDocument(doc) {
            const tab = window.open('', '_blank');
            try {
                const url = await signUpDocumentUrl(this.id, this.key, doc.id);
                if (tab) tab.location = url;
                else window.location.assign(url);
            } catch (error) {
                tab?.close();
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
        async saveDetails() {
            this.busy = { ...this.busy, details: true };
            this.detailErrors = {};
            try {
                this.show(await updateSignUp(this.id, this.key, { ...this.form, plan: this.form.plan || null }));
                notifySuccess(this.$t('signup.detailsSaved'));
            } catch (error) {
                this.detailErrors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = { ...this.busy, details: false };
            }
        },
        async submit() {
            this.busy = { ...this.busy, submit: true };
            this.errors = {};
            try {
                this.show(await submitSignUp(this.id, this.key));
                window.scrollTo(0, 0);
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = { ...this.busy, submit: false };
            }
        },
    },
};
</script>
