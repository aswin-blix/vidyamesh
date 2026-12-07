<template>
    <div>
        <PageHeader :title="$t('fees.structures.title')" :subtitle="$t('fees.structures.intro')">
            <template v-if="!loading && !error" #actions>
                <SelectField v-if="years.length" v-model="year" :label="$t('fees.structures.year')" :options="yearOptions" @update:model-value="load" />
                <button v-if="canManage && currentYear && !currentYear.closed" type="button" class="btn btn-primary" @click="start">{{ $t('fees.structures.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="6" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('fees.structures.noYears')" />
        <EmptyState v-else-if="!structures.length" icon="file" :title="$t('fees.structures.empty')" :text="$t('fees.structures.emptyHelp')" />
        <div v-else class="card">
            <div class="table-responsive">
                <table class="table vm-table align-middle mb-0">
                    <caption class="visually-hidden">{{ $t('fees.structures.title') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('fees.structures.name') }}</th>
                            <th scope="col">{{ $t('fees.structures.appliesTo') }}</th>
                            <th scope="col" class="text-end">{{ $t('fees.structures.perStudent') }}</th>
                            <th scope="col">{{ $t('fees.structures.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="structure in structures" :key="structure.id" :class="{ 'text-body-secondary': structure.archived }">
                            <td>
                                <RouterLink :to="{ name: 'fee-structure', params: { id: structure.id } }">{{ structure.name }}</RouterLink>
                                <span v-if="structure.replaces" class="d-block small text-body-secondary">{{ $t('fees.structures.revisionOf', { name: structure.replaces.name }) }}</span>
                            </td>
                            <td class="small">{{ describe(structure.applies_to) }}</td>
                            <td class="text-end text-nowrap">
                                {{ formatInr(structure.total) }}
                                <span v-if="structure.optional_total !== '0.00'" class="d-block small text-body-secondary">{{ $t('fees.structures.plusOptional', { amount: formatInr(structure.optional_total) }) }}</span>
                            </td>
                            <td><span class="badge" :class="badge(structure).cls">{{ $t(badge(structure).key) }}</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <AppDrawer :open="form !== null" :title="$t('fees.structures.add')" @close="form = null">
            <form v-if="form" id="structure-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.name" :label="$t('fees.structures.name')" :hint="$t('fees.structures.nameHint')" :error="errors.name" :maxlength="80" required />
                <AppliesToFields v-model="form.applies_to" :classes="meta.classes" :streams="meta.streams" :mediums="meta.mediums" :errors="errors" />
            </form>
            <template #footer>
                <button type="submit" form="structure-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.structures.create') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { createFeeStructure, fetchFeeStructures } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatInr } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';
import { describeAppliesTo, statusBadge } from '../appliesTo';
import AppliesToFields from '../components/AppliesToFields.vue';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Fees → Fee structures (decision 112): a year's structures, whom each applies to, what a student
 * pays in the year, and whether it is approved. A new structure starts as a draft.
 */
export default {
    name: 'FeeStructuresPage',
    components: { AppDrawer, AppliesToFields, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { structures: [], meta: null, year: '', loading: true, error: null, busy: false, errors: {}, form: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.setup.manage');
        },
        years() {
            return this.meta?.years || [];
        },
        currentYear() {
            return this.years.find((y) => y.id === this.year) || null;
        },
        yearOptions() {
            return this.years.map((y) => ({ value: y.id, label: y.closed ? this.$t('fees.structures.yearClosed', { name: y.name }) : y.name }));
        },
    },
    created() {
        this.year = this.$route.query.year || '';
        this.load();
    },
    methods: {
        formatInr,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchFeeStructures(this.year || null);
                this.structures = answer.data;
                this.meta = answer.meta;
                this.year = answer.meta.year || '';
                if (this.$route.query.year !== this.year && this.year) this.$router.replace({ query: { year: this.year } });
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        describe(appliesTo) {
            return describeAppliesTo(this.$t, appliesTo);
        },
        badge(structure) {
            return statusBadge(structure);
        },
        start() {
            this.errors = {};
            this.form = { name: '', applies_to: { classes: [], streams: [], mediums: [], admission: 'all', rte: 'all' } };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            try {
                const answer = await createFeeStructure({ academic_year: this.year, name: this.form.name, applies_to: this.form.applies_to });
                this.form = null;
                notifySuccess(this.$t('fees.structures.created', { name: answer.data.name }));
                this.$router.push({ name: 'fee-structure', params: { id: answer.data.id } });
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
