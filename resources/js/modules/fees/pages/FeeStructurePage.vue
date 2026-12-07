<template>
    <div>
        <PageHeader :title="structure ? structure.name : $t('fees.structures.title')" :subtitle="structure ? $t('fees.structures.ofYear', { year: structure.year.name }) : ''">
            <template #actions>
                <RouterLink :to="{ name: 'fee-structures', query: structure ? { year: structure.year.id } : {} }" class="btn btn-outline-secondary">{{ $t('fees.structures.back') }}</RouterLink>
                <template v-if="structure && canManage">
                    <template v-if="editable">
                        <button type="button" class="btn btn-outline-primary" @click="startChange">{{ $t('fees.change') }}</button>
                        <button type="button" class="btn btn-primary" :disabled="busy || !structure.heads.length" @click="askApproval">{{ $t('fees.structures.ask') }}</button>
                    </template>
                    <button v-if="structure.status === 'approved' && !structure.archived && !structure.replaced_by" type="button" class="btn btn-outline-primary" @click="startRevise">{{ $t('fees.structures.revise') }}</button>
                    <button v-if="!structure.archived" type="button" class="btn btn-outline-primary" @click="startCopy">{{ $t('fees.structures.copy') }}</button>
                    <button v-if="!structure.archived && structure.status !== 'waiting'" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="archive">{{ $t('fees.archive') }}</button>
                    <button v-if="structure.archived" type="button" class="btn btn-outline-secondary" :disabled="busy" @click="restore">{{ $t('fees.restore') }}</button>
                </template>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="8" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <template v-else-if="structure">
            <div class="card mb-3">
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-sm-3">{{ $t('fees.structures.status') }}</dt>
                        <dd class="col-sm-9"><span class="badge" :class="badge.cls">{{ $t(badge.key) }}</span></dd>
                        <dt class="col-sm-3">{{ $t('fees.structures.appliesTo') }}</dt>
                        <dd class="col-sm-9">{{ describe(structure.applies_to) }}</dd>
                        <dt class="col-sm-3">{{ $t('fees.structures.perStudent') }}</dt>
                        <dd class="col-sm-9 mb-0">
                            {{ formatInr(structure.total) }}
                            <span v-if="structure.optional_total !== '0.00'" class="text-body-secondary">{{ $t('fees.structures.plusOptional', { amount: formatInr(structure.optional_total) }) }}</span>
                        </dd>
                    </dl>
                </div>
            </div>
            <div v-if="structure.status === 'waiting'" class="alert alert-info" role="status">{{ $t('fees.structures.waitingHelp') }}</div>
            <div v-if="structure.replaces" class="alert alert-info" role="status">
                {{ $t('fees.structures.replacesHelp') }}
                <RouterLink :to="{ name: 'fee-structure', params: { id: structure.replaces.id } }" class="alert-link">{{ structure.replaces.name }}</RouterLink>
            </div>
            <div v-if="structure.replaced_by" class="alert alert-info" role="status">
                {{ $t('fees.structures.replacedByHelp') }}
                <RouterLink :to="{ name: 'fee-structure', params: { id: structure.replaced_by.id } }" class="alert-link">{{ structure.replaced_by.name }}</RouterLink>
            </div>
            <div v-if="structure.status === 'approved' && !structure.archived" class="alert alert-light border" role="status">{{ $t('fees.structures.approvedHelp') }}</div>

            <div class="d-flex align-items-center mb-2">
                <h2 class="h5 mb-0 me-auto">{{ $t('fees.structures.heads') }}</h2>
                <button v-if="canManage && editable" type="button" class="btn btn-primary btn-sm" :disabled="!headOptions.length" @click="startHead">{{ $t('fees.structures.addHead') }}</button>
            </div>
            <EmptyState v-if="!structure.heads.length" icon="file" :title="$t('fees.structures.noHeads')" :text="canManage && editable ? $t('fees.structures.noHeadsHelp') : ''" />
            <section v-for="entry in structure.heads" :key="entry.head.id" class="card mb-3" :aria-labelledby="`head-${entry.head.id}`">
                <div class="card-header d-flex align-items-center gap-2">
                    <h3 :id="`head-${entry.head.id}`" class="h6 mb-0 me-auto">
                        {{ entry.head.name }}
                        <span v-if="entry.head.is_optional" class="badge text-bg-light ms-1">{{ $t('fees.heads.optional') }}</span>
                        <span v-if="entry.head.archived" class="badge text-bg-secondary ms-1">{{ $t('fees.archived') }}</span>
                    </h3>
                    <span class="fw-semibold">{{ formatInr(entry.total) }}</span>
                    <button v-if="canManage && editable" type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.structures.removeHead')}: ${entry.head.name}`" :disabled="busy" @click="removeHead(entry)">{{ $t('fees.structures.removeHead') }}</button>
                </div>
                <div class="table-responsive">
                    <table class="table vm-table table-sm align-middle mb-0">
                        <caption class="visually-hidden">{{ entry.head.name }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.structures.installment') }}</th>
                                <th scope="col">{{ $t('fees.structures.period') }}</th>
                                <th scope="col">{{ $t('fees.structures.dueOn') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.structures.amount') }}</th>
                                <th v-if="canManage && editable" scope="col" class="text-end">{{ $t('fees.heads.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="item in entry.items" :key="item.id">
                                <td>{{ item.label }}</td>
                                <td class="text-nowrap">{{ formatDate(item.period_start) }} – {{ formatDate(item.period_end) }}</td>
                                <td>{{ formatDate(item.due_on) }}</td>
                                <td class="text-end">{{ formatInr(item.amount) }}</td>
                                <td v-if="canManage && editable" class="text-end text-nowrap">
                                    <button type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('fees.change')}: ${entry.head.name} ${item.label}`" @click="startItem(entry, item)">{{ $t('fees.change') }}</button>
                                    <button v-if="entry.items.length > 1" type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.structures.removeItem')}: ${entry.head.name} ${item.label}`" :disabled="busy" @click="removeItem(entry, item)">{{ $t('fees.structures.removeItem') }}</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </template>

        <AppDrawer :open="changeForm !== null" :title="$t('fees.structures.changeTitle')" @close="changeForm = null">
            <form v-if="changeForm" id="change-form" novalidate @submit.prevent="saveChange">
                <FormErrors :errors="errors" />
                <TextField v-model="changeForm.name" :label="$t('fees.structures.name')" :error="errors.name" :maxlength="80" required />
                <AppliesToFields v-model="changeForm.applies_to" :classes="meta.classes" :streams="meta.streams" :mediums="meta.mediums" :errors="errors" />
            </form>
            <template #footer>
                <button type="submit" form="change-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="changeForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="headForm !== null" :title="$t('fees.structures.addHead')" @close="headForm = null">
            <form v-if="headForm" id="head-form" novalidate @submit.prevent="addHead">
                <FormErrors :errors="errors" />
                <SelectField v-model="headForm.head" :label="$t('fees.structures.head')" :options="headOptions" :placeholder="$t('fees.choose')" :error="errors.head" required @update:model-value="headChanged" />
                <InrField v-model="headForm.amount" :label="$t('fees.structures.amountYear')" :error="errors.amount" required />
                <SelectField v-model="headForm.schedule" :label="$t('fees.structures.schedule')" :options="scheduleOptions" :error="errors.schedule" required />
                <TextField v-model="headForm.due_day" type="number" :label="$t('fees.structures.dueDay')" :hint="$t('fees.structures.dueDayHint')" :error="errors.due_day" inputmode="numeric" required />
                <p class="small text-body-secondary">{{ $t('fees.structures.splitHelp') }}</p>
            </form>
            <template #footer>
                <button type="submit" form="head-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.structures.addHead') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="headForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppDrawer :open="itemForm !== null" :title="itemForm ? $t('fees.structures.itemTitle', { head: itemForm.head, label: itemForm.savedLabel }) : ''" @close="itemForm = null">
            <form v-if="itemForm" id="item-form" novalidate @submit.prevent="saveItem">
                <FormErrors :errors="errors" />
                <TextField v-model="itemForm.label" :label="$t('fees.structures.installment')" :error="errors.label" :maxlength="40" required />
                <DateField v-model="itemForm.period_start" :label="$t('fees.structures.periodStart')" :min="structure.year.starts_on" :max="structure.year.ends_on" :error="errors.period_start" required />
                <DateField v-model="itemForm.period_end" :label="$t('fees.structures.periodEnd')" :min="structure.year.starts_on" :max="structure.year.ends_on" :error="errors.period_end" required />
                <DateField v-model="itemForm.due_on" :label="$t('fees.structures.dueOn')" :hint="$t('fees.structures.dueOnHint')" :error="errors.due_on" required />
                <InrField v-model="itemForm.amount" :label="$t('fees.structures.amount')" :error="errors.amount" required />
            </form>
            <template #footer>
                <button type="submit" form="item-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="itemForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>

        <AppModal :open="copyForm !== null" :title="copyForm?.revise ? $t('fees.structures.revise') : $t('fees.structures.copy')" @close="copyForm = null">
            <form v-if="copyForm" id="copy-form" novalidate @submit.prevent="saveCopy">
                <p class="small">{{ copyForm.revise ? $t('fees.structures.reviseHelp') : $t('fees.structures.copyHelp') }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-if="!copyForm.revise" v-model="copyForm.academic_year" :label="$t('fees.structures.year')" :options="openYears" :error="errors.academic_year" required />
                <TextField v-model="copyForm.name" :label="$t('fees.structures.newName')" :error="errors.name" :maxlength="80" required />
            </form>
            <template #footer>
                <button type="submit" form="copy-form" class="btn btn-primary" :disabled="busy">{{ copyForm?.revise ? $t('fees.structures.revise') : $t('fees.structures.copy') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="copyForm = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import {
    addStructureHead, archiveFeeStructure, askStructureApproval, copyFeeStructure, fetchFeeStructure, removeStructureHead, removeStructureItem,
    reviseFeeStructure, updateFeeStructure, updateStructureItem,
} from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatDate, formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';
import { appliesToForm, describeAppliesTo, statusBadge } from '../appliesTo';
import AppliesToFields from '../components/AppliesToFields.vue';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Fees → a fee structure (decision 112): each fee head's installments, changed while it is a
 * draft; then the Principal's approval, after which it is final and changes go into a revision.
 */
export default {
    name: 'FeeStructurePage',
    components: { AppDrawer, AppModal, AppliesToFields, DateField, EmptyState, ErrorState, FormErrors, InrField, LoadingState, PageHeader, SelectField, TextField },
    props: { id: { type: String, required: true } },
    data() {
        return { structure: null, meta: null, loading: true, error: null, busy: false, errors: {}, changeForm: null, headForm: null, itemForm: null, copyForm: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.setup.manage');
        },
        editable() {
            return this.structure && this.structure.status === 'draft' && !this.structure.archived && !this.structure.year.closed;
        },
        badge() {
            return statusBadge(this.structure);
        },
        headOptions() {
            const used = new Set(this.structure.heads.map((h) => h.head.id));
            return this.meta.fee_heads.filter((h) => !used.has(h.id)).map((h) => ({ value: h.id, label: `${h.name} (${this.$t(`fees.kinds.${h.kind}`)})` }));
        },
        scheduleOptions() {
            const head = this.meta.fee_heads.find((h) => h.id === this.headForm?.head);
            const schedules = head && head.kind !== 'recurring' ? ['annual'] : this.meta.schedules;
            return schedules.map((s) => ({ value: s, label: this.$t(`fees.structures.schedules.${s}`) }));
        },
        openYears() {
            return this.meta.years.filter((y) => !y.closed).map((y) => ({ value: y.id, label: y.name }));
        },
    },
    watch: {
        id() {
            this.load();
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.show(await fetchFeeStructure(this.id));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        show(answer) {
            this.structure = answer.data;
            this.meta = answer.meta;
        },
        describe(appliesTo) {
            return describeAppliesTo(this.$t, appliesTo);
        },
        async submit(action, message, done) {
            this.busy = true;
            this.errors = {};
            try {
                const answer = await action();
                done(answer);
                notifySuccess(message);
                return answer;
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
                return null;
            } finally {
                this.busy = false;
            }
        },
        async run(action, message) {
            this.busy = true;
            try {
                this.show(await action());
                notifySuccess(message);
            } catch (error) {
                const errors = error.response?.data?.errors;
                notifyError(errors ? Object.values(errors)[0][0] : (errorMessage(error) || this.$t('errors.generic')));
            } finally {
                this.busy = false;
            }
        },
        startChange() {
            this.errors = {};
            this.changeForm = { name: this.structure.name, applies_to: appliesToForm(this.structure.applies_to) };
        },
        saveChange() {
            return this.submit(() => updateFeeStructure(this.id, this.changeForm), this.$t('fees.structures.saved', { name: this.changeForm.name }), (answer) => {
                this.show(answer);
                this.changeForm = null;
            });
        },
        startHead() {
            this.errors = {};
            this.headForm = { head: '', amount: null, schedule: 'terms', due_day: '10' };
        },
        headChanged() {
            if (!this.scheduleOptions.some((o) => o.value === this.headForm.schedule)) this.headForm.schedule = this.scheduleOptions[0].value;
        },
        addHead() {
            const form = this.headForm;
            const name = this.meta.fee_heads.find((h) => h.id === form.head)?.name || '';
            return this.submit(() => addStructureHead(this.id, { head: form.head, amount: form.amount, schedule: form.schedule, due_day: form.due_day === '' ? null : Number(form.due_day) }),
                this.$t('fees.structures.headAdded', { name }), (answer) => {
                    this.show(answer);
                    this.headForm = null;
                });
        },
        startItem(entry, item) {
            this.errors = {};
            this.itemForm = { id: item.id, head: entry.head.name, savedLabel: item.label, label: item.label, period_start: item.period_start, period_end: item.period_end, due_on: item.due_on, amount: item.amount };
        },
        saveItem() {
            const { id, label, period_start: start, period_end: end, due_on: due, amount } = this.itemForm;
            return this.submit(() => updateStructureItem(this.id, id, { label, period_start: start, period_end: end, due_on: due, amount }),
                this.$t('fees.structures.itemSaved', { label }), (answer) => {
                    this.show(answer);
                    this.itemForm = null;
                });
        },
        async removeItem(entry, item) {
            const ok = await confirmAction({ title: this.$t('fees.structures.removeItemTitle', { head: entry.head.name, label: item.label }), message: this.$t('fees.structures.removeItemMessage'), confirmLabel: this.$t('fees.structures.removeItem'), danger: true });
            if (ok) await this.run(() => removeStructureItem(this.id, item.id), this.$t('fees.structures.itemRemoved', { label: item.label }));
        },
        async removeHead(entry) {
            const ok = await confirmAction({ title: this.$t('fees.structures.removeHeadTitle', { name: entry.head.name }), message: this.$t('fees.structures.removeHeadMessage'), confirmLabel: this.$t('fees.structures.removeHead'), danger: true });
            if (ok) await this.run(() => removeStructureHead(this.id, entry.head.id), this.$t('fees.structures.headRemoved', { name: entry.head.name }));
        },
        async askApproval() {
            const ok = await confirmAction({ title: this.$t('fees.structures.askTitle', { name: this.structure.name }), message: this.$t('fees.structures.askMessage'), confirmLabel: this.$t('fees.structures.ask') });
            if (ok) await this.run(() => askStructureApproval(this.id), this.$t('fees.structures.asked', { name: this.structure.name }));
        },
        async archive() {
            const ok = await confirmAction({ title: this.$t('fees.structures.archiveTitle', { name: this.structure.name }), message: this.$t('fees.structures.archiveMessage'), confirmLabel: this.$t('fees.archive') });
            if (ok) await this.run(() => archiveFeeStructure(this.id), this.$t('fees.archivedNamed', { name: this.structure.name }));
        },
        restore() {
            return this.run(() => archiveFeeStructure(this.id, true), this.$t('fees.restoredNamed', { name: this.structure.name }));
        },
        startRevise() {
            this.errors = {};
            this.copyForm = { revise: true, name: this.$t('fees.structures.revisedName', { name: this.structure.name }) };
        },
        startCopy() {
            this.errors = {};
            const next = this.openYears.find((y) => y.value !== this.structure.year.id) || this.openYears[0];
            this.copyForm = { revise: false, academic_year: next?.value || '', name: this.structure.name };
        },
        saveCopy() {
            const form = this.copyForm;
            const action = form.revise ? () => reviseFeeStructure(this.id, form.name) : () => copyFeeStructure(this.id, form.academic_year, form.name);
            return this.submit(action, form.revise ? this.$t('fees.structures.revised', { name: form.name }) : this.$t('fees.structures.copied', { name: form.name }), (answer) => {
                this.copyForm = null;
                if (answer.skipped?.length) notifyError(this.$t('fees.structures.copySkipped', { names: answer.skipped.join(', ') }));
                this.$router.push({ name: 'fee-structure', params: { id: answer.data.id } });
            });
        },
    },
};
</script>
