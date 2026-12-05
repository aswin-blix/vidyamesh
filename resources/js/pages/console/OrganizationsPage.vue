<template>
    <div>
        <PageHeader :title="$t('console.organizations.title')" :subtitle="$t('console.organizations.intro')">
            <template #actions>
                <button v-can="'platform.organization.manage'" type="button" class="btn btn-primary" @click="startNew">{{ $t('console.organizations.add') }}</button>
            </template>
        </PageHeader>

        <DataTable
            :columns="columns"
            :rows="rows"
            :total="total"
            :page="page"
            :per-page="25"
            :loading="loading"
            :error="error"
            :caption="$t('console.organizations.title')"
            storage-key="console.organizations"
            @update:page="(p) => { page = p; load(); }"
            @retry="load"
        >
            <template #filters>
                <div class="vm-filter">
                    <label for="org-search" class="form-label">{{ $t('console.organizations.search') }}</label>
                    <input id="org-search" v-model="search" type="search" class="form-control" :placeholder="$t('console.organizations.searchHint')" @input="searchSoon">
                </div>
                <div class="vm-filter">
                    <label for="org-status" class="form-label">{{ $t('console.organizations.status') }}</label>
                    <select id="org-status" v-model="status" class="form-select" @change="reload">
                        <option value="">{{ $t('console.organizations.anyStatus') }}</option>
                        <option v-for="s in statuses" :key="s" :value="s">{{ $t(`console.statuses.${s}`) }}</option>
                    </select>
                </div>
            </template>
            <template #cell-name="{ row }">
                <router-link :to="{ name: 'console-organization', params: { id: row.id } }">{{ row.name }}</router-link>
                <code class="d-block small">{{ row.slug }}</code>
            </template>
            <template #cell-type="{ value }">{{ $t(`console.types.${value}`) }}</template>
            <template #cell-status="{ value }"><StatusBadge :status="value" /></template>
            <template #cell-subscription="{ value }">
                <template v-if="value">{{ value.plan }} <StatusBadge :status="value.status" class="ms-1" /></template>
                <span v-else class="text-body-secondary">{{ $t('console.organizations.noPlan') }}</span>
            </template>
            <template #cell-created_at="{ value }">{{ formatDate(value) }}</template>
            <template #empty>
                <EmptyState icon="users" :title="search || status ? $t('console.organizations.noMatch') : $t('console.organizations.empty')" />
            </template>
        </DataTable>

        <AppDrawer :open="form !== null" :title="$t('console.organizations.addTitle')" @close="form = null">
            <form v-if="form" id="org-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <fieldset class="mb-3">
                    <legend class="h6">{{ $t('console.organizations.organization') }}</legend>
                    <TextField v-model="form.name" :label="$t('console.fields.organizationName')" :maxlength="150" :error="errors.name" required @update:model-value="suggest('slug', form.name)" />
                    <TextField v-model="form.slug" :label="$t('console.fields.address')" :hint="$t('console.fields.addressHint', { address: `${form.slug || '…'}.${baseDomain}` })" :maxlength="50" :error="errors.slug" required @update:model-value="touched.slug = true" />
                    <SelectField v-model="form.type" :label="$t('console.fields.type')" :options="typeOptions" :error="errors.type" required />
                    <TextField v-model="form.billing_name" :label="$t('console.fields.billingName')" :maxlength="150" :error="errors.billing_name" />
                    <TextField v-model="form.billing_gstin" :label="$t('console.fields.gstin')" :maxlength="15" :error="errors.billing_gstin" />
                    <TextField v-model="form.billing_address" :label="$t('console.fields.billingAddress')" :maxlength="500" :error="errors.billing_address" />
                    <SelectField v-model="form.plan" :label="$t('console.organizations.trialPlan')" :hint="$t('console.organizations.trialPlanHint')" :options="planOptions" :error="errors.plan" required />
                </fieldset>
                <fieldset>
                    <legend class="h6">{{ $t('console.organizations.firstSchool') }}</legend>
                    <TextField v-model="form.school.name" :label="$t('console.fields.schoolName')" :maxlength="150" :error="errors['school.name']" required @update:model-value="suggest('school', form.school.name)" />
                    <TextField v-model="form.school.slug" :label="$t('console.fields.address')" :hint="$t('console.fields.addressHint', { address: `${form.school.slug || '…'}.${baseDomain}` })" :maxlength="50" :error="errors['school.slug']" required @update:model-value="touched.school = true" />
                    <TextField v-model="form.school.affiliation_no" :label="$t('console.fields.affiliationNo')" :maxlength="30" :error="errors['school.affiliation_no']" />
                    <TextField v-model="form.school.udise_code" :label="$t('console.fields.udise')" :maxlength="11" :error="errors['school.udise_code']" />
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="org-form" class="btn btn-primary" :disabled="saving">{{ $t('console.organizations.create') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { createOrganization, fetchOrganizations, fetchPlans } from '@/api/console';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { notifyError, notifySuccess } from '@/utils/notify';
import StatusBadge from './StatusBadge.vue';
import { BASE_DOMAIN, fieldErrors, slugFrom } from './console';

/** Console → Organizations: every trust, society or company on the platform, and their schools (decision 72). */
export default {
    name: 'OrganizationsPage',
    components: { AppDrawer, DataTable, EmptyState, FormErrors, PageHeader, SelectField, StatusBadge, TextField },
    data() {
        return {
            rows: [],
            total: 0,
            page: 1,
            loading: true,
            error: null,
            search: '',
            status: '',
            timer: null,
            form: null,
            touched: { slug: false, school: false },
            errors: {},
            saving: false,
            baseDomain: BASE_DOMAIN,
            statuses: ['pending', 'active', 'grace', 'suspended'],
            plans: [],
        };
    },
    computed: {
        columns() {
            return [
                { key: 'name', label: this.$t('console.columns.organization'), required: true },
                { key: 'type', label: this.$t('console.columns.type') },
                { key: 'schools', label: this.$t('console.columns.schools'), align: 'end' },
                { key: 'status', label: this.$t('console.columns.status') },
                { key: 'subscription', label: this.$t('console.columns.plan') },
                { key: 'created_at', label: this.$t('console.columns.created') },
            ];
        },
        planOptions() {
            return this.plans.filter((p) => p.is_active).map((p) => ({ value: p.id, label: `${p.name} · ${this.$t('console.organizations.trialDays', { days: p.trial_days })}` }));
        },
        typeOptions() {
            return ['trust', 'society', 'company', 'individual'].map((t) => ({ value: t, label: this.$t(`console.types.${t}`) }));
        },
    },
    created() {
        this.load();
    },
    beforeUnmount() {
        clearTimeout(this.timer);
    },
    methods: {
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const result = await fetchOrganizations({ search: this.search || undefined, status: this.status || undefined, page: this.page, per_page: 25 });
                this.rows = result.data;
                this.total = result.meta.total;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        reload() {
            this.page = 1;
            this.load();
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.reload, 300);
        },
        async startNew() {
            if (!this.plans.length) {
                try {
                    this.plans = (await fetchPlans()).data;
                } catch (error) {
                    notifyError(errorMessage(error) || this.$t('errors.generic'));
                    return;
                }
            }
            const first = this.plans.find((p) => p.is_active);
            this.form = { name: '', slug: '', type: 'trust', billing_name: '', billing_gstin: '', billing_address: '', plan: first?.id ?? '', school: { name: '', slug: '', affiliation_no: '', udise_code: '' } };
            this.touched = { slug: false, school: false };
            this.errors = {};
        },
        suggest(which, name) {
            if (which === 'slug' && !this.touched.slug) this.form.slug = slugFrom(name);
            if (which === 'school' && !this.touched.school) this.form.school.slug = slugFrom(name);
        },
        async save() {
            this.saving = true;
            this.errors = {};
            try {
                const blank = (v) => (v === '' ? null : v);
                const organization = await createOrganization({
                    ...this.form,
                    billing_name: blank(this.form.billing_name),
                    billing_gstin: blank(this.form.billing_gstin.toUpperCase()),
                    billing_address: blank(this.form.billing_address),
                    school: { ...this.form.school, affiliation_no: blank(this.form.school.affiliation_no), udise_code: blank(this.form.school.udise_code) },
                });
                notifySuccess(this.$t('console.organizations.created', { name: organization.name }));
                this.form = null;
                this.$router.push({ name: 'console-organization', params: { id: organization.id } });
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.saving = false;
            }
        },
        formatDate(iso) {
            return iso ? new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeZone: 'Asia/Kolkata' }).format(new Date(iso)) : '—';
        },
    },
};
</script>
