<template>
    <div>
        <PageHeader :title="$t('fees.lateFees.title')" :subtitle="$t('fees.lateFees.intro')">
            <template v-if="(canManage || canAssess) && meta && !yearClosed" #actions>
                <button v-if="canAssess && rules.some((r) => !r.archived)" type="button" class="btn btn-outline-primary" :disabled="busy" @click="assess">{{ $t('fees.lateFees.assess') }}</button>
                <button v-if="canManage" type="button" class="btn btn-primary" :disabled="!meta.fine_heads.length" @click="startRule(null)">{{ $t('fees.lateFees.add') }}</button>
            </template>
        </PageHeader>

        <LoadingState v-if="loading && !meta" :rows="6" />
        <ErrorState v-else-if="error && !meta" :message="error" @retry="load" />
        <EmptyState v-else-if="!meta.years.length" icon="calendar" :title="$t('fees.structures.noYears')" />
        <template v-else>
            <div class="row g-3 mb-3">
                <div class="col-sm-6 col-lg-4">
                    <SelectField v-model="year" :label="$t('fees.lateFees.year')" :options="yearOptions" @update:model-value="load" />
                </div>
            </div>
            <div v-if="canManage && !meta.fine_heads.length" class="alert alert-warning" role="status">{{ $t('fees.lateFees.noFineHead') }}</div>

            <EmptyState v-if="!rules.length" icon="file" :title="$t('fees.lateFees.empty')" :text="$t('fees.lateFees.emptyHelp')" />
            <div v-else class="card">
                <div class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.lateFees.title') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.lateFees.rule') }}</th>
                                <th scope="col">{{ $t('fees.lateFees.heads') }}</th>
                                <th scope="col">{{ $t('fees.lateFees.examples') }}</th>
                                <th v-if="canManage" scope="col" class="text-end">{{ $t('fees.lateFees.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="rule in rules" :key="rule.id" :class="{ 'text-body-secondary': rule.archived }">
                                <td>
                                    {{ rule.name }}
                                    <span v-if="rule.archived" class="badge text-bg-secondary ms-1">{{ $t('fees.archived') }}</span>
                                    <span class="d-block small text-body-secondary">{{ describe(rule) }}</span>
                                    <span class="d-block small text-body-secondary">{{ $t('fees.lateFees.fineHead') }}: {{ rule.fine_head.name }}</span>
                                </td>
                                <td class="small">{{ rule.heads.length ? rule.heads.map((h) => h.name).join(', ') : $t('fees.lateFees.allHeads') }}</td>
                                <td class="small">
                                    <span v-for="example in rule.examples" :key="example.days" class="d-block text-nowrap">{{ $t('fees.lateFees.example', { days: example.days, amount: formatInr(example.amount) }) }}</span>
                                </td>
                                <td v-if="canManage" class="text-end text-nowrap">
                                    <template v-if="!yearClosed">
                                        <template v-if="!rule.archived">
                                            <button type="button" class="btn btn-outline-primary btn-sm me-1" :aria-label="`${$t('fees.change')}: ${rule.name}`" @click="startRule(rule)">{{ $t('fees.change') }}</button>
                                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.archive')}: ${rule.name}`" :disabled="busy" @click="toggle(rule, false)">{{ $t('fees.archive') }}</button>
                                        </template>
                                        <button v-else type="button" class="btn btn-outline-secondary btn-sm" :aria-label="`${$t('fees.restore')}: ${rule.name}`" :disabled="busy" @click="toggle(rule, true)">{{ $t('fees.restore') }}</button>
                                    </template>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="form?.id ? $t('fees.lateFees.editTitle', { name: form.savedName }) : $t('fees.lateFees.add')" @close="form = null">
            <form v-if="form" id="rule-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.name" :label="$t('fees.lateFees.name')" :error="errors.name" :maxlength="80" required />
                <fieldset class="mb-3">
                    <legend class="form-label fs-6">{{ $t('fees.lateFees.heads') }}</legend>
                    <div v-for="head in meta.heads" :key="head.id" class="form-check">
                        <input :id="`rule-head-${head.id}`" v-model="form.heads" class="form-check-input" type="checkbox" :value="head.id">
                        <label class="form-check-label" :for="`rule-head-${head.id}`">{{ head.name }}</label>
                    </div>
                    <div class="form-text">{{ $t('fees.lateFees.headsHint') }}</div>
                    <div v-if="errors.heads" class="invalid-feedback d-block">{{ errors.heads }}</div>
                </fieldset>
                <SelectField v-model="form.mode" :label="$t('fees.lateFees.mode')" :options="modeOptions" :hint="$t(`fees.lateFees.modeHints.${form.mode}`)" :error="errors.mode" required />
                <InrField v-if="form.mode !== 'slab'" v-model="form.amount" :label="form.mode === 'per_day' ? $t('fees.lateFees.amountPerDay') : $t('fees.lateFees.amount')" :error="errors.amount" required />
                <fieldset v-else class="mb-3">
                    <legend class="form-label fs-6">{{ $t('fees.lateFees.slabs') }}</legend>
                    <div v-for="(slab, index) in form.slabs" :key="index" class="row g-2 align-items-end">
                        <div class="col-5">
                            <TextField v-model="slab.days" type="number" :label="$t('fees.lateFees.slabDays')" :error="errors[`slabs.${index}.days`]" inputmode="numeric" required />
                        </div>
                        <div class="col-5">
                            <InrField v-model="slab.amount" :label="$t('fees.lateFees.slabAmount')" :error="errors[`slabs.${index}.amount`]" required />
                        </div>
                        <div class="col-2 mb-3">
                            <button type="button" class="btn btn-outline-secondary btn-sm" :aria-label="$t('fees.lateFees.removeSlab')" :disabled="form.slabs.length === 1" @click="form.slabs.splice(index, 1)">×</button>
                        </div>
                    </div>
                    <div v-if="errors.slabs" class="invalid-feedback d-block mb-2">{{ errors.slabs }}</div>
                    <button type="button" class="btn btn-outline-primary btn-sm" :disabled="form.slabs.length >= 10" @click="form.slabs.push({ days: '', amount: '' })">{{ $t('fees.lateFees.addSlab') }}</button>
                </fieldset>
                <TextField v-model="form.grace_days" type="number" :label="$t('fees.lateFees.grace')" :hint="$t('fees.lateFees.graceHint')" :error="errors.grace_days" inputmode="numeric" />
                <InrField v-model="form.cap_amount" :label="$t('fees.lateFees.cap')" :hint="$t('fees.lateFees.capHint')" :error="errors.cap_amount" />
                <SelectField v-model="form.fine_head" :label="$t('fees.lateFees.fineHead')" :options="fineOptions" :hint="$t('fees.lateFees.fineHeadHint')" :error="errors.fine_head" required />
            </form>
            <template #footer>
                <button type="submit" form="rule-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { archiveLateFeeRule, assessLateFees, createLateFeeRule, fetchLateFeeRules, updateLateFeeRule } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { confirmAction } from '@/utils/confirm';
import { formatInr } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

function fieldErrors(error, fallback) {
    const errors = error.response?.data?.errors;
    if (errors) return Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]]));
    return { _: errorMessage(error) || fallback };
}

/**
 * Fees → Late fee rules (decision 114): a year's rules for what a late payment costs, each with
 * examples the server works out with the same calculator the student ledger will use.
 */
export default {
    name: 'LateFeeRulesPage',
    components: { AppDrawer, EmptyState, ErrorState, FormErrors, InrField, LoadingState, PageHeader, SelectField, TextField },
    data() {
        return { rules: [], meta: null, year: '', loading: true, error: null, busy: false, errors: {}, form: null };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.setup.manage');
        },
        canAssess() {
            return useSessionStore().can('fees.late_fee.assess');
        },
        yearClosed() {
            return Boolean(this.meta?.years.find((y) => y.id === this.year)?.closed);
        },
        yearOptions() {
            return (this.meta?.years || []).map((y) => ({ value: y.id, label: y.closed ? this.$t('fees.structures.yearClosed', { name: y.name }) : y.name }));
        },
        modeOptions() {
            return ['flat', 'per_day', 'slab'].map((m) => ({ value: m, label: this.$t(`fees.lateFees.modes.${m}`) }));
        },
        fineOptions() {
            return (this.meta?.fine_heads || []).map((h) => ({ value: h.id, label: h.name }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatInr,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                this.show(await fetchLateFeeRules(this.year || null));
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        show(answer) {
            this.rules = answer.data;
            this.meta = answer.meta;
            this.year = answer.meta.year || '';
        },
        async assess() {
            const name = this.meta.years.find((y) => y.id === this.year)?.name;
            const ok = await confirmAction({
                title: this.$t('fees.lateFees.assessTitle', { year: name }), message: this.$t('fees.lateFees.assessMessage'), confirmLabel: this.$t('fees.lateFees.assessConfirm'),
            });
            if (!ok) return;
            this.busy = true;
            try {
                const answer = await assessLateFees(this.year);
                this.show(answer);
                const { raised, changed } = answer.assessed;
                notifySuccess(raised + changed ? this.$t('fees.lateFees.assessed', { raised, changed }) : this.$t('fees.lateFees.assessNone'));
            } catch (error) {
                notifyError(error.response?.data?.errors?.year?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        describe(rule) {
            const parts = [];
            if (rule.mode === 'slab') parts.push(this.$t('fees.lateFees.describe.slab', { count: rule.slabs.length }, rule.slabs.length));
            else parts.push(this.$t(`fees.lateFees.describe.${rule.mode}`, { amount: formatInr(rule.amount) }));
            if (rule.grace_days) parts.push(this.$t('fees.lateFees.describe.grace', { days: rule.grace_days }));
            if (rule.cap_amount !== null) parts.push(this.$t('fees.lateFees.describe.cap', { amount: formatInr(rule.cap_amount) }));
            return parts.join(', ');
        },
        startRule(rule) {
            this.errors = {};
            this.form = rule
                ? {
                    id: rule.id, savedName: rule.name, name: rule.name, heads: rule.heads.map((h) => h.id), mode: rule.mode, amount: rule.amount,
                    slabs: rule.slabs?.length ? rule.slabs.map((s) => ({ days: String(s.days), amount: String(s.amount) })) : [{ days: '', amount: '' }],
                    grace_days: String(rule.grace_days), cap_amount: rule.cap_amount, fine_head: rule.fine_head.id,
                }
                : { id: null, name: '', heads: [], mode: 'flat', amount: null, slabs: [{ days: '', amount: '' }], grace_days: '0', cap_amount: null, fine_head: this.meta.fine_heads[0]?.id || '' };
        },
        async save() {
            const form = this.form;
            const body = {
                name: form.name, heads: form.heads, mode: form.mode,
                amount: form.mode === 'slab' ? null : form.amount || null,
                slabs: form.mode === 'slab' ? form.slabs.map((s) => ({ days: s.days === '' ? null : Number(s.days), amount: s.amount || null })) : null,
                grace_days: form.grace_days === '' ? null : Number(form.grace_days), cap_amount: form.cap_amount || null, fine_head: form.fine_head,
            };
            if (!form.id) body.academic_year = this.year;
            this.busy = true;
            this.errors = {};
            try {
                this.show(await (form.id ? updateLateFeeRule(form.id, body) : createLateFeeRule(body)));
                this.form = null;
                notifySuccess(this.$t('fees.lateFees.saved', { name: form.name }));
            } catch (error) {
                this.errors = fieldErrors(error, this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        async toggle(rule, restore) {
            this.busy = true;
            try {
                this.show(await archiveLateFeeRule(rule.id, restore));
                notifySuccess(this.$t(restore ? 'fees.restoredNamed' : 'fees.archivedNamed', { name: rule.name }));
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
