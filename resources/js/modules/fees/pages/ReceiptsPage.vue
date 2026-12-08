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
                <span v-else-if="row.cancellation?.status === 'waiting'" class="badge text-bg-warning ms-1">{{ $t('fees.receipts.cancelWaiting') }}</span>
            </template>
            <template #cell-students="{ row }">
                {{ row.students.join(', ') }}
                <span class="d-block small text-body-secondary">{{ row.student.admission_no }}</span>
            </template>
            <template #cell-mode="{ row }">
                {{ $t(`fees.students.paymentModes.${row.mode}`) }}<span v-if="row.reference" class="font-monospace small ms-1">{{ row.reference }}</span>
            </template>
            <template #cell-pdf="{ row }">
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a :href="receiptPdfUrl(row.id)" target="_blank" rel="noopener" :aria-label="$t('fees.receipts.pdfOf', { number: row.receipt_no })">{{ $t('fees.receipts.pdf') }}</a>
                    <template v-if="row.status === 'issued'">
                        <button type="button" class="btn btn-outline-secondary btn-sm" :disabled="busy" :aria-label="$t('fees.receipts.sendOf', { number: row.receipt_no })" @click="send(row)">{{ $t('fees.receipts.send') }}</button>
                        <button v-if="canCancel && row.cancellation?.status !== 'waiting'" type="button" class="btn btn-outline-danger btn-sm" :aria-label="$t('fees.receipts.cancelOf', { number: row.receipt_no })" @click="startCancel(row)">{{ $t('fees.receipts.cancel') }}</button>
                    </template>
                </div>
            </template>
            <template #empty>
                <EmptyState icon="file" :title="$t('fees.receipts.empty')" :text="$t('fees.receipts.emptyHelp')" />
            </template>
        </DataTable>
        <AppModal :open="cancelling !== null" :title="cancelling ? $t('fees.receipts.cancelTitle', { number: cancelling.receipt_no }) : ''" @close="cancelling = null">
            <form v-if="cancelling" id="cancel-form" novalidate @submit.prevent="cancel">
                <p class="small">{{ $t('fees.receipts.cancelHelp', { amount: formatInr(cancelling.amount), students: cancelling.students.join(', ') }) }}</p>
                <FormErrors :errors="errors" />
                <TextField v-model="reason" :label="$t('fees.receipts.reason')" :error="errors.reason" :maxlength="300" required />
            </form>
            <template #footer>
                <button type="submit" form="cancel-form" class="btn btn-danger" :disabled="busy">{{ $t('fees.receipts.askCancel') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="cancelling = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
        <p v-if="receipts.length" class="small text-body-secondary mt-2">{{ $t('fees.receipts.total', { count: receipts.length, amount: formatInr(total) }, receipts.length) }}</p>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { cancelReceipt, fetchReceipts, receiptPdfUrl, sendReceipt } from '@/api/fees';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { useSessionStore } from '@/stores/session';
import { formatDate, formatInr, todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Fees → Receipts (decision 120): the receipts issued between two days, each with its PDF. A
 * person who only takes fees sees those of their own counter sessions.
 */
export default {
    name: 'ReceiptsPage',
    components: { AppModal, DataTable, DateField, EmptyState, FormErrors, PageHeader, TextField },
    data() {
        return { receipts: [], all: true, from: todayIso(), to: todayIso(), loading: true, error: null, busy: false, cancelling: null, reason: '', errors: {} };
    },
    computed: {
        canCancel() {
            return useSessionStore().can('fees.receipt.cancel');
        },
        columns() {
            return [
                { key: 'receipt_no', label: this.$t('fees.receipts.number'), required: true },
                { key: 'received_on', label: this.$t('fees.receipts.date'), format: (v) => formatDate(v) },
                { key: 'students', label: this.$t('fees.receipts.students') },
                { key: 'entity', label: this.$t('fees.receipts.entity') },
                { key: 'mode', label: this.$t('fees.receipts.mode') },
                { key: 'collected_by', label: this.$t('fees.receipts.collectedBy') },
                { key: 'amount', label: this.$t('fees.receipts.amount'), align: 'end', format: (v) => formatInr(v) },
                { key: 'pdf', label: this.$t('fees.receipts.actions'), required: true },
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
        async send(row) {
            this.busy = true;
            try {
                const { data } = await sendReceipt(row.id);
                notifySuccess(this.$t('fees.receipts.sent', { number: row.receipt_no, count: data.sent_to }, data.sent_to));
            } catch (error) {
                notifyError(error.response?.data?.errors?.receipt?.[0] || errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startCancel(row) {
            this.errors = {};
            this.reason = '';
            this.cancelling = row;
        },
        async cancel() {
            this.busy = true;
            this.errors = {};
            try {
                const { data } = await cancelReceipt(this.cancelling.id, this.reason);
                this.receipts = this.receipts.map((r) => (r.id === data.id ? { ...data, collected_by: r.collected_by } : r));
                notifySuccess(this.$t('fees.receipts.cancelAsked', { number: data.receipt_no }));
                this.cancelling = null;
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
