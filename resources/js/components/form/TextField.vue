<template>
    <div class="mb-3">
        <label :for="id" class="form-label">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></label>
        <input
            :id="id"
            :value="modelValue"
            :type="type"
            class="form-control"
            :class="{ 'is-invalid': error }"
            :required="required"
            :maxlength="maxlength"
            :autocomplete="autocomplete"
            :inputmode="inputmode"
            :aria-invalid="error ? 'true' : null"
            :aria-describedby="describedBy"
            v-bind="$attrs"
            @input="$emit('update:modelValue', $event.target.value)"
        >
        <div v-if="hint && !error" :id="`${id}-hint`" class="form-text">{{ hint }}</div>
        <div v-if="error" :id="`${id}-error`" class="invalid-feedback">{{ error }}</div>
    </div>
</template>

<script>
import { nextFieldId } from './fieldId';

/** A labelled text input with its hint and validation message. */
export default {
    name: 'TextField',
    inheritAttrs: false,
    props: {
        modelValue: { type: [String, Number], default: '' },
        label: { type: String, required: true },
        type: { type: String, default: 'text' },
        error: { type: String, default: null },
        hint: { type: String, default: null },
        required: { type: Boolean, default: false },
        maxlength: { type: Number, default: null },
        autocomplete: { type: String, default: null },
        inputmode: { type: String, default: null },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId() };
    },
    computed: {
        describedBy() {
            if (this.error) return `${this.id}-error`;
            return this.hint ? `${this.id}-hint` : null;
        },
    },
};
</script>
