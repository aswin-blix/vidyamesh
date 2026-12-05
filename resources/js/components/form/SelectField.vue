<template>
    <div class="mb-3">
        <label :for="id" class="form-label">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></label>
        <select
            :id="id"
            :value="modelValue"
            class="form-select"
            :class="{ 'is-invalid': error }"
            :required="required"
            :disabled="disabled"
            :aria-invalid="error ? 'true' : null"
            :aria-describedby="error ? `${id}-error` : (hint ? `${id}-hint` : null)"
            @change="$emit('update:modelValue', $event.target.value)"
        >
            <option v-if="placeholder" value="" disabled>{{ placeholder }}</option>
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
        <div v-if="hint && !error" :id="`${id}-hint`" class="form-text">{{ hint }}</div>
        <div v-if="error" :id="`${id}-error`" class="invalid-feedback">{{ error }}</div>
    </div>
</template>

<script>
import { nextFieldId } from './fieldId';

/** A labelled select. Options are {value, label}. */
export default {
    name: 'SelectField',
    props: {
        modelValue: { type: [String, Number], default: '' },
        label: { type: String, required: true },
        options: { type: Array, required: true },
        placeholder: { type: String, default: null },
        error: { type: String, default: null },
        hint: { type: String, default: null },
        required: { type: Boolean, default: false },
        disabled: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId() };
    },
};
</script>
