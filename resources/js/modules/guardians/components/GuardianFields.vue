<template>
    <div>
        <TextField v-model="model.full_name" :label="$t('guardians.fullName')" :hint="$t('guardians.fullNameHint')" :maxlength="150" :error="err('full_name')" required />
        <TextField v-model="model.name_local" :label="$t('guardians.nameLocal')" :maxlength="150" :error="err('name_local')" />
        <TextField v-model="model.mobile" :label="$t('guardians.mobile')" type="tel" inputmode="tel" autocomplete="off" :hint="$t('guardians.mobileHint')" :error="err('mobile')" />
        <TextField v-if="askReason" v-model="model.mobile_reason" :label="$t('guardians.mobileReason')" :hint="$t('guardians.mobileReasonHint')" :maxlength="300" :error="err('mobile_reason')" required />
        <TextField v-model="model.alt_mobile" :label="$t('guardians.altMobile')" type="tel" inputmode="tel" autocomplete="off" :error="err('alt_mobile')" />
        <TextField v-model="model.email" :label="$t('guardians.email')" type="email" :maxlength="150" :error="err('email')" />
        <SelectField v-model="model.language" :label="$t('guardians.language')" :options="languageOptions" :hint="$t('guardians.languageHint')" :error="err('language')" required />
        <TextField v-model="model.occupation" :label="$t('guardians.occupation')" :maxlength="100" :error="err('occupation')" />
        <TextField v-model="model.education" :label="$t('guardians.education')" :maxlength="100" :error="err('education')" />
        <SelectField v-model="model.income_band" :label="$t('guardians.incomeBand')" :options="incomeOptions" :error="err('income_band')" />
        <fieldset>
            <legend class="form-label">{{ $t('guardians.address') }}</legend>
            <button v-if="copyFrom" type="button" class="btn btn-link btn-sm px-0 mb-2" @click="copyAddress">{{ $t('guardians.sameAddress') }}</button>
            <TextField v-model="model.address.line" :label="$t('students.addressLine')" :maxlength="200" :error="err('address.line')" />
            <TextField v-model="model.address.city" :label="$t('students.city')" :maxlength="100" :error="err('address.city')" />
            <SelectField v-model="model.address.state" :label="$t('students.state')" :options="stateOptions" :error="err('address.state')" />
            <TextField v-model="model.address.pin_code" :label="$t('students.pinCode')" inputmode="numeric" :error="err('address.pin_code')" />
        </fieldset>
    </div>
</template>

<script>
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import { INCOME_BANDS, LANGUAGES } from '../guardians';

/** A guardian's details (decision 94), for adding and changing. Errors may come under a prefix, such as `new.`. */
export default {
    name: 'GuardianFields',
    components: { SelectField, TextField },
    props: {
        modelValue: { type: Object, required: true },
        errors: { type: Object, default: () => ({}) },
        prefix: { type: String, default: '' },
        states: { type: Array, default: () => [] },
        askReason: { type: Boolean, default: false },
        copyFrom: { type: Object, default: null },
    },
    emits: ['update:modelValue'],
    computed: {
        model() {
            return this.modelValue;
        },
        languageOptions() {
            return LANGUAGES.map((l) => ({ value: l, label: this.$t(`guardians.languages.${l}`) }));
        },
        incomeOptions() {
            return [{ value: '', label: this.$t('guardians.notSaid') }, ...INCOME_BANDS.map((b) => ({ value: b, label: this.$t(`guardians.incomeBands.${b}`) }))];
        },
        stateOptions() {
            return [{ value: '', label: this.$t('students.none') }, ...this.states.map((s) => ({ value: s.code, label: s.name }))];
        },
    },
    methods: {
        err(field) {
            return this.errors[`${this.prefix}${field}`] ?? null;
        },
        copyAddress() {
            const a = this.copyFrom;
            this.model.address = { line: a.line ?? '', city: a.city ?? '', state: a.state ?? '', pin_code: a.pin_code ?? '' };
        },
    },
};
</script>
