<template>
    <div>
        <fieldset class="mb-3">
            <legend class="form-label fs-6">{{ $t('fees.structures.classes') }}<span class="text-danger" aria-hidden="true"> *</span></legend>
            <div class="d-flex flex-wrap gap-3">
                <div v-for="item in classes" :key="item.id" class="form-check">
                    <input :id="`applies-class-${item.id}`" class="form-check-input" type="checkbox" :value="item.id" :checked="modelValue.classes.includes(item.id)" @change="toggle('classes', item.id)">
                    <label class="form-check-label" :for="`applies-class-${item.id}`">{{ item.name }}</label>
                </div>
            </div>
            <div v-if="errors['applies_to.classes']" class="invalid-feedback d-block">{{ errors['applies_to.classes'] }}</div>
        </fieldset>
        <fieldset v-if="streams.length" class="mb-3">
            <legend class="form-label fs-6">{{ $t('fees.structures.streams') }}</legend>
            <div class="form-text mt-0 mb-1">{{ $t('fees.structures.allIfNone') }}</div>
            <div class="d-flex flex-wrap gap-3">
                <div v-for="item in streams" :key="item.id" class="form-check">
                    <input :id="`applies-stream-${item.id}`" class="form-check-input" type="checkbox" :checked="modelValue.streams.includes(item.id)" @change="toggle('streams', item.id)">
                    <label class="form-check-label" :for="`applies-stream-${item.id}`">{{ item.name }}</label>
                </div>
            </div>
            <div v-if="errors['applies_to.streams']" class="invalid-feedback d-block">{{ errors['applies_to.streams'] }}</div>
        </fieldset>
        <fieldset v-if="mediums.length > 1" class="mb-3">
            <legend class="form-label fs-6">{{ $t('fees.structures.mediums') }}</legend>
            <div class="form-text mt-0 mb-1">{{ $t('fees.structures.allIfNone') }}</div>
            <div class="d-flex flex-wrap gap-3">
                <div v-for="code in mediums" :key="code" class="form-check">
                    <input :id="`applies-medium-${code}`" class="form-check-input" type="checkbox" :checked="modelValue.mediums.includes(code)" @change="toggle('mediums', code)">
                    <label class="form-check-label" :for="`applies-medium-${code}`">{{ $t(`sections.mediums.${code}`) }}</label>
                </div>
            </div>
        </fieldset>
        <SelectField :model-value="modelValue.admission" :label="$t('fees.structures.admission')" :options="admissionOptions" @update:model-value="set('admission', $event)" />
        <SelectField :model-value="modelValue.rte" :label="$t('fees.structures.rte')" :options="rteOptions" :hint="$t('fees.structures.rteHint')" @update:model-value="set('rte', $event)" />
    </div>
</template>

<script>
import SelectField from '@/components/form/SelectField.vue';

/** Which students a fee structure applies to (decision 112): classes, streams, mediums, new or continuing, RTE. */
export default {
    name: 'AppliesToFields',
    components: { SelectField },
    props: {
        /** @type {{classes: string[], streams: string[], mediums: string[], admission: string, rte: string}} */
        modelValue: { type: Object, required: true },
        classes: { type: Array, required: true },
        streams: { type: Array, required: true },
        mediums: { type: Array, required: true },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['update:modelValue'],
    computed: {
        admissionOptions() {
            return ['all', 'new', 'continuing'].map((v) => ({ value: v, label: this.$t(`fees.structures.admissions.${v}`) }));
        },
        rteOptions() {
            return ['all', 'none', 'only'].map((v) => ({ value: v, label: this.$t(`fees.structures.rtes.${v}`) }));
        },
    },
    methods: {
        toggle(list, value) {
            const current = this.modelValue[list];
            this.set(list, current.includes(value) ? current.filter((v) => v !== value) : [...current, value]);
        },
        set(key, value) {
            this.$emit('update:modelValue', { ...this.modelValue, [key]: value });
        },
    },
};
</script>
