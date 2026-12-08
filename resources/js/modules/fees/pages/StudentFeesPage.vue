<template>
    <div>
        <PageHeader :title="$t('fees.students.title')" :subtitle="$t('fees.students.intro')" />

        <LoadingState v-if="loading && !meta" :rows="6" />
        <ErrorState v-else-if="error && !meta" :message="error" @retry="load" />
        <EmptyState v-else-if="!years.length" icon="calendar" :title="$t('fees.structures.noYears')" />
        <DataTable
            v-else
            :columns="columns"
            :rows="rows"
            :total="rows.length"
            :page="1"
            :per-page="200"
            :loading="loading"
            :error="error"
            :caption="$t('fees.students.title')"
            storage-key="fees.students"
            @retry="load"
        >
            <template #filters>
                <SelectField v-model="year" :label="$t('fees.structures.year')" :options="yearOptions" @update:model-value="section = ''; load()" />
                <SelectField v-model="section" :label="$t('fees.students.section')" :options="sectionOptions" :placeholder="$t('fees.choose')" @update:model-value="load" />
            </template>
            <template #empty>
                <EmptyState :title="section ? $t('fees.students.empty') : $t('fees.students.chooseSection')" />
            </template>
            <template #cell-roll_no="{ value }">{{ value ?? '—' }}</template>
            <template #cell-student="{ row }">
                <RouterLink :to="{ name: 'student-fee', params: { id: row.id } }">{{ row.student.name }}</RouterLink>
                <span class="d-block small text-body-secondary">{{ row.student.admission_no }}</span>
            </template>
            <template #cell-structures="{ row }">
                <span v-if="row.structures.length" class="small">{{ row.structures.join(', ') }}</span>
                <span v-else class="small text-warning-emphasis">{{ $t('fees.students.noStructure') }}</span>
            </template>
            <template #cell-status="{ row }">
                <span v-if="row.left_on" class="badge text-bg-secondary">{{ $t('fees.students.leftOn', { date: formatDate(row.left_on) }) }}</span>
            </template>
            <template #cell-concession="{ value }">{{ value === '0.00' ? '—' : formatInr(value) }}</template>
            <template #cell-total="{ value }">{{ formatInr(value) }}</template>
            <template #cell-outstanding="{ value }">{{ formatInr(value) }}</template>
            <template #cell-arrears="{ value }"><span :class="{ 'text-danger': value !== '0.00' }">{{ value === '0.00' ? '—' : formatInr(value) }}</span></template>
        </DataTable>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStudentFees } from '@/api/fees';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import ErrorState from '@/components/feedback/ErrorState.vue';
import LoadingState from '@/components/feedback/LoadingState.vue';
import SelectField from '@/components/form/SelectField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate, formatInr } from '@/utils/format';

/**
 * Fees → Students' fees (decision 113): a section's students, the fee structures that apply to
 * each, and what each pays in the year after pro-rata and optional fees.
 */
export default {
    name: 'StudentFeesPage',
    components: { DataTable, EmptyState, ErrorState, LoadingState, PageHeader, SelectField },
    data() {
        return { rows: [], meta: null, year: '', section: '', loading: true, error: null };
    },
    computed: {
        years() {
            return this.meta?.years || [];
        },
        yearOptions() {
            return this.years.map((y) => ({ value: y.id, label: y.closed ? this.$t('fees.structures.yearClosed', { name: y.name }) : y.name }));
        },
        sectionOptions() {
            return (this.meta?.sections || []).map((s) => ({ value: s.id, label: s.label }));
        },
        columns() {
            return [
                { key: 'roll_no', label: this.$t('fees.students.roll') },
                { key: 'student', label: this.$t('fees.students.student'), required: true },
                { key: 'structures', label: this.$t('fees.students.structures') },
                { key: 'status', label: this.$t('fees.students.status') },
                { key: 'concession', label: this.$t('fees.students.concessionTotal'), align: 'end' },
                { key: 'total', label: this.$t('fees.students.total'), align: 'end', required: true },
                { key: 'outstanding', label: this.$t('fees.students.outstanding'), align: 'end' },
                { key: 'arrears', label: this.$t('fees.students.arrears'), align: 'end' },
            ];
        },
    },
    created() {
        this.year = this.$route.query.year || '';
        this.section = this.$route.query.section || '';
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        async load() {
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchStudentFees(this.year || null, this.section || null);
                this.rows = answer.data;
                this.meta = answer.meta;
                this.year = answer.meta.year || '';
                this.section = answer.meta.section || '';
                const query = { ...(this.year ? { year: this.year } : {}), ...(this.section ? { section: this.section } : {}) };
                if (this.$route.query.year !== query.year || this.$route.query.section !== query.section) this.$router.replace({ query });
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
