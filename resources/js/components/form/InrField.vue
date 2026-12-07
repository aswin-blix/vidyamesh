<template>
    <div class="mb-3">
        <label :for="id" class="form-label">{{ label }}<span v-if="required" class="text-danger" aria-hidden="true"> *</span></label>
        <div class="input-group" :class="{ 'has-validation': shownError }">
            <span class="input-group-text">₹</span>
            <input
                :id="id"
                v-model="text"
                class="form-control text-end"
                :class="{ 'is-invalid': shownError }"
                inputmode="decimal"
                autocomplete="off"
                :required="required"
                :aria-invalid="shownError ? 'true' : null"
                :aria-describedby="shownError ? `${id}-error` : (hint ? `${id}-hint` : null)"
                @focus="edit"
                @blur="commit"
            >
            <div v-if="shownError" :id="`${id}-error`" class="invalid-feedback">{{ shownError }}</div>
        </div>
        <div v-if="hint && !shownError" :id="`${id}-hint`" class="form-text">{{ hint }}</div>
    </div>
</template>

<script>
import { formatInr, parseInr } from '@/utils/format';
import { nextFieldId } from './fieldId';

/**
 * A rupee amount. Shows 1,23,456.00 when not being edited. v-model is a decimal
 * string such as '123456.00' or null, never a float (rule 6).
 */
export default {
    name: 'InrField',
    props: {
        modelValue: { type: String, default: null },
        label: { type: String, required: true },
        max: { type: String, default: null },
        error: { type: String, default: null },
        hint: { type: String, default: null },
        required: { type: Boolean, default: false },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId(), text: this.display(this.modelValue), localError: null };
    },
    computed: {
        shownError() {
            return this.localError || this.error;
        },
    },
    watch: {
        modelValue(value) {
            if (document.activeElement?.id !== this.id) this.text = this.display(value);
        },
    },
    methods: {
        /** Shows the plain amount to edit, all of it selected: typing replaces it, as it would without the swap. */
        edit(event) {
            this.text = this.modelValue ?? '';
            this.$nextTick(() => {
                if (document.activeElement === event.target) event.target.select();
            });
        },
        display(value) {
            return value === null || value === undefined ? '' : formatInr(value).replace('₹', '');
        },
        commit() {
            if (String(this.text).trim() === '') {
                this.localError = null;
                this.$emit('update:modelValue', null);
                return;
            }
            const amount = parseInr(this.text);
            if (amount === null) {
                this.localError = this.$t('form.inr.invalid');
                return;
            }
            // Compared as paise integers, so no float rounding.
            if (this.max !== null && Number(amount.replace('.', '')) > Number(parseInr(this.max).replace('.', ''))) {
                this.localError = this.$t('form.inr.tooMuch', { max: formatInr(this.max) });
                return;
            }
            this.localError = null;
            this.text = this.display(amount);
            this.$emit('update:modelValue', amount);
        },
    },
};
</script>
