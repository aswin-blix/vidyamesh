<template>
    <AppModal :open="open" :title="$t('fees.closing.closeTitle')" @close="$emit('close')">
        <form id="close-counter-form" novalidate @submit.prevent="submit">
            <p class="small text-body-secondary">{{ $t('fees.closing.closeHelp') }}</p>
            <FormErrors :errors="errors" />
            <dl class="row small mb-2">
                <dt class="col-7 fw-normal">{{ $t('fees.counter.openingCash') }}</dt>
                <dd class="col-5 text-end mb-1">{{ formatInr(session.opening_cash) }}</dd>
                <dt class="col-7 fw-normal">{{ $t('fees.closing.cashTaken') }}</dt>
                <dd class="col-5 text-end mb-1">{{ formatInr(session.by_mode.cash || '0') }}</dd>
                <dt class="col-7">{{ $t('fees.closing.expected') }}</dt>
                <dd class="col-5 text-end mb-1 fw-semibold" data-test="expected">{{ formatInr(session.expected_cash) }}</dd>
                <template v-for="(amount, mode) in otherModes" :key="mode">
                    <dt class="col-7 fw-normal text-body-secondary">{{ $t(`fees.students.paymentModes.${mode}`) }} ({{ session.counts[mode] }})</dt>
                    <dd class="col-5 text-end mb-1 text-body-secondary">{{ formatInr(amount) }}</dd>
                </template>
            </dl>
            <table class="table table-sm align-middle mb-2">
                <caption class="visually-hidden">{{ $t('fees.closing.countCaption') }}</caption>
                <thead>
                    <tr><th scope="col">{{ $t('fees.closing.denomination') }}</th><th scope="col" class="w-25">{{ $t('fees.closing.pieces') }}</th><th scope="col" class="text-end">{{ $t('fees.closing.amount') }}</th></tr>
                </thead>
                <tbody>
                    <tr v-for="d in DENOMINATIONS" :key="d.key">
                        <th scope="row" class="fw-normal"><label :for="`pieces-${d.key}`" class="mb-0">{{ $t(d.coin ? 'fees.closing.coin' : 'fees.closing.note', { value: d.value }) }}</label></th>
                        <td><input :id="`pieces-${d.key}`" v-model.number="pieces[d.key]" type="number" min="0" step="1" inputmode="numeric" class="form-control form-control-sm" :class="{ 'is-invalid': errors[`denominations.${d.key}`] }"></td>
                        <td class="text-end">{{ formatInr(String((Number(pieces[d.key]) || 0) * d.value)) }}</td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="fw-semibold"><th scope="row" colspan="2">{{ $t('fees.closing.counted') }}</th><td class="text-end" data-test="counted">{{ formatInr(String(counted)) }}</td></tr>
                    <tr :class="difference === 0 ? 'text-success' : 'text-danger'"><th scope="row" colspan="2">{{ $t('fees.closing.difference') }}</th><td class="text-end" data-test="difference">{{ signed(difference) }}</td></tr>
                </tfoot>
            </table>
            <TextField v-if="difference !== 0" v-model="reason" :label="$t('fees.closing.reason')" :hint="$t('fees.closing.reasonHint')" :error="errors.reason" :maxlength="500" required />
        </form>
        <template #footer>
            <button type="submit" form="close-counter-form" class="btn btn-primary" :disabled="busy">{{ $t('fees.closing.close') }}</button>
            <button type="button" class="btn btn-outline-secondary" @click="$emit('close')">{{ $t('common.cancel') }}</button>
        </template>
    </AppModal>
</template>

<script>
import { errorMessage } from '@/api/client';
import { closeCounter } from '@/api/fees';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { formatInr } from '@/utils/format';
import { notifyError } from '@/utils/notify';

/** Notes and coins in use, as the server counts them (decision 123). */
const DENOMINATIONS = [
    { key: 'n500', value: 500 }, { key: 'n200', value: 200 }, { key: 'n100', value: 100 }, { key: 'n50', value: 50 },
    { key: 'n20', value: 20 }, { key: 'n10', value: 10 },
    { key: 'c20', value: 20, coin: true }, { key: 'c10', value: 10, coin: true }, { key: 'c5', value: 5, coin: true },
    { key: 'c2', value: 2, coin: true }, { key: 'c1', value: 1, coin: true },
];

/**
 * Closing one's counter at day end (decision 123): what the drawer should hold, the cash counted
 * note by note, and a reason when the two differ. A closed counter cannot be opened again.
 */
export default {
    name: 'CloseCounterModal',
    components: { AppModal, FormErrors, TextField },
    props: {
        open: { type: Boolean, default: false },
        session: { type: Object, required: true },
    },
    emits: ['close', 'closed'],
    data() {
        return { DENOMINATIONS, pieces: {}, reason: '', errors: {}, busy: false };
    },
    computed: {
        counted() {
            return DENOMINATIONS.reduce((sum, d) => sum + (Number(this.pieces[d.key]) || 0) * d.value, 0);
        },
        /** In paise, so a few paise of difference still show. */
        difference() {
            return (Math.round(this.counted * 100) - Math.round(Number(this.session.expected_cash) * 100)) / 100;
        },
        otherModes() {
            return Object.fromEntries(Object.entries(this.session.by_mode).filter(([mode]) => mode !== 'cash'));
        },
    },
    watch: {
        open(now) {
            if (now) {
                this.pieces = {};
                this.reason = '';
                this.errors = {};
            }
        },
    },
    methods: {
        formatInr,
        signed(amount) {
            return amount === 0 ? formatInr('0') : `${amount > 0 ? '+' : '−'}${formatInr(String(Math.abs(amount)))}`;
        },
        async submit() {
            this.busy = true;
            this.errors = {};
            try {
                const denominations = Object.fromEntries(DENOMINATIONS.map((d) => [d.key, Number(this.pieces[d.key]) || 0]).filter(([, n]) => n > 0));
                const closed = (await closeCounter({ denominations, reason: this.reason || null })).data;
                this.$emit('closed', closed);
            } catch (error) {
                if (error.response?.status === 422) {
                    const errors = error.response.data.errors ?? {};
                    this.errors = Object.fromEntries(Object.entries(errors).map(([field, messages]) => [field === 'session' || field.startsWith('denominations') ? '_' : field, messages[0]]));
                } else {
                    notifyError(errorMessage(error));
                }
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
