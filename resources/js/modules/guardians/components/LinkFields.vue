<template>
    <div>
        <SelectField v-model="model.relation" :label="$t('guardians.relation')" :options="relationOptions" :placeholder="$t('guardians.chooseRelation')" :error="errors.relation" required />
        <fieldset class="mb-3">
            <legend class="form-label">{{ $t('guardians.linkFacts') }}</legend>
            <div v-for="flag in flags" :key="flag" class="form-check">
                <input :id="`${id}-${flag}`" v-model="model[flag]" class="form-check-input" type="checkbox" :disabled="model.custody_restricted && ['is_primary_contact', 'can_pickup'].includes(flag)">
                <label class="form-check-label" :for="`${id}-${flag}`">{{ $t(`guardians.flags.${flag}`) }}</label>
            </div>
        </fieldset>
        <div class="form-check mb-2">
            <input :id="`${id}-custody`" v-model="model.custody_restricted" class="form-check-input" type="checkbox" @change="restrict">
            <label class="form-check-label" :for="`${id}-custody`">{{ $t('guardians.flags.custody_restricted') }}</label>
            <div class="form-text">{{ $t('guardians.custodyHint') }}</div>
        </div>
        <TextField v-if="model.custody_restricted" v-model="model.restriction_note" :label="$t('guardians.restrictionNote')" :maxlength="300" :error="errors.restriction_note" required />
    </div>
</template>

<script>
import { nextFieldId } from '@/components/form/fieldId';
import SelectField from '@/components/form/SelectField.vue';
import TextField from '@/components/form/TextField.vue';
import { RELATIONS } from '../guardians';

/** How a guardian is linked to a student (decision 94). A custody restriction takes away primary contact and collecting. */
export default {
    name: 'LinkFields',
    components: { SelectField, TextField },
    props: {
        modelValue: { type: Object, required: true },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId() };
    },
    computed: {
        model() {
            return this.modelValue;
        },
        flags() {
            return ['is_primary_contact', 'is_fee_payer', 'lives_with', 'can_pickup'];
        },
        relationOptions() {
            return RELATIONS.map((r) => ({ value: r, label: this.$t(`guardians.relations.${r}`) }));
        },
    },
    methods: {
        restrict() {
            if (this.model.custody_restricted) {
                this.model.is_primary_contact = false;
                this.model.can_pickup = false;
            }
        },
    },
};
</script>
