<template>
    <div>
        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <template v-else-if="signUp">
            <PageHeader :title="signUp.organization_name" :subtitle="signUp.school_name">
                <template #actions>
                    <StatusBadge :status="signUp.status" class="align-self-center" />
                    <template v-if="canDecide && signUp.status === 'submitted'">
                        <button type="button" class="btn btn-primary" @click="startApprove">{{ $t('console.signups.approve') }}</button>
                        <button type="button" class="btn btn-outline-primary" @click="startDecision('changes')">{{ $t('console.signups.askChanges') }}</button>
                        <button type="button" class="btn btn-outline-danger" @click="startDecision('reject')">{{ $t('console.signups.reject') }}</button>
                    </template>
                </template>
            </PageHeader>

            <div v-if="signUp.status === 'approved' && signUp.organization" class="alert alert-success" role="status">
                {{ $t('console.signups.approvedBy', { name: signUp.decided_by || '—', date: formatDateTime(signUp.decided_at) }) }}
                <router-link :to="{ name: 'console-organization', params: { id: signUp.organization.id } }" class="ms-1">{{ $t('console.signups.openOrganization') }}</router-link>
            </div>
            <div v-else-if="signUp.review_note" class="alert" :class="signUp.status === 'rejected' ? 'alert-danger' : 'alert-info'" role="status">
                <strong>{{ $t(signUp.status === 'rejected' ? 'console.signups.rejectedBy' : 'console.signups.changesBy', { name: signUp.decided_by || '—', date: formatDateTime(signUp.decided_at) }) }}</strong>
                <p class="mb-0 mt-1" style="white-space: pre-line">{{ signUp.review_note }}</p>
            </div>
            <div v-if="signUp.missing.length && signUp.status === 'submitted'" class="alert alert-warning" role="status">
                {{ $t('console.signups.missingNow') }} {{ signUp.missing.map((m) => $t(`signup.missing.${m}`)).join(', ') }}
            </div>

            <div class="row g-4">
                <section class="col-lg-6" aria-labelledby="signup-org">
                    <h2 id="signup-org" class="h5">{{ $t('signup.sections.organization') }}</h2>
                    <dl class="row mb-0">
                        <dt class="col-sm-5">{{ $t('signup.fields.organizationType') }}</dt>
                        <dd class="col-sm-7">{{ $t(`console.types.${signUp.organization_type}`) }}</dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.board') }}</dt>
                        <dd class="col-sm-7">{{ $t(`signup.boards.${signUp.board}`) }}</dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.affiliationNo') }}</dt>
                        <dd class="col-sm-7">{{ signUp.affiliation_no || '—' }}</dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.udise') }}</dt>
                        <dd class="col-sm-7">{{ signUp.udise_code || '—' }}</dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.address') }}</dt>
                        <dd class="col-sm-7">{{ signUp.address }}, {{ signUp.city }}, {{ signUp.state }} {{ signUp.pin_code }}</dd>
                        <dt class="col-sm-5">{{ $t('console.signups.askedAddress') }}</dt>
                        <dd class="col-sm-7"><code>{{ signUp.slug }}</code></dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.plan') }}</dt>
                        <dd class="col-sm-7">{{ signUp.plan || $t('signup.planUndecided') }}</dd>
                    </dl>
                </section>

                <section class="col-lg-6" aria-labelledby="signup-contact">
                    <h2 id="signup-contact" class="h5">{{ $t('signup.sections.contact') }}</h2>
                    <dl class="row mb-0">
                        <dt class="col-sm-5">{{ $t('console.signups.contactName') }}</dt>
                        <dd class="col-sm-7">{{ signUp.contact_name }} <span class="text-body-secondary">· {{ signUp.contact_designation }}</span></dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.email') }}</dt>
                        <dd class="col-sm-7">
                            {{ signUp.contact_email }}
                            <span v-if="signUp.email_verified_at" class="badge text-bg-success ms-1">{{ $t('console.signups.confirmed') }}</span>
                        </dd>
                        <dt class="col-sm-5">{{ $t('signup.fields.mobile') }}</dt>
                        <dd class="col-sm-7">
                            {{ signUp.contact_mobile }}
                            <span class="badge ms-1" :class="signUp.mobile_verified_at ? 'text-bg-success' : 'text-bg-warning'">
                                {{ signUp.mobile_verified_at ? $t('console.signups.confirmed') : $t('console.signups.notConfirmed') }}
                            </span>
                        </dd>
                        <dt class="col-sm-5">{{ $t('console.signups.submitted') }}</dt>
                        <dd class="col-sm-7">{{ signUp.submitted_at ? formatDateTime(signUp.submitted_at) : '—' }}</dd>
                    </dl>
                </section>
            </div>

            <section class="mt-4" aria-labelledby="signup-documents">
                <h2 id="signup-documents" class="h5">{{ $t('signup.sections.documents') }}</h2>
                <p v-if="!signUp.documents.length" class="text-body-secondary">{{ $t('console.signups.noDocuments') }}</p>
                <ul v-else class="list-group">
                    <li v-for="doc in signUp.documents" :key="doc.id" class="list-group-item d-flex justify-content-between align-items-center gap-3" :class="{ 'text-body-secondary': doc.replaced }">
                        <div>
                            <span class="fw-semibold">{{ $t(`signup.documents.${doc.kind}`) }}</span>
                            <span v-if="doc.replaced" class="badge text-bg-light border ms-1">{{ $t('console.signups.replaced') }}</span>
                            <span class="d-block small">{{ doc.name }} · {{ formatBytes(doc.size) }} · {{ formatDateTime(doc.uploaded_at) }}</span>
                        </div>
                        <button v-if="doc.scan_status === 'clean'" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.signups.open')}: ${doc.name}`" @click="openDocument(doc)">
                            {{ $t('console.signups.open') }}
                        </button>
                        <span v-else class="badge" :class="doc.scan_status === 'infected' ? 'text-bg-danger' : 'text-bg-warning'">{{ $t(`signup.scan.${doc.scan_status}`) }}</span>
                    </li>
                </ul>
            </section>
        </template>

        <AppDrawer :open="approval !== null" :title="$t('console.signups.approveTitle')" @close="approval = null">
            <form v-if="approval" id="approve-form" novalidate @submit.prevent="approve">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('console.signups.approveIntro', { name: signUp.contact_name, email: signUp.contact_email }) }}</p>
                <SelectField v-model="approval.plan" :label="$t('console.signups.trialOf')" :options="planOptions" :error="errors.plan" required />
                <TextField
                    v-model="approval.organizationSlug"
                    :label="$t('console.signups.organizationAddress')"
                    :hint="$t('console.fields.addressHint', { address: `${approval.organizationSlug || '…'}.${baseDomain}` })"
                    :maxlength="50"
                    :error="errors.organization_slug"
                    required
                />
                <TextField
                    v-model="approval.schoolSlug"
                    :label="$t('console.signups.schoolAddress')"
                    :hint="$t('console.fields.addressHint', { address: `${approval.schoolSlug || '…'}.${baseDomain}` })"
                    :maxlength="50"
                    :error="errors.school_slug"
                    required
                />
            </form>
            <template #footer>
                <button type="submit" form="approve-form" class="btn btn-primary" :disabled="busy">{{ $t('console.signups.approve') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="approval = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="decision !== null" :title="decision ? $t(`console.signups.${decision.kind}Title`) : ''" @close="decision = null">
            <form v-if="decision" id="decision-form" novalidate @submit.prevent="decide">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t(`console.signups.${decision.kind}Intro`) }}</p>
                <label for="decision-reason" class="form-label">{{ $t(`console.signups.${decision.kind}Label`) }}<span class="text-danger" aria-hidden="true"> *</span></label>
                <textarea id="decision-reason" v-model="decision.reason" class="form-control" :class="{ 'is-invalid': errors.reason }" rows="4" maxlength="500" required />
                <div v-if="errors.reason" class="invalid-feedback">{{ errors.reason }}</div>
            </form>
            <template #footer>
                <button type="submit" form="decision-form" class="btn" :class="decision?.kind === 'reject' ? 'btn-danger' : 'btn-primary'" :disabled="busy">
                    {{ decision ? $t(`console.signups.${decision.kind === 'reject' ? 'reject' : 'askChanges'}`) : '' }}
                </button>
                <button type="button" class="btn btn-outline-secondary" @click="decision = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    approveSignUp, consoleSignUpDocumentUrl, fetchConsoleSignUp, fetchPlans, rejectSignUp, requestSignUpChanges,
} from '@/api/console';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatBytes, formatDateTime } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import StatusBadge from './StatusBadge.vue';
import { BASE_DOMAIN, fieldErrors, slugFrom } from './console';

/** Console → one sign-up: its details and documents, and the decision on it (decision 74). */
export default {
    name: 'SignUpPage',
    components: { AppDrawer, AppModal, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, StatusBadge, TextField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return {
            signUp: null, loading: true, error: null, plans: [], approval: null, decision: null, errors: {}, busy: false, baseDomain: BASE_DOMAIN,
        };
    },
    computed: {
        canDecide() {
            return useSessionStore().can('platform.signup.approve');
        },
        planOptions() {
            return this.plans.filter((p) => p.is_active).map((p) => ({ value: p.id, label: `${p.name} · ${this.$t('console.organizations.trialDays', { days: p.trial_days })}` }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatBytes,
        formatDateTime,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.signUp = await fetchConsoleSignUp(this.id);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        async openDocument(doc) {
            // Open the tab first, while the click still counts as the person's own action.
            const tab = window.open('', '_blank');
            try {
                const url = await consoleSignUpDocumentUrl(this.id, doc.id);
                if (tab) tab.location = url;
                else window.location.assign(url);
            } catch (error) {
                tab?.close();
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
        async startApprove() {
            this.errors = {};
            try {
                if (!this.plans.length) this.plans = (await fetchPlans()).data;
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
                return;
            }
            const wished = this.plans.find((p) => p.id === this.signUp.plan_id && p.is_active);
            this.approval = { plan: wished?.id ?? '', organizationSlug: slugFrom(this.signUp.organization_name), schoolSlug: this.signUp.slug };
        },
        async approve() {
            this.busy = true;
            this.errors = {};
            try {
                this.signUp = await approveSignUp(this.id, this.approval);
                this.approval = null;
                notifySuccess(this.$t('console.signups.approved', { name: this.signUp.organization_name }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startDecision(kind) {
            this.errors = {};
            this.decision = { kind, reason: '' };
        },
        async decide() {
            this.busy = true;
            this.errors = {};
            try {
                const send = this.decision.kind === 'reject' ? rejectSignUp : requestSignUpChanges;
                this.signUp = await send(this.id, this.decision.reason);
                notifySuccess(this.$t(this.decision.kind === 'reject' ? 'console.signups.rejected' : 'console.signups.changesSent'));
                this.decision = null;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
