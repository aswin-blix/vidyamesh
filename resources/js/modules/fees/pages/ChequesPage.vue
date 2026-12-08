<template>
    <div>
        <PageHeader :title="$t('fees.cheques.title')" :subtitle="all ? $t('fees.cheques.intro') : $t('fees.cheques.introOwn')" />

        <DataTable
            :columns="columns"
            :rows="cheques"
            :total="cheques.length"
            :per-page="1000"
            :loading="loading"
            :error="error"
            :caption="$t('fees.cheques.title')"
            label-key="number"
            :selectable="manage && status === 'open'"
            @retry="load"
        >
            <template #filters>
                <SelectField v-model="status" :label="$t('fees.cheques.show')" :options="statusOptions" @update:model-value="load" />
                <template v-if="status !== 'open'">
                    <DateField v-model="from" :label="$t('fees.receipts.from')" @update:model-value="load" />
                    <DateField v-model="to" :label="$t('fees.receipts.to')" @update:model-value="load" />
                </template>
            </template>
            <template #bulk-actions="{ selected, clear }">
                <button type="button" class="btn btn-primary btn-sm" @click="startDeposit(selected, clear)">{{ $t('fees.cheques.deposit') }}</button>
            </template>
            <template #cell-number="{ row }">
                <span class="font-monospace">{{ row.number }}</span>
                <span class="d-block small text-body-secondary">{{ row.bank_name || '' }}{{ row.mode === 'dd' ? ` · ${$t('fees.students.paymentModes.dd')}` : '' }}</span>
            </template>
            <template #cell-cheque_date="{ row }">
                {{ formatDate(row.cheque_date) }}
                <span v-if="row.status === 'received' && row.cheque_date > today" class="badge text-bg-info ms-1">{{ $t('fees.cheques.postDated') }}</span>
            </template>
            <template #cell-student="{ row }">
                {{ row.student.name }}
                <span class="d-block small text-body-secondary">{{ row.student.admission_no }}{{ row.receipt ? ` · ${row.receipt.number}` : '' }}</span>
            </template>
            <template #cell-status="{ row }">
                <span class="badge" :class="badges[row.status]">{{ $t(`fees.cheques.statuses.${row.status}`) }}</span>
                <span v-if="row.status === 'deposited'" class="d-block small text-body-secondary">{{ $t('fees.cheques.depositedOn', { date: formatDate(row.deposited_on), bank: row.deposited_into }) }}</span>
                <span v-else-if="row.status === 'cleared'" class="d-block small text-body-secondary">{{ $t('fees.cheques.clearedOn', { date: formatDate(row.cleared_on) }) }}</span>
                <span v-else-if="row.status === 'bounced'" class="d-block small text-body-secondary">
                    {{ $t('fees.cheques.bouncedOn', { date: formatDate(row.bounced_on), reason: row.bounce_reason }) }}
                    <template v-if="row.bounce_charge">{{ $t('fees.cheques.chargedOf', { amount: formatInr(row.bounce_charge) }) }}</template>
                </span>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="manage && row.status === 'deposited'" class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-success btn-sm" :aria-label="$t('fees.cheques.clearOf', { number: row.number })" @click="startSettle(row, 'clear')">{{ $t('fees.cheques.clear') }}</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" :aria-label="$t('fees.cheques.bounceOf', { number: row.number })" @click="startSettle(row, 'bounce')">{{ $t('fees.cheques.bounce') }}</button>
                </div>
            </template>
            <template #empty>
                <EmptyState icon="wallet" :title="$t('fees.cheques.empty')" :text="$t('fees.cheques.emptyHelp')" />
            </template>
        </DataTable>
        <p v-if="cheques.length" class="small text-body-secondary mt-2">{{ $t('fees.cheques.total', { count: cheques.length, amount: formatInr(total) }, cheques.length) }}</p>

        <AppModal :open="depositing !== null" :title="$t('fees.cheques.depositTitle')" @close="depositing = null">
            <form v-if="depositing" id="deposit-form" novalidate @submit.prevent="deposit">
                <p class="small">{{ $t('fees.cheques.depositHelp', { count: depositing.length, amount: formatInr(sum(depositing)) }, depositing.length) }}</p>
                <FormErrors :errors="errors" />
                <SelectField v-model="form.bank_account" :label="$t('fees.cheques.bankAccount')" :options="bankOptions" :placeholder="$t('fees.cheques.chooseBank')" :error="errors.bank_account" required />
                <DateField v-model="form.date" :label="$t('fees.cheques.depositDate')" :max="today" :error="errors.date" required />
            </form>
            <template #footer>
                <button type="submit" form="deposit-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.cheques.deposit') }}</button>
                <button type="button" class="btn btn-outline-secondary" @click="depositing = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>

        <AppModal :open="settling !== null" :title="settling ? $t(`fees.cheques.${settling.action}Title`, { number: settling.row.number }) : ''" @close="settling = null">
            <form v-if="settling" id="settle-form" novalidate @submit.prevent="settle">
                <p class="small">{{ $t(`fees.cheques.${settling.action}Help`, { amount: formatInr(settling.row.amount), name: settling.row.student.name }) }}</p>
                <FormErrors :errors="errors" />
                <DateField v-model="form.date" :label="$t(`fees.cheques.${settling.action}Date`)" :min="settling.row.deposited_on" :max="today" :error="errors.date" required />
                <template v-if="settling.action === 'bounce'">
                    <TextField v-model="form.reason" :label="$t('fees.cheques.reason')" :hint="$t('fees.cheques.reasonHint')" :error="errors.reason" :maxlength="200" required />
                    <template v-if="bounceCharge">
                        <div class="form-check mb-2">
                            <input id="bounce-charge" v-model="form.charged" class="form-check-input" type="checkbox">
                            <label class="form-check-label" for="bounce-charge">{{ $t('fees.cheques.chargeIt') }}</label>
                        </div>
                        <InrField v-if="form.charged" v-model="form.charge" :label="$t('fees.cheques.charge')" :error="errors.charge" required />
                    </template>
                    <p v-else class="small text-body-secondary">{{ $t('fees.cheques.noCharge') }}</p>
                </template>
            </form>
            <template #footer>
                <button type="submit" form="settle-form" class="btn" :class="settling?.action === 'bounce' ? 'btn-danger' : 'btn-success'" :disabled="busy">
                    {{ settling ? $t(`fees.cheques.${settling.action}Save`) : '' }}
                </button>
                <button type="button" class="btn btn-outline-secondary" @click="settling = null">{{ $t('common.cancel') }}</button>
            </template>
        </AppModal>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { bounceCheque, clearCheque, depositCheques, fetchCheques } from '@/api/fees';
import DataTable from '@/components/data/DataTable.vue';
import EmptyState from '@/components/feedback/EmptyState.vue';
import DateField from '@/components/form/DateField.vue';
import FormErrors from '@/components/form/FormErrors.vue';
import InrField from '@/components/form/InrField.vue';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import { formatDate, formatInr, todayIso } from '@/utils/format';
import { notifySuccess } from '@/utils/notify';

const STATUSES = ['open', 'cleared', 'bounced', 'returned'];

/** Adds decimal strings exactly, in paise. */
function addAmounts(amounts) {
    const paise = amounts.reduce((sum, a) => sum + BigInt(a.replace('.', '')), 0n);
    const text = paise.toString().padStart(3, '0');
    return `${text.slice(0, -2)}.${text.slice(-2)}`;
}

/**
 * Fees → Cheques (decision 122): cheques and drafts in hand and in the bank, and those cleared,
 * bounced or returned between two days. The Accountant deposits cheques in hand into a bank
 * account, then records each as cleared or bounced as the bank statement shows. A person who
 * only takes fees sees the cheques of their own counter sessions.
 */
export default {
    name: 'ChequesPage',
    components: { AppModal, DataTable, DateField, EmptyState, FormErrors, InrField, PageHeader, SelectField, TextField },
    data() {
        const today = todayIso();
        return {
            cheques: [], all: true, manage: false, banks: [], bounceCharge: null, today,
            status: 'open', from: today, to: today, loading: true, error: null, busy: false,
            depositing: null, clearSelection: null, settling: null, form: {}, errors: {},
            badges: { received: 'text-bg-secondary', deposited: 'text-bg-info', cleared: 'text-bg-success', bounced: 'text-bg-danger', returned: 'text-bg-light' },
        };
    },
    computed: {
        columns() {
            return [
                { key: 'number', label: this.$t('fees.cheques.number'), required: true },
                { key: 'cheque_date', label: this.$t('fees.cheques.chequeDate') },
                { key: 'received_on', label: this.$t('fees.cheques.receivedOn'), format: (v) => formatDate(v) },
                { key: 'student', label: this.$t('fees.cheques.student') },
                { key: 'collected_by', label: this.$t('fees.receipts.collectedBy') },
                { key: 'amount', label: this.$t('fees.receipts.amount'), align: 'end', format: (v) => formatInr(v) },
                { key: 'status', label: this.$t('fees.cheques.status'), required: true },
                ...(this.manage ? [{ key: 'actions', label: this.$t('fees.receipts.actions'), required: true }] : []),
            ];
        },
        statusOptions() {
            return STATUSES.map((s) => ({ value: s, label: this.$t(`fees.cheques.shown.${s}`) }));
        },
        bankOptions() {
            const entity = this.depositing?.[0]?.entity.id;
            return this.banks.filter((b) => b.entity === entity).map((b) => ({ value: b.id, label: b.label }));
        },
        total() {
            return addAmounts(this.cheques.map((c) => c.amount));
        },
    },
    created() {
        this.load();
    },
    methods: {
        formatDate,
        formatInr,
        sum(rows) {
            return addAmounts(rows.map((c) => c.amount));
        },
        async load() {
            if (this.status !== 'open' && (!this.from || !this.to)) return;
            this.loading = true;
            this.error = null;
            try {
                const answer = await fetchCheques(this.status === 'open' ? { status: 'open' } : { status: this.status, from: this.from, to: this.to });
                this.cheques = answer.data;
                this.all = answer.meta.all;
                this.manage = answer.meta.manage;
                this.banks = answer.meta.bank_accounts;
                this.bounceCharge = answer.meta.bounce_charge;
                this.today = answer.meta.today;
            } catch (error) {
                this.error = errorMessage(error) || this.$t('errors.generic');
            } finally {
                this.loading = false;
            }
        },
        startDeposit(selected, clear) {
            this.errors = {};
            this.depositing = this.cheques.filter((c) => selected.includes(c.id) && c.status === 'received');
            this.clearSelection = clear;
            const options = this.bankOptions;
            this.form = { bank_account: options.length === 1 ? options[0].value : '', date: this.today };
            if (!this.depositing.length) {
                this.errors = { _: this.$t('fees.cheques.noneInHand') };
            }
        },
        async deposit() {
            this.busy = true;
            this.errors = {};
            try {
                const { data } = await depositCheques({ cheques: this.depositing.map((c) => c.id), bank_account: this.form.bank_account, date: this.form.date });
                notifySuccess(this.$t('fees.cheques.deposited', { count: data.deposited }, data.deposited));
                this.depositing = null;
                this.clearSelection?.();
                await this.load();
            } catch (error) {
                this.errors = this.fieldErrors(error);
            } finally {
                this.busy = false;
            }
        },
        startSettle(row, action) {
            this.errors = {};
            this.form = { date: this.today, reason: '', charged: true, charge: this.bounceCharge };
            this.settling = { row, action };
        },
        async settle() {
            const { row, action } = this.settling;
            this.busy = true;
            this.errors = {};
            try {
                if (action === 'clear') {
                    await clearCheque(row.id, this.form.date);
                } else {
                    await bounceCheque(row.id, { date: this.form.date, reason: this.form.reason, charge: this.bounceCharge && this.form.charged ? this.form.charge : '0' });
                }
                notifySuccess(this.$t(`fees.cheques.${action}Done`, { number: row.number }));
                this.settling = null;
                await this.load();
            } catch (error) {
                this.errors = this.fieldErrors(error);
            } finally {
                this.busy = false;
            }
        },
        fieldErrors(error) {
            const errors = error.response?.data?.errors;
            return errors ? Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field === 'cheques' || field === 'cheque' ? '_' : field, messages[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
        },
    },
};
</script>
