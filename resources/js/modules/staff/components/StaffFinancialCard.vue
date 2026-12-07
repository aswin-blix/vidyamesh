<template>
    <section class="card mb-3" aria-labelledby="staff-financial">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start gap-2 mb-2">
                <h2 id="staff-financial" class="h5 mb-0 me-auto">{{ $t('staff.financial.title') }}</h2>
                <button v-if="!readOnly" type="button" class="btn btn-outline-primary btn-sm" @click="startEdit">{{ $t('staff.edit') }}</button>
            </div>
            <dl class="row mb-0">
                <dt class="col-sm-4">{{ $t('staff.financial.pan') }}</dt>
                <dd class="col-sm-8 font-monospace">{{ whole?.pan ?? financial.pan ?? '—' }}</dd>
                <dt class="col-sm-4">{{ $t('staff.financial.account') }}</dt>
                <dd class="col-sm-8">
                    <template v-if="financial.bank">
                        <span class="font-monospace">{{ whole?.bank_account_no ?? financial.bank.account }}</span>
                        <span class="d-block small text-body-secondary">{{ [financial.bank.ifsc, financial.bank.name].filter(Boolean).join(' · ') }}</span>
                    </template>
                    <template v-else>—</template>
                </dd>
            </dl>
            <template v-if="financial.pan || financial.bank">
                <button v-if="!whole" type="button" class="btn btn-link btn-sm px-0" :disabled="busy" @click="show">{{ $t('staff.financial.show') }}</button>
                <button v-else type="button" class="btn btn-link btn-sm px-0" @click="whole = null">{{ $t('students.aadhaarHide') }}</button>
                <small class="d-block text-body-secondary">{{ $t('staff.financial.logged') }}</small>
            </template>
        </div>

        <AppModal :open="!!form" :title="$t('staff.financial.editTitle', { name: staffName })" @close="form = null">
            <form v-if="form" id="staff-financial-form" novalidate @submit.prevent="save">
                <FormErrors :errors="errors" />
                <TextField v-model="form.pan" :label="$t('staff.financial.pan')" :hint="financial.pan ? $t('staff.financial.panKept', { pan: financial.pan }) : null" :maxlength="12" autocomplete="off" :error="errors.pan" />
                <TextField v-model="form.bank_account_no" :label="$t('staff.financial.account')" :hint="financial.bank ? $t('staff.financial.accountKept', { account: financial.bank.account }) : null" :maxlength="22" inputmode="numeric" autocomplete="off" :error="errors.bank_account_no" />
                <TextField v-model="form.bank_ifsc" :label="$t('staff.financial.ifsc')" :maxlength="11" :error="errors.bank_ifsc" />
                <TextField v-model="form.bank_name" :label="$t('staff.financial.bankName')" :maxlength="100" :error="errors.bank_name" />
                <TextField v-model="form.password" :label="$t('staff.financial.password')" :hint="$t('staff.financial.passwordHint')" type="password" autocomplete="current-password" :error="errors.password" required />
            </form>
            <template #footer>
                <button type="button" class="btn btn-outline-secondary" @click="form = null">{{ $t('common.cancel') }}</button>
                <button type="submit" form="staff-financial-form" class="btn btn-primary" :disabled="busy">{{ $t('staff.save') }}</button>
            </template>
        </AppModal>
    </section>
</template>

<script>
import { errorMessage } from '@/api/client';
import { fetchStaffFinancial, saveStaffFinancial } from '@/api/staff';
import FormErrors from '@/components/form/FormErrors.vue';
import TextField from '@/components/form/TextField.vue';
import AppModal from '@/components/layout/AppModal.vue';
import { notifyError, notifySuccess } from '@/utils/notify';

/**
 * A member of staff's PAN and bank account (decision 101), for those who may see them: masked;
 * whole only when asked for, each look logged; changed with the password asked again.
 */
export default {
    name: 'StaffFinancialCard',
    components: { AppModal, FormErrors, TextField },
    props: {
        staffId: { type: String, required: true },
        staffName: { type: String, required: true },
        /** `{ pan, bank: { account, ifsc, name } }`, masked. */
        initial: { type: Object, required: true },
        readOnly: { type: Boolean, default: false },
    },
    data() {
        return { financial: { ...this.initial }, whole: null, form: null, errors: {}, busy: false };
    },
    methods: {
        async show() {
            this.busy = true;
            try {
                this.whole = await fetchStaffFinancial(this.staffId);
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        startEdit() {
            this.errors = {};
            this.form = { pan: '', bank_account_no: '', bank_ifsc: this.financial.bank?.ifsc ?? '', bank_name: this.financial.bank?.name ?? '', password: '' };
        },
        async save() {
            this.busy = true;
            this.errors = {};
            const f = this.form;
            const blank = (v) => (v === '' ? null : v);
            const body = { password: f.password, bank_ifsc: blank(f.bank_ifsc), bank_name: blank(f.bank_name) };
            // Left empty, the saved PAN and account number stay: they are never sent back to the form.
            if (f.pan !== '') body.pan = f.pan;
            if (f.bank_account_no !== '') body.bank_account_no = f.bank_account_no;
            try {
                this.financial = await saveStaffFinancial(this.staffId, body);
                this.whole = null;
                notifySuccess(this.$t('staff.financial.saved', { name: this.staffName }));
                this.form = null;
            } catch (error) {
                const errors = error.response?.data?.errors;
                this.errors = errors ? Object.fromEntries(Object.entries(errors).map(([k, m]) => [k, m[0]])) : { _: errorMessage(error) || this.$t('errors.generic') };
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
