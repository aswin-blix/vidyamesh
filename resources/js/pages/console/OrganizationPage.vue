<template>
    <div>
        <LoadingState v-if="loading" :rows="5" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />

        <template v-else-if="org">
            <PageHeader :title="org.name" :subtitle="$t(`console.types.${org.type}`)">
                <template #actions>
                    <StatusBadge :status="org.status" class="align-self-center" />
                    <template v-if="canManage">
                        <button type="button" class="btn btn-outline-primary" @click="startEdit">{{ $t('console.organization.edit') }}</button>
                        <button type="button" class="btn btn-outline-danger" @click="startStatus">{{ $t('console.organization.changeStatus') }}</button>
                    </template>
                </template>
            </PageHeader>

            <dl class="row mb-4">
                <dt class="col-sm-3">{{ $t('console.fields.address') }}</dt>
                <dd class="col-sm-9"><code>{{ org.slug }}</code><span v-for="host in org.hosts" :key="host" class="d-block small text-body-secondary">{{ host }}</span></dd>
                <dt class="col-sm-3">{{ $t('console.fields.billingName') }}</dt>
                <dd class="col-sm-9">{{ org.billing_name || '—' }}</dd>
                <dt class="col-sm-3">{{ $t('console.fields.gstin') }}</dt>
                <dd class="col-sm-9">{{ org.billing_gstin || '—' }}</dd>
                <dt class="col-sm-3">{{ $t('console.fields.billingAddress') }}</dt>
                <dd class="col-sm-9">{{ org.billing_address || '—' }}</dd>
            </dl>

            <SubscriptionSection v-if="canSeeSubscription" :organization-id="id" :schools="org.school_list" @changed="load" />

            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h5 mb-0">{{ $t('console.organization.schools', { count: org.school_list.length }) }}</h2>
                <button v-if="canManage" type="button" class="btn btn-primary btn-sm" @click="startSchool(null)">{{ $t('console.organization.addSchool') }}</button>
            </div>

            <section v-for="school in org.school_list" :key="school.id" class="card mb-3" :aria-labelledby="`school-${school.id}`">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <h3 :id="`school-${school.id}`" class="h6 mb-1">{{ school.name }} <StatusBadge :status="school.status" class="ms-1" /></h3>
                            <p v-if="school.name_local" class="small mb-1">{{ school.name_local }}</p>
                            <p class="small text-body-secondary mb-0">
                                {{ $t('console.fields.affiliationNo') }}: {{ school.affiliation_no || '—' }} · {{ $t('console.fields.udise') }}: {{ school.udise_code || '—' }}
                            </p>
                        </div>
                        <div v-if="canManage || canSeeImplementation" class="d-flex gap-2 align-items-start">
                            <button v-if="canImpersonate && school.status !== 'closed'" type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.impersonation.signInAs')}: ${school.name}`" @click="startSupport(school)">{{ $t('console.impersonation.signInAs') }}</button>
                            <router-link v-if="canSeeImplementation" :to="{ name: 'console-school-implementation', params: { id: school.id } }" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.implementation.checklist')}: ${school.name}`">{{ $t('console.implementation.checklist') }}</router-link>
                            <template v-if="canManage">
                                <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.organization.editSchool')}: ${school.name}`" @click="startSchool(school)">{{ $t('console.organization.editSchool') }}</button>
                                <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('console.domains.add')}: ${school.name}`" @click="startDomain(school)">{{ $t('console.domains.add') }}</button>
                            </template>
                        </div>
                    </div>

                    <table class="table table-sm align-middle mt-3 mb-0">
                        <caption class="visually-hidden">{{ $t('console.domains.caption', { school: school.name }) }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('console.domains.host') }}</th>
                                <th scope="col">{{ $t('console.domains.state') }}</th>
                                <th v-if="canManage" scope="col" class="text-end">{{ $t('console.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="domain in school.domains" :key="domain.host">
                                <td>
                                    <code>{{ domain.host }}</code>
                                    <div v-if="!domain.verified_at" class="small text-body-secondary mt-1">
                                        {{ $t('console.domains.howTo') }}
                                        <ul class="mb-0">
                                            <li>{{ $t('console.domains.cname') }} <code>{{ domain.host }}</code> → <code>{{ domain.cname_target }}</code></li>
                                            <li>{{ $t('console.domains.txt') }} <code>{{ domain.txt_name }}</code> = <code>{{ domain.txt_value }}</code></li>
                                        </ul>
                                    </div>
                                </td>
                                <td>
                                    <span v-if="domain.primary" class="badge text-bg-primary me-1">{{ $t('console.domains.primary') }}</span>
                                    <span v-if="domain.verified_at" class="badge text-bg-success">{{ $t('console.domains.verified') }}</span>
                                    <span v-else class="badge text-bg-warning">{{ $t('console.domains.waiting') }}</span>
                                </td>
                                <td v-if="canManage" class="text-end text-nowrap">
                                    <button v-if="!domain.verified_at" type="button" class="btn btn-outline-primary btn-sm me-1" :disabled="busy" @click="verify(domain)">{{ $t('console.domains.check') }}</button>
                                    <button v-if="domain.verified_at && !domain.primary" type="button" class="btn btn-outline-primary btn-sm me-1" :disabled="busy" @click="primary(domain)">{{ $t('console.domains.makePrimary') }}</button>
                                    <button v-if="domain.kind === 'custom' && !domain.primary" type="button" class="btn btn-outline-danger btn-sm" :disabled="busy" @click="remove(domain)">{{ $t('console.domains.remove') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <AppDrawer :open="editForm !== null" :title="$t('console.organization.edit')" @close="editForm = null">
            <form v-if="editForm" id="org-edit-form" novalidate @submit.prevent="saveEdit">
                <FormErrors :errors="errors" />
                <TextField v-model="editForm.name" :label="$t('console.fields.organizationName')" :maxlength="150" :error="errors.name" required />
                <SelectField v-model="editForm.type" :label="$t('console.fields.type')" :options="typeOptions" :error="errors.type" required />
                <TextField v-model="editForm.billing_name" :label="$t('console.fields.billingName')" :maxlength="150" :error="errors.billing_name" />
                <TextField v-model="editForm.billing_gstin" :label="$t('console.fields.gstin')" :maxlength="15" :error="errors.billing_gstin" />
                <TextField v-model="editForm.billing_address" :label="$t('console.fields.billingAddress')" :maxlength="500" :error="errors.billing_address" />
            </form>
            <template #footer>
                <button type="submit" form="org-edit-form" class="btn btn-primary" :disabled="busy">{{ $t('console.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="editForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="schoolForm !== null" :title="schoolForm?.id ? $t('console.organization.editSchool') : $t('console.organization.addSchool')" @close="schoolForm = null">
            <form v-if="schoolForm" id="school-form" novalidate @submit.prevent="saveSchool">
                <FormErrors :errors="errors" />
                <TextField v-model="schoolForm.name" :label="$t('console.fields.schoolName')" :maxlength="150" :error="errors.name" required @update:model-value="suggestSlug" />
                <TextField v-model="schoolForm.name_local" :label="$t('console.fields.schoolNameLocal')" :maxlength="150" :error="errors.name_local" />
                <TextField v-if="!schoolForm.id" v-model="schoolForm.slug" :label="$t('console.fields.address')" :hint="$t('console.fields.addressHint', { address: `${schoolForm.slug || '…'}.${baseDomain}` })" :maxlength="50" :error="errors.slug" required @update:model-value="slugTouched = true" />
                <TextField v-model="schoolForm.affiliation_no" :label="$t('console.fields.affiliationNo')" :maxlength="30" :error="errors.affiliation_no" />
                <TextField v-model="schoolForm.udise_code" :label="$t('console.fields.udise')" :maxlength="11" :error="errors.udise_code" />
            </form>
            <template #footer>
                <button type="submit" form="school-form" class="btn btn-primary" :disabled="busy">{{ $t('console.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="schoolForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="supportForm !== null" :title="supportForm ? $t('console.impersonation.drawerTitle', { school: supportForm.schoolName }) : ''" @close="supportForm = null">
            <form v-if="supportForm" id="support-form" novalidate @submit.prevent="saveSupport">
                <p class="small text-body-secondary">{{ $t('console.impersonation.help') }}</p>
                <FormErrors :errors="errors" />
                <LoadingState v-if="supportForm.people === null" :rows="2" />
                <template v-else>
                    <p v-if="!supportForm.people.length" class="text-body-secondary">{{ $t('console.impersonation.nobody') }}</p>
                    <SelectField v-else v-model="supportForm.membership" :label="$t('console.impersonation.person')" :options="personOptions" :error="errors.membership" required />
                </template>
                <div class="mb-3">
                    <label for="support-reason" class="form-label">{{ $t('console.organization.reason') }}<span class="text-danger" aria-hidden="true"> *</span></label>
                    <textarea id="support-reason" v-model="supportForm.reason" class="form-control" :class="{ 'is-invalid': errors.reason }" rows="3" minlength="10" maxlength="500" required aria-describedby="support-reason-hint" />
                    <div id="support-reason-hint" class="form-text">{{ $t('console.impersonation.reasonHint') }}</div>
                    <div v-if="errors.reason" class="invalid-feedback">{{ errors.reason }}</div>
                </div>
                <SelectField v-model="supportForm.minutes" :label="$t('console.impersonation.minutes')" :options="minuteOptions" :error="errors.minutes" required />
            </form>
            <template #footer>
                <button type="submit" form="support-form" class="btn btn-primary" :disabled="busy || !supportForm?.membership">{{ $t('console.impersonation.start') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="supportForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="statusForm !== null" :title="$t('console.organization.changeStatus')" @close="statusForm = null">
            <form v-if="statusForm" id="status-form" novalidate @submit.prevent="saveStatus">
                <FormErrors :errors="errors" />
                <SelectField v-model="statusForm.status" :label="$t('console.organizations.status')" :options="statusOptions" :error="errors.status" required />
                <p class="small text-body-secondary">{{ $t(`console.statusEffects.${statusForm.status}`) }}</p>
                <div class="mb-3">
                    <label for="status-reason" class="form-label">{{ $t('console.organization.reason') }}<span class="text-danger" aria-hidden="true"> *</span></label>
                    <textarea id="status-reason" v-model="statusForm.reason" class="form-control" :class="{ 'is-invalid': errors.reason }" rows="3" maxlength="500" required />
                    <div v-if="errors.reason" class="invalid-feedback">{{ errors.reason }}</div>
                </div>
            </form>
            <template #footer>
                <button type="submit" form="status-form" class="btn btn-danger" :disabled="busy">{{ $t('console.organization.changeStatus') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="statusForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>

        <AppModal :open="domainForm !== null" :title="$t('console.domains.add')" @close="domainForm = null">
            <form v-if="domainForm" id="domain-form" novalidate @submit.prevent="saveDomain">
                <TextField v-model="domainForm.host" :label="$t('console.domains.host')" :hint="$t('console.domains.hostHint')" :maxlength="253" :error="errors.host" required />
            </form>
            <template #footer>
                <button type="submit" form="domain-form" class="btn btn-primary" :disabled="busy">{{ $t('console.domains.add') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="domainForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    addDomain, addSchool, changeOrganizationStatus, fetchOrganization, fetchSchoolPeople, makeDomainPrimary, removeDomain, startImpersonation, updateOrganization, updateSchool,
    verifyDomain,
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
import { confirmAction } from '@/utils/confirm';
import { notifyError, notifySuccess } from '@/utils/notify';
import StatusBadge from './StatusBadge.vue';
import SubscriptionSection from './SubscriptionSection.vue';
import { BASE_DOMAIN, fieldErrors, slugFrom } from './console';

const blank = (v) => (v === '' || v === undefined ? null : v);

/** One organization: its details and status, its schools, and each school's addresses (decision 72). */
export default {
    name: 'OrganizationPage',
    components: { AppDrawer, AppModal, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, StatusBadge, SubscriptionSection, TextField },
    props: {
        id: { type: String, required: true },
    },
    data() {
        return {
            org: null,
            loading: true,
            error: null,
            busy: false,
            errors: {},
            editForm: null,
            schoolForm: null,
            slugTouched: false,
            statusForm: null,
            domainForm: null,
            supportForm: null,
            baseDomain: BASE_DOMAIN,
        };
    },
    computed: {
        canManage() {
            return useSessionStore().can('platform.organization.manage');
        },
        canSeeSubscription() {
            return useSessionStore().can('platform.subscription.view');
        },
        canSeeImplementation() {
            return useSessionStore().can('platform.implementation.view');
        },
        canImpersonate() {
            return useSessionStore().can('platform.impersonation.start');
        },
        personOptions() {
            return (this.supportForm?.people ?? []).map((p) => ({
                value: p.membership,
                label: `${p.name} · ${p.roles.length ? p.roles.join(', ') : this.$t(`home.memberTypes.${p.type}`)}`,
            }));
        },
        minuteOptions() {
            return [15, 30, 60].map((m) => ({ value: m, label: this.$t('console.impersonation.minutesOption', { minutes: m }) }));
        },
        typeOptions() {
            return ['trust', 'society', 'company', 'individual'].map((t) => ({ value: t, label: this.$t(`console.types.${t}`) }));
        },
        statusOptions() {
            return ['pending', 'active', 'grace', 'suspended'].map((s) => ({ value: s, label: this.$t(`console.statuses.${s}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        async load() {
            this.loading = !this.org;
            this.error = null;
            try {
                this.org = await fetchOrganization(this.id);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },

        /** Runs a change; on a validation error keeps the form open with its messages. */
        async run(change, done) {
            this.busy = true;
            this.errors = {};
            try {
                await change();
                if (done) notifySuccess(done);
                await this.load();
                return true;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
                if (this.errors._ || this.errors.domain) notifyError(this.errors._ || this.errors.domain);
                return false;
            } finally {
                this.busy = false;
            }
        },

        startEdit() {
            const { name, type, billing_name: billingName, billing_gstin: gstin, billing_address: address } = this.org;
            this.editForm = { name, type, billing_name: billingName ?? '', billing_gstin: gstin ?? '', billing_address: address ?? '' };
            this.errors = {};
        },
        async saveEdit() {
            const form = { ...this.editForm, billing_name: blank(this.editForm.billing_name), billing_gstin: blank(this.editForm.billing_gstin.toUpperCase()), billing_address: blank(this.editForm.billing_address) };
            if (await this.run(() => updateOrganization(this.id, form), this.$t('console.saved'))) this.editForm = null;
        },

        startStatus() {
            this.statusForm = { status: this.org.status === 'suspended' ? 'active' : 'suspended', reason: '' };
            this.errors = {};
        },
        async saveStatus() {
            const { status, reason } = this.statusForm;
            if (await this.run(() => changeOrganizationStatus(this.id, status, reason), this.$t('console.organization.statusChanged'))) this.statusForm = null;
        },

        startSchool(school) {
            this.schoolForm = school
                ? { id: school.id, name: school.name, name_local: school.name_local ?? '', affiliation_no: school.affiliation_no ?? '', udise_code: school.udise_code ?? '' }
                : { id: null, name: '', name_local: '', slug: '', affiliation_no: '', udise_code: '' };
            this.slugTouched = false;
            this.errors = {};
        },
        suggestSlug() {
            if (!this.schoolForm.id && !this.slugTouched) this.schoolForm.slug = slugFrom(this.schoolForm.name);
        },
        async saveSchool() {
            const { id, ...rest } = this.schoolForm;
            const form = { ...rest, name_local: blank(rest.name_local), affiliation_no: blank(rest.affiliation_no), udise_code: blank(rest.udise_code) };
            const saved = await this.run(() => (id ? updateSchool(id, form) : addSchool(this.id, form)), this.$t('console.saved'));
            if (saved) this.schoolForm = null;
        },

        startDomain(school) {
            this.domainForm = { school: school.id, host: '' };
            this.errors = {};
        },
        async saveDomain() {
            if (await this.run(() => addDomain(this.domainForm.school, this.domainForm.host), this.$t('console.domains.added'))) this.domainForm = null;
        },
        async verify(domain) {
            let verified = false;
            await this.run(async () => { verified = (await verifyDomain(domain.host)).meta.verified; });
            if (verified) notifySuccess(this.$t('console.domains.nowVerified', { host: domain.host }));
            else notifyError(this.$t('console.domains.notYet', { host: domain.host }));
        },
        async startSupport(school) {
            this.errors = {};
            this.supportForm = { school: school.id, schoolName: school.name, people: null, membership: '', reason: '', minutes: 30 };
            try {
                const people = await fetchSchoolPeople(school.id);
                if (this.supportForm?.school === school.id) this.supportForm.people = people;
            } catch (error) {
                this.supportForm = null;
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
        /** Starts the session, then opens the school's address in a new tab with the one-time link. */
        async saveSupport() {
            this.busy = true;
            this.errors = {};
            // Opened now, while the click still counts, so the browser does not block it.
            const tab = window.open('', '_blank');
            // The school's page must not reach back into the console.
            if (tab) tab.opener = null;
            try {
                const { school, membership, reason, minutes } = this.supportForm;
                const session = await startImpersonation({ school, membership, reason, minutes: Number(minutes) });
                this.supportForm = null;
                if (tab) tab.location.href = session.url;
                else window.location.assign(session.url);
            } catch (error) {
                tab?.close();
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async primary(domain) {
            await this.run(() => makeDomainPrimary(domain.host), this.$t('console.domains.nowPrimary', { host: domain.host }));
        },
        async remove(domain) {
            const ok = await confirmAction({
                title: this.$t('console.domains.removeTitle', { host: domain.host }),
                message: this.$t('console.domains.removeMessage'),
                confirmLabel: this.$t('console.domains.remove'),
                danger: true,
            });
            if (ok) await this.run(() => removeDomain(domain.host), this.$t('console.domains.removed', { host: domain.host }));
        },
    },
};
</script>
