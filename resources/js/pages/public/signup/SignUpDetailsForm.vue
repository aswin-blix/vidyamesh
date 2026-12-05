<template>
    <div>
        <fieldset class="mb-4">
            <legend class="h5">{{ $t('signup.sections.organization') }}</legend>
            <TextField :model-value="modelValue.organization_name" :label="$t('signup.fields.organizationName')" :maxlength="150" :error="errors.organization_name" required @update:model-value="set('organization_name', $event)" />
            <SelectField :model-value="modelValue.organization_type" :label="$t('signup.fields.organizationType')" :options="typeOptions" :error="errors.organization_type" required @update:model-value="set('organization_type', $event)" />
            <TextField :model-value="modelValue.school_name" :label="$t('signup.fields.schoolName')" :maxlength="150" :error="errors.school_name" required @update:model-value="set('school_name', $event)" />
            <SelectField :model-value="modelValue.board" :label="$t('signup.fields.board')" :options="boardOptions" :error="errors.board" required @update:model-value="set('board', $event)" />
            <div class="row g-3">
                <div class="col-sm-6">
                    <TextField :model-value="modelValue.affiliation_no" :label="$t('signup.fields.affiliationNo')" :hint="$t('signup.hints.affiliationNo')" :maxlength="30" :error="errors.affiliation_no" @update:model-value="set('affiliation_no', $event)" />
                </div>
                <div class="col-sm-6">
                    <TextField :model-value="modelValue.udise_code" :label="$t('signup.fields.udise')" :hint="$t('signup.hints.udise')" :maxlength="11" inputmode="numeric" :error="errors.udise_code" @update:model-value="set('udise_code', $event)" />
                </div>
            </div>
            <TextField :model-value="modelValue.address" :label="$t('signup.fields.address')" :maxlength="300" autocomplete="street-address" :error="errors.address" required @update:model-value="set('address', $event)" />
            <div class="row g-3">
                <div class="col-sm-5">
                    <TextField :model-value="modelValue.city" :label="$t('signup.fields.city')" :maxlength="80" autocomplete="address-level2" :error="errors.city" required @update:model-value="set('city', $event)" />
                </div>
                <div class="col-sm-4">
                    <TextField :model-value="modelValue.state" :label="$t('signup.fields.state')" :maxlength="40" autocomplete="address-level1" :error="errors.state" required @update:model-value="set('state', $event)" />
                </div>
                <div class="col-sm-3">
                    <TextField :model-value="modelValue.pin_code" :label="$t('signup.fields.pinCode')" :maxlength="6" inputmode="numeric" autocomplete="postal-code" :error="errors.pin_code" required @update:model-value="set('pin_code', $event)" />
                </div>
            </div>
            <TextField
                :model-value="modelValue.slug"
                :label="$t('signup.fields.slug')"
                :hint="$t('signup.hints.slug', { address: `${modelValue.slug || '…'}.${baseDomain}` })"
                :maxlength="50"
                :error="errors.slug"
                required
                @update:model-value="set('slug', $event.toLowerCase())"
            />
        </fieldset>

        <fieldset class="mb-4">
            <legend class="h5">{{ $t('signup.sections.contact') }}</legend>
            <p class="small text-body-secondary">{{ $t('signup.hints.contact') }}</p>
            <div class="row g-3">
                <div class="col-sm-6">
                    <TextField :model-value="modelValue.contact_name" :label="$t('signup.fields.contactName')" :maxlength="100" autocomplete="name" :error="errors.contact_name" required @update:model-value="set('contact_name', $event)" />
                </div>
                <div class="col-sm-6">
                    <TextField :model-value="modelValue.contact_designation" :label="$t('signup.fields.designation')" :hint="$t('signup.hints.designation')" :maxlength="80" :error="errors.contact_designation" required @update:model-value="set('contact_designation', $event)" />
                </div>
                <div class="col-sm-6">
                    <TextField :model-value="modelValue.contact_mobile" type="tel" :label="$t('signup.fields.mobile')" :maxlength="15" inputmode="tel" autocomplete="tel-national" :error="errors.contact_mobile" required @update:model-value="set('contact_mobile', $event)" />
                </div>
                <div class="col-sm-6">
                    <TextField v-if="withEmail" :model-value="modelValue.contact_email" type="email" :label="$t('signup.fields.email')" :hint="$t('signup.hints.email')" :maxlength="150" autocomplete="email" :error="errors.contact_email" required @update:model-value="set('contact_email', $event)" />
                </div>
            </div>
        </fieldset>

        <fieldset class="mb-4">
            <legend class="h5">{{ $t('signup.sections.plan') }}</legend>
            <div class="form-check mb-2">
                <input id="plan-none" class="form-check-input" type="radio" name="plan" value="" :checked="!modelValue.plan" @change="set('plan', '')">
                <label class="form-check-label" for="plan-none">{{ $t('signup.planUndecided') }}</label>
            </div>
            <div v-for="plan in plans" :key="plan.id" class="form-check mb-2">
                <input :id="`plan-${plan.id}`" class="form-check-input" type="radio" name="plan" :value="plan.id" :checked="modelValue.plan === plan.id" @change="set('plan', plan.id)">
                <label class="form-check-label" :for="`plan-${plan.id}`">
                    <span class="fw-semibold">{{ plan.name }}</span>
                    · {{ formatInr(plan.price) }} {{ $t(`plans.units.${plan.billing_unit}`) }}
                    · {{ $t('signup.trialDays', { days: plan.trial_days }) }}
                    <span v-if="plan.description" class="d-block small text-body-secondary">{{ plan.description }}</span>
                </label>
            </div>
            <div v-if="errors.plan" class="invalid-feedback d-block">{{ errors.plan }}</div>
        </fieldset>
    </div>
</template>

<script>
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import { formatInr } from '@/utils/format';

/** The details of a sign-up, on the first form and when the applicant corrects them (decision 74). */
export default {
    name: 'SignUpDetailsForm',
    components: { SelectField, TextField },
    props: {
        modelValue: { type: Object, required: true },
        options: { type: Object, required: true },
        errors: { type: Object, default: () => ({}) },
        /** Only the first form asks for the email: the private link goes there. */
        withEmail: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        return { baseDomain: window.location.hostname.replace(/^app\./, '') };
    },
    computed: {
        plans() {
            return this.options.plans;
        },
        typeOptions() {
            return this.options.organization_types.map((t) => ({ value: t, label: this.$t(`console.types.${t}`) }));
        },
        boardOptions() {
            return this.options.boards.map((b) => ({ value: b, label: this.$t(`signup.boards.${b}`) }));
        },
    },
    methods: {
        formatInr,
        set(field, value) {
            this.$emit('update:modelValue', { ...this.modelValue, [field]: value });
        },
    },
};
</script>
