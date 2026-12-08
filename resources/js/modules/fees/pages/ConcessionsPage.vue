<template>
    <div>
        <PageHeader :title="$t('fees.concessions.title')" :subtitle="$t('fees.concessions.intro')">
            <template v-if="canManage && tab === 'kinds' && !loading && !error" #actions>
                <button type="button" class="btn btn-outline-primary" @click="startUsual">{{ $t('fees.concessions.usual') }}</button>
                <button type="button" class="btn btn-primary" @click="startType(null)">{{ $t('fees.concessions.addType') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading && !meta" :rows="6" />
        <ErrorState v-else-if="error && !meta" :message="error" @retry="load" />
        <AppTabs v-else v-model="tab" :tabs="tabs">
            <template #given>
                <div class="row g-3 mb-3">
                    <div class="col-sm-6 col-lg-4">
                        <SelectField v-model="year" :label="$t('fees.lateFees.year')" :options="yearOptions" @update:model-value="load" />
                    </div>
                </div>
                <EmptyState v-if="!concessions.length" icon="file" :title="$t('fees.concessions.empty')" :text="$t('fees.concessions.emptyHelp')" />
                <div v-else class="card">
                    <div class="table-responsive">
                        <table class="table vm-table align-middle mb-0">
                            <caption class="visually-hidden">{{ $t('fees.concessions.tabGiven') }}</caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ $t('fees.concessions.student') }}</th>
                                    <th scope="col">{{ $t('fees.concessions.kind') }}</th>
                                    <th scope="col">{{ $t('fees.concessions.amount') }}</th>
                                    <th scope="col">{{ $t('fees.concessions.days') }}</th>
                                    <th scope="col">{{ $t('fees.concessions.status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="c in concessions" :key="c.id">
                                    <td>
                                        <RouterLink :to="{ name: 'student-fee', params: { id: c.enrollment } }">{{ c.student.name }}</RouterLink>
                                        <span class="d-block small text-body-secondary">{{ c.section }} · {{ c.student.admission_no }}</span>
                                    </td>
                                    <td>{{ c.type.name }}<span class="d-block small text-body-secondary">{{ c.reason }}</span></td>
                                    <td>{{ concessionText(c) }}<span class="d-block small text-body-secondary">{{ c.head ? c.head.name : $t('fees.concessions.allHeads') }}</span></td>
                                    <td class="small text-nowrap">{{ $t('fees.concessions.fromTo', { from: formatDate(c.valid_from), to: formatDate(c.valid_to) }) }}</td>
                                    <td>
                                        <span class="badge" :class="statusClass(c.status)">{{ $t(`fees.concessions.statuses.${c.status}`) }}</span>
                                        <span v-if="c.ended_on" class="d-block small text-body-secondary">{{ $t('fees.concessions.endedAfter', { date: formatDate(c.ended_on), reason: c.end_reason }) }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
            <template #kinds>
                <EmptyState v-if="!types.length" icon="file" :title="$t('fees.concessions.typesEmpty')" :text="$t('fees.concessions.typesEmptyHelp')" />
                <div v-else class="card">
                    <ul class="list-group list-group-flush">
                        <li v-for="type in types" :key="type.id" class="list-group-item d-flex flex-wrap align-items-center gap-2" :class="{ 'text-body-secondary': type.archived }">
                            <span class="me-auto">
                                {{ type.name }}
                                <span class="small text-body-secondary ms-2">{{ $t(`fees.concessions.kinds.${type.kind}`) }} · {{ usualText(type) }}</span>
                                <span v-if="type.archived" class="badge text-bg-secondary ms-1">{{ $t('fees.archived') }}</span>
                            </span>
                            <template v-if="canManage">
                                <template v-if="!type.archived">
                                    <button type="button" class="btn btn-outline-primary btn-sm" :aria-label="`${$t('fees.change')}: ${type.name}`" @click="startType(type)">{{ $t('fees.change') }}</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.archive')}: ${type.name}`" :disabled="busy" @click="toggle(type, false)">{{ $t('fees.archive') }}</button>
                                </template>
                                <button v-else type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.restore')}: ${type.name}`" :disabled="busy" @click="toggle(type, true)">{{ $t('fees.restore') }}</button>
                            </template>
                        </li>
                    </ul>
                </div>
            </template>
        </AppTabs>

        <AppDrawer :open="typeForm !== null" :title="typeForm?.id ? $t('fees.concessions.editType', { name: typeForm.savedName }) : $t('fees.concessions.addType')" @close="typeForm = null">
            <form v-if="typeForm" id="type-form" novalidate @submit.prevent="saveType">
                <FormErrors :errors="errors" />
                <TextField v-model="typeForm.name" :label="$t('fees.concessions.name')" :error="errors.name" :maxlength="80" required />
                <SelectField v-model="typeForm.kind" :label="$t('fees.concessions.kind')" :options="kindOptions" :error="errors.kind" required />
                <SelectField v-model="typeForm.default_mode" :label="$t('fees.concessions.defaultMode')" :options="modeOptions" :placeholder="$t('fees.concessions.noDefault')" :hint="$t('fees.concessions.defaultHint')" :error="errors.default_mode" />
                <TextField v-if="typeForm.default_mode" v-model="typeForm.default_value" :label="$t('fees.concessions.defaultValue')" :error="errors.default_value" inputmode="decimal" required />
            </form>
            <template #footer>
                <button type="submit" form="type-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="typeForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="usualForm !== null" :title="$t('fees.concessions.usual')" @close="usualForm = null">
            <form v-if="usualForm" id="usual-form" novalidate @submit.prevent="addUsual">
                <p class="small">{{ $t('fees.concessions.usualHelp') }}</p>
                <FormErrors :errors="errors" />
                <fieldset>
                    <legend class="form-label fs-6">{{ $t('fees.concessions.usualPick') }}</legend>
                    <div v-for="item in usual" :key="item.key" class="form-check">
                        <input :id="`usual-${item.key}`" v-model="usualForm.keys" class="form-check-input" type="checkbox" :value="item.key" :disabled="item.exists">
                        <label class="form-check-label" :for="`usual-${item.key}`">
                            {{ item.name }}
                            <span class="small text-body-secondary">· {{ usualText(item) }}</span>
                            <span v-if="item.exists" class="small text-body-secondary"> · {{ $t('fees.concessions.usualExists') }}</span>
                        </label>
                    </div>
                </fieldset>
            </form>
            <template #footer>
                <button type="submit" form="usual-form" class="btn btn-primary" :disabled="busy || !usualForm?.keys.length">{{ $t('fees.concessions.usualAdd', { count: usualForm?.keys.length || 0 }, usualForm?.keys.length || 0) }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="usualForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { addUsualConcessionTypes, archiveConcessionType, createConcessionType, fetchConcessions, updateConcessionType } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppTabs from '@/components/layout/AppTabs.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

const KINDS = ['sibling', 'staff_ward', 'merit', 'rte', 'need', 'other'];

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Fees → Concessions (decision 114): the year's concessions and where each stands, and the kinds
 * of concession the school gives with their usual amounts. A concession is given on the
 * student's fees page.
 */
export default {
    name: 'ConcessionsPage',
    components: { AppDrawer, AppTabs, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { tab: 'given', concessions: [], types: [], usual: [], meta: null, year: '', loading: true, error: null, busy: false, errors: {}, typeForm: null, usualForm: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.setup.manage');
        },
        tabs() {
            return [{ key: 'given', label: this.$t('fees.concessions.tabGiven') }, { key: 'kinds', label: this.$t('fees.concessions.tabKinds') }];
        },
        yearOptions() {
            return (this.meta?.years || []).map((y) => ({ value: y.id, label: y.closed ? this.$t('fees.structures.yearClosed', { name: y.name }) : y.name }));
        },
        kindOptions() {
            return KINDS.map((k) => ({ value: k, label: this.$t(`fees.concessions.kinds.${k}`) }));
        },
        modeOptions() {
            return ['percent', 'fixed'].map((m) => ({ value: m, label: this.$t(`fees.concessions.modes.${m}`) }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchConcessions(this.year || null);
                this.concessions = answer.data;
                this.meta = answer.meta;
                this.year = answer.meta.year || '';
                this.showTypes(answer.meta);
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        showTypes({ types, usual }) {
            this.types = types;
            this.usual = usual;
        },
        concessionText(c) {
            return c.mode === 'percent' ? this.$t('fees.concessions.percent', { value: Number(c.value) }) : this.$t('fees.concessions.fixedEach', { amount: formatInr(c.value) });
        },
        usualText(type) {
            if (!type.default_mode) return this.$t('fees.concessions.noDefault');
            return type.default_mode === 'percent' ? this.$t('fees.concessions.percent', { value: Number(type.default_value) }) : this.$t('fees.concessions.fixedEach', { amount: formatInr(type.default_value) });
        },
        statusClass(status) {
            return { waiting: 'text-bg-warning', approved: 'text-bg-success', rejected: 'text-bg-danger', withdrawn: 'text-bg-secondary' }[status];
        },
        startType(type) {
            this.errors = {};
            this.typeForm = type
                ? { id: type.id, savedName: type.name, name: type.name, kind: type.kind, default_mode: type.default_mode || '', default_value: type.default_value ? String(Number(type.default_value)) : '' }
                : { id: null, name: '', kind: 'other', default_mode: '', default_value: '' };
        },
        async saveType() {
            const form = this.typeForm;
            const body = { name: form.name, kind: form.kind, default_mode: form.default_mode || null, default_value: form.default_mode ? form.default_value : null };
            this.busy = true;
            this.errors = {};
            try {
                this.showTypes((await (form.id ? updateConcessionType(form.id, body) : createConcessionType(body))).data);
                this.typeForm = null;
                notifySuccess(this.$t('fees.concessions.typeSaved', { name: form.name }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startUsual() {
            this.errors = {};
            this.usualForm = { keys: this.usual.filter((u) => !u.exists).map((u) => u.key) };
        },
        async addUsual() {
            this.busy = true;
            this.errors = {};
            try {
                const answer = await addUsualConcessionTypes(this.usualForm.keys);
                this.showTypes(answer.data);
                this.usualForm = null;
                notifySuccess(this.$t('fees.concessions.usualAdded', { count: answer.added.length }, answer.added.length));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async toggle(type, restore) {
            this.busy = true;
            try {
                this.showTypes((await archiveConcessionType(type.id, restore)).data);
                notifySuccess(this.$t(restore ? 'fees.restoredNamed' : 'fees.archivedNamed', { name: type.name }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
