<template>
    <div>
        <PageHeader :title="$t('fees.receipts.title')" :subtitle="all ? $t('fees.receipts.intro') : $t('fees.receipts.introOwn')" />

        <DataTable :columns="columns" :rows="receipts" :total="receipts.length" :per-page="1000" :loading="loading" :error="error" :caption="$t('fees.receipts.title')" label-key="receipt_no" @retry="load">
            <template #filters>
                <DateField v-model="from" :label="$t('fees.receipts.from')" @update:model-value="load" />
                <DateField v-model="to" :label="$t('fees.receipts.to')" @update:model-value="load" />
            </template>
            <template #cell-receipt_no="{ row }">
                <span class="font-monospace">{{ row.receipt_no }}</span>
                <span v-if="row.status === 'cancelled'" class="badge text-bg-danger ms-1">{{ $t('fees.receipts.cancelled') }}</span>
            </template>
            <template #cell-students="{ row }">
                {{ row.students.join(', ') }}
                <span class="d-block small text-body-secondary">{{ row.student.admission_no }}</span>
            </template>
            <template #cell-mode="{ row }">
                {{ $t(`fees.students.paymentModes.${row.mode}`) }}<span v-if="row.reference" class="font-monospace small ms-1">{{ row.reference }}</span>
            </template>
            <template #cell-pdf="{ row }">
                <a :href="receiptPdfUrl(row.id)" target="_blank" rel="noopener" :aria-label="$t('fees.receipts.pdfOf', { number: row.receipt_no })">{{ $t('fees.receipts.pdf') }}</a>
            </template>
            <template #empty>
                <EmptyState icon="file" :title="$t('fees.receipts.empty')" :text="$t('fees.receipts.emptyHelp')" />
            </template>
        </DataTable>
        <p v-if="receipts.length" class="small text-body-secondary mt-2">{{ $t('fees.receipts.total', { count: receipts.length, amount: formatInr(total) }, receipts.length) }}</p>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchReceipts, receiptPdfUrl } from '@/api/fees';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate, formatInr, todayIso } from '@/utils/format';

/**
 * Fees → Receipts (decision 120): the receipts issued between two days, each with its PDF. A
 * person who only takes fees sees those of their own counter sessions.
 */
export default {
    name: 'ReceiptsPage',
    components: { DataTable, DateField, EmptyState, PageHeader },
    data() {
        return { receipts: [], all: true, from: todayIso(), to: todayIso(), loading: true, error: null };
    },
    computed: {
        columns() {
            return [
                { key: 'receipt_no', label: this.$t('fees.receipts.number'), required: true },
                { key: 'received_on', label: this.$t('fees.receipts.date'), format: (v) => formatDate(v) },
                { key: 'students', label: this.$t('fees.receipts.students') },
                { key: 'entity', label: this.$t('fees.receipts.entity') },
                { key: 'mode', label: this.$t('fees.receipts.mode') },
                { key: 'collected_by', label: this.$t('fees.receipts.collectedBy') },
                { key: 'amount', label: this.$t('fees.receipts.amount'), align: 'end', format: (v) => formatInr(v) },
                { key: 'pdf', label: this.$t('fees.receipts.pdf'), required: true },
            ];
        },
        total() {
            const paise = this.receipts.filter((r) => r.status === 'issued').reduce((sum, r) => sum + BigInt(r.amount.replace('.', '')), 0n);
            const text = paise.toString().padStart(3, '0');
            return `${text.slice(0, -2)}.${text.slice(-2)}`;
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatInr,
        receiptPdfUrl,
        async load() {
            if (!this.from || !this.to) return;
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchReceipts(this.from, this.to);
                this.receipts = answer.data;
                this.all = answer.meta.all;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
    },
};
</script>
