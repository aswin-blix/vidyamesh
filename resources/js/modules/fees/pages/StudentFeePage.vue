<template>
    <div>
        <PageHeader :title="fee ? fee.student.name : $t('fees.students.one')" :subtitle="fee ? $t('fees.students.subtitle', { section: fee.section, year: fee.year.name, admissionNo: fee.student.admission_no }) : ''">
            <template #actions>
                <RouterLink :to="{ name: 'student-fees', query: fee ? { year: fee.year.id } : {} }" class="btn btn-outline-secondary">{{ $t('fees.students.back') }}</RouterLink>
            </template>
        </PageHeader>

        <LoadingState v-if="loading" :rows="8" />
        <ErrorState v-else-if="error" :message="error" @retry="load" />
        <template v-else-if="fee">
            <div class="row g-3 mb-3">
                <div class="col-sm-6 col-lg-3"><StatCard :label="$t('fees.students.total')" :value="formatInr(fee.total)" /></div>
                <div class="col-sm-6 col-lg-3"><StatCard :label="$t('fees.students.joined')" :value="formatDate(fee.joined_on)" /></div>
                <div class="col-sm-6 col-lg-3"><StatCard :label="$t('fees.students.admission')" :value="fee.is_new ? $t('fees.students.new') : $t('fees.students.continuing')" /></div>
                <div class="col-sm-6 col-lg-3">
                    <StatCard :label="$t('fees.students.rte')" :value="fee.is_rte ? $t('fees.students.yes') : $t('fees.students.no')" />
                </div>
            </div>
            <p v-if="fee.left_on" class="alert alert-secondary">{{ $t('fees.students.leftHelp', { date: formatDate(fee.left_on) }) }}</p>

            <div class="card mb-3">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.plans') }}</h2></div>
                <EmptyState v-if="!fee.plans.length" :title="$t('fees.students.noPlans')" :text="$t('fees.students.noPlansHelp')" />
                <ul v-else class="list-group list-group-flush">
                    <li v-for="plan in fee.plans" :key="plan.id" class="list-group-item" :class="{ 'text-body-secondary': plan.void }">
                        <RouterLink :to="{ name: 'fee-structure', params: { id: plan.structure.id } }">{{ plan.structure.name }}</RouterLink>
                        <span class="d-block small">{{ planText(plan) }}</span>
                    </li>
                </ul>
            </div>

            <div v-if="fee.options.length" class="card mb-3">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.options') }}</h2></div>
                <ul class="list-group list-group-flush">
                    <li v-for="option in fee.options" :key="option.head.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <span class="flex-grow-1">
                            {{ option.head.name }}
                            <span class="d-block small text-body-secondary">{{ optionText(option) }}</span>
                        </span>
                        <button v-if="canManage && !fee.year.closed" type="button" class="btn btn-sm btn-outline-primary" @click="startOption(option)">
                            {{ option.taken ? $t('fees.students.changeOption') : $t('fees.students.take') }}
                        </button>
                    </li>
                </ul>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="h6 mb-0">{{ $t('fees.students.installments') }}</h2></div>
                <EmptyState v-if="!fee.lines.length" :title="$t('fees.students.noLines')" />
                <div v-else class="table-responsive">
                    <table class="table vm-table align-middle mb-0">
                        <caption class="visually-hidden">{{ $t('fees.students.installments') }}</caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ $t('fees.structures.dueOn') }}</th>
                                <th scope="col">{{ $t('fees.structures.head') }}</th>
                                <th scope="col">{{ $t('fees.structures.period') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.inStructure') }}</th>
                                <th scope="col" class="text-end">{{ $t('fees.students.charged') }}</th>
                                <th scope="col">{{ $t('fees.students.note') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in fee.lines" :key="`${line.plan}-${line.id}`" :class="{ 'text-body-secondary': line.charged === '0.00' }">
                                <td class="text-nowrap">{{ formatDate(line.due_on) }}</td>
                                <td>{{ line.head.name }} <span class="d-block small text-body-secondary">{{ line.label }}</span></td>
                                <td class="small text-nowrap">{{ formatDate(line.period_start) }} – {{ formatDate(line.period_end) }}</td>
                                <td class="text-end text-nowrap">{{ formatInr(line.amount) }}</td>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(line.charged) }}</td>
                                <td class="small">{{ lineNote(line) }}</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row" colspan="4">{{ $t('fees.students.total') }}</th>
                                <td class="text-end text-nowrap fw-semibold">{{ formatInr(fee.total) }}</td>
                                <td />
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="card-footer small text-body-secondary mb-0">{{ $t('fees.students.demandsLater') }}</p>
            </div>
        </template>

        <AppDrawer :open="form !== null" :title="form ? $t('fees.students.optionTitle', { head: form.name }) : ''" @close="form = null">
            <form v-if="form" id="option-form" novalidate @submit.prevent="saveOption">
                <FormErrors :errors="errors" />
                <p class="small text-body-secondary">{{ $t('fees.students.optionHelp') }}</p>
                <DateField v-model="form.starts_on" :label="$t('fees.students.optionFrom')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.starts_on" required />
                <DateField v-model="form.ends_on" :label="$t('fees.students.optionUntil')" :hint="$t('fees.students.optionUntilHint')" :min="fee.year.starts_on" :max="fee.year.ends_on" :error="errors.ends_on" />
            </form>
            <template #footer>
                <button type="submit" form="option-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.save') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppDrawer>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStudentFee, saveFeeOption } from '@/api/fees';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import AppDrawer from '@/components/layout/AppDrawer.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import StatCard from '@/components/layout/StatCard.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatInr } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

/**
 * Fees → Students' fees → one student (decision 113): the fee structures that apply to them and
 * from when, each installment with what they are charged and why, and the optional fee heads
 * they take.
 */
export default {
    name: 'StudentFeePage',
    components: { AppDrawer, DateField, EmptyState, ErrorState, FormErrors, LoadingState, PageHeader, StatCard },
    props: { id: { type: String, required: true } },
    data() {
        return { fee: null, loading: true, error: null, form: null, errors: {}, busy: false };
    },
    computed: {
        canManage() {
            return useSessionStore().can('fees.plan.manage');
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
                this.fee = (await fetchStudentFee(this.id)).data;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        planText(plan) {
            if (plan.void) return this.$t('fees.students.planVoid');
            const from = plan.basis === 'joined' ? this.$t('fees.students.planJoined', { date: formatDate(plan.starts_on) }) : this.$t('fees.students.planMoved', { date: formatDate(plan.starts_on) });
            return plan.ends_on ? `${from} ${this.$t('fees.students.planUntil', { date: formatDate(plan.ends_on) })}` : from;
        },
        optionText(option) {
            if (!option.taken) return this.$t('fees.students.notTaken');
            const from = this.$t('fees.students.takenFrom', { date: formatDate(option.starts_on) });
            return option.ends_on ? `${from} ${this.$t('fees.students.planUntil', { date: formatDate(option.ends_on) })}` : from;
        },
        lineNote(line) {
            if (line.reason === 'pro_rata') return this.$t('fees.students.reasons.pro_rata', { charged: line.months[0], all: line.months[1] });
            if (line.reason === 'charged') return '';
            return this.$t(`fees.students.reasons.${line.reason}`);
        },
        startOption(option) {
            this.errors = {};
            this.form = { head: option.head.id, name: option.head.name, starts_on: option.starts_on || this.fee.joined_on, ends_on: option.ends_on };
        },
        async saveOption() {
            this.busy = true;
            this.errors = {};
            try {
                this.fee = (await saveFeeOption(this.id, { head: this.form.head, starts_on: this.form.starts_on, ends_on: this.form.ends_on || null })).data;
                notifySuccess(this.$t('fees.students.optionSaved', { head: this.form.name }));
                this.form = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
