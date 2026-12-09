<template>
    <div>
        <PageHeader :title="$t('fees.closing.title')" :subtitle="all ? $t('fees.closing.intro') : $t('fees.closing.introOwn')" />

        <section v-if="all && !loading && !error" class="card mb-3" :aria-labelledby="'in-hand-title'">
            <div class="card-body">
                <h2 id="in-hand-title" class="h6">{{ $t('fees.closing.inHandTitle') }}</h2>
                <p class="small text-body-secondary">{{ $t('fees.closing.inHandHelp') }}</p>
                <p v-if="!inHand.length" class="small mb-0">{{ $t('fees.closing.noneInHand') }}</p>
                <ul v-else class="list-group">
                    <li v-for="row in inHand" :key="row.entity.id" class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <span class="me-auto">{{ row.entity.name }}</span>
                        <strong :data-test="`in-hand-${row.entity.id}`">{{ formatInr(row.amount) }}</strong>
                        <button v-if="canDeposit && Number(row.amount) > 0" type="button" class="btn btn-primary btn-sm" :aria-label="$t('fees.closing.depositOf', { name: row.entity.name })" @click="startDeposit(row)">
                            {{ $t('fees.closing.deposit') }}
                        </button>
                    </li>
                </ul>
            </div>
        </section>

        <DataTable
            :columns="columns"
            :rows="sessions"
            :total="sessions.length"
            :per-page="500"
            :loading="loading"
            :error="error"
            :caption="$t('fees.closing.sessionsTitle')"
            label-key="cashier"
            @retry="load"
        >
            <template #filters>
                <SelectField v-model="status" :label="$t('fees.closing.show')" :options="statusOptions" @update:model-value="load" />
                <template v-if="status === 'closed'">
                    <DateField v-model="from" :label="$t('fees.receipts.from')" @update:model-value="load" />
                    <DateField v-model="to" :label="$t('fees.receipts.to')" @update:model-value="load" />
                </template>
            </template>
            <template #cell-cashier="{ row }">
                {{ row.cashier }}
                <span class="d-block small text-body-secondary">{{ formatDateTime(row.opened_at) }}{{ row.closed_at ? ` – ${formatDateTime(row.closed_at)}` : '' }}</span>
            </template>
            <template #cell-totals="{ row }">
                <span v-for="(t, mode) in row.totals" :key="mode" class="d-block small">{{ $t(`fees.students.paymentModes.${mode}`) }} ({{ t.count }}) {{ formatInr(t.amount) }}</span>
            </template>
            <template #cell-difference="{ row }">
                <template v-if="row.difference !== null">
                    <span :class="row.difference === '0.00' ? 'text-success' : 'text-danger fw-semibold'">{{ formatInr(row.difference) }}</span>
                    <span v-if="row.difference_reason" class="d-block small text-body-secondary">{{ row.difference_reason }}</span>
                </template>
            </template>
            <template #empty>
                <EmptyState icon="wallet" :title="$t('fees.closing.empty')" :text="$t('fees.closing.emptyHelp')" />
            </template>
        </DataTable>

        <section v-if="all && !loading && !error" class="mt-4" :aria-labelledby="'deposits-title'">
            <h2 id="deposits-title" class="h6">{{ $t('fees.closing.depositsTitle') }}</h2>
            <p v-if="!deposits.length" class="small text-body-secondary">{{ $t('fees.closing.noDeposits') }}</p>
            <div v-else class="table-responsive">
                <table class="table table-sm align-middle">
                    <caption class="visually-hidden">{{ $t('fees.closing.depositsTitle') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('fees.closing.depositDate') }}</th>
                            <th scope="col">{{ $t('fees.closing.paidTo') }}</th>
                            <th scope="col">{{ $t('fees.closing.bankAccount') }}</th>
                            <th scope="col">{{ $t('fees.closing.slipNo') }}</th>
                            <th scope="col">{{ $t('fees.closing.depositedBy') }}</th>
                            <th scope="col" class="text-end">{{ $t('fees.receipts.amount') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="d in deposits" :key="d.id">
                            <td>{{ formatDate(d.deposited_on) }}</td>
                            <td>{{ d.entity.name }}</td>
                            <td>{{ d.bank_account }}</td>
                            <td>
                                <span class="font-monospace">{{ d.slip_no }}</span>
                                <button v-if="d.slip_file" type="button" class="btn btn-link btn-sm p-0 ms-2" @click="openSlip(d)">{{ $t('fees.closing.openSlip') }}</button>
                                <span v-if="d.remarks" class="d-block small text-body-secondary">{{ d.remarks }}</span>
                            </td>
                            <td>{{ d.deposited_by }}</td>
                            <td class="text-end">{{ formatInr(d.amount) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <AppModal :open="depositing !== null" :title="$t('fees.closing.depositTitle')" @close="depositing = null">
            <form v-if="depositing" id="cash-deposit-form" novalidate @submit.prevent="deposit">
                <p class="small">{{ $t('fees.closing.depositHelp', { name: depositing.entity.name, amount: formatInr(depositing.amount) }) }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="form.bank_account" :label="$t('fees.closing.bankAccount')" :options="bankOptions" :placeholder="$t('fees.cheques.chooseBank')" :error="errors.bank_account" required />
                <DateField v-model="form.date" :label="$t('fees.closing.depositDate')" :max="today" :error="errors.date" required />
                <InrField v-model="form.amount" :label="$t('fees.closing.amountDeposited')" :error="errors.amount" required />
                <TextField v-model="form.slip_no" :label="$t('fees.closing.slipNo')" :hint="$t('fees.closing.slipNoHint')" :error="errors.slip_no" :maxlength="40" required />
                <FileUploader v-model="form.files" :label="$t('fees.closing.slipPhoto')" accept=".pdf,.jpg,.jpeg,.png,.webp" :max-bytes="5 * 1024 * 1024" :error="errors.slip" />
                <TextField v-model="form.remarks" :label="$t('fees.closing.remarks')" :error="errors.remarks" :maxlength="500" />
            </form>
            <template #footer>
                <button type="submit" form="cash-deposit-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.closing.depositSave') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="depositing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchClosing, recordCashDeposit } from '@/api/fees';
import { fileDownloadUrl, uploadFile } from '@/api/files';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import FileUploader from '@/components/form/FileUploader.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate, formatDateTime, formatInr, todayIso } from '@/utils/format';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * Fees → Day-end closing (decision 123): counter sessions still open and those closed between two
 * days, with the cash each should have held, the cash counted and the reason for a difference.
 * The Accountant sees the cash each legal entity has in hand and records what was taken to the
 * bank, with the bank's slip. A person who only takes fees sees their own sessions.
 */
export default {
    name: 'ClosingPage',
    components: { AppModal, DataTable, DateField, EmptyState, FileUploader, FormErrors, InrField, PageHeader, SelectField, TextField },
    data() {
        const today = todayIso();
        return {
            sessions: [], inHand: [], deposits: [], all: false, canDeposit: false, today,
            status: 'closed', from: today, to: today, loading: true, error: null, busy: false,
            depositing: null, form: {}, errors: {},
        };
    },
    computed: {
        columns() {
            return [
                { key: 'cashier', label: this.$t('fees.closing.cashier'), required: true },
                { key: 'opening_cash', label: this.$t('fees.counter.openingCash'), align: 'end', format: (v) => formatInr(v) },
                { key: 'totals', label: this.$t('fees.closing.taken') },
                { key: 'expected_cash', label: this.$t('fees.closing.expected'), align: 'end', format: (v) => formatInr(v) },
                { key: 'counted_cash', label: this.$t('fees.closing.counted'), align: 'end', format: (v) => (v === null ? '' : formatInr(v)) },
                { key: 'difference', label: this.$t('fees.closing.difference'), align: 'end' },
            ];
        },
        statusOptions() {
            return ['closed', 'open'].map((s) => ({ value: s, label: this.$t(`fees.closing.shown.${s}`) }));
        },
        bankOptions() {
            return (this.depositing?.bank_accounts ?? []).map((b) => ({ value: b.id, label: b.label }));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatDateTime,
        formatInr,
        async load() {
            if (this.status === 'closed' && (!this.from || !this.to)) return;
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchClosing(this.status === 'open' ? { status: 'open' } : { status: 'closed', from: this.from, to: this.to });
                this.sessions = answer.data;
                this.all = answer.meta.all;
                this.canDeposit = answer.meta.deposit;
                this.today = answer.meta.today;
                this.inHand = answer.meta.in_hand ?? [];
                this.deposits = answer.meta.deposits ?? [];
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startDeposit(row) {
            this.errors = {};
            this.depositing = row;
            this.form = { bank_account: row.bank_accounts.length === 1 ? row.bank_accounts[0].id : '', date: this.today, amount: row.amount, slip_no: '', files: [], remarks: '' };
        },
        async deposit() {
            this.busy = true;
            this.errors = {};
            try {
                const slip = this.form.files.length ? (await uploadFile('fees.deposit_slip', this.form.files[0])).id : null;
                await recordCashDeposit({
                    bank_account: this.form.bank_account, date: this.form.date, amount: this.form.amount, slip_no: this.form.slip_no, slip, remarks: this.form.remarks || null,
                });
                notifySuccess(this.$t('fees.closing.deposited', { amount: formatInr(this.form.amount) }));
                this.depositing = null;
                await this.load();
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
        async openSlip(deposit) {
            try {
                window.open(await fileDownloadUrl(deposit.slip_file), '_blank', 'noopener');
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            }
        },
    },
};
</script>
