<template>
    <div class="row g-x-3">
        <div v-for="field in shownFields" :key="field.key" :class="field.type === 'long_text' || field.type === 'multi_choice' || field.type === 'file' ? 'col-12' : 'col-12 col-md-6'">
            <TextField
                v-if="field.type === 'text'"
                :model-value="modelValue[field.key] ?? ''"
                :label="labelOf(field)"
                :required="field.is_required"
                :maxlength="255"
                :error="errorOf(field)"
                @update:model-value="set(field, $event)"
            />

            <div v-else-if="field.type === 'long_text'" class="mb-3">
                <label :for="idOf(field)" class="form-label">{{ labelOf(field) }}<span v-if="field.is_required" class="text-danger" aria-hidden="true"> *</span></label>
                <textarea
                    :id="idOf(field)"
                    class="form-control"
                    :class="{ 'is-invalid': errorOf(field) }"
                    rows="3"
                    maxlength="5000"
                    :required="field.is_required"
                    :aria-invalid="errorOf(field) ? 'true' : null"
                    :aria-describedby="errorOf(field) ? `${idOf(field)}-error` : null"
                    :value="modelValue[field.key] ?? ''"
                    @input="set(field, $event.target.value)"
                />
                <div v-if="errorOf(field)" :id="`${idOf(field)}-error`" class="invalid-feedback">{{ errorOf(field) }}</div>
            </div>

            <TextField
                v-else-if="field.type === 'number'"
                :model-value="modelValue[field.key] ?? ''"
                :label="labelOf(field)"
                :required="field.is_required"
                inputmode="decimal"
                :error="errorOf(field)"
                @update:model-value="set(field, $event.trim())"
            />

            <DateField
                v-else-if="field.type === 'date'"
                :model-value="modelValue[field.key] ?? null"
                :label="labelOf(field)"
                :required="field.is_required"
                :error="errorOf(field)"
                @update:model-value="set(field, $event)"
            />

            <SelectField
                v-else-if="field.type === 'choice'"
                :model-value="modelValue[field.key] ?? ''"
                :label="labelOf(field)"
                :options="optionsOf(field)"
                :placeholder="$t('customFields.input.choose')"
                :required="field.is_required"
                :error="errorOf(field)"
                @update:model-value="set(field, $event)"
            />

            <SelectField
                v-else-if="field.type === 'yes_no'"
                :model-value="yesNoValue(field)"
                :label="labelOf(field)"
                :options="[{ value: 'yes', label: $t('customFields.input.yes') }, { value: 'no', label: $t('customFields.input.no') }]"
                :placeholder="$t('customFields.input.choose')"
                :required="field.is_required"
                :error="errorOf(field)"
                @update:model-value="set(field, $event === '' ? null : $event === 'yes')"
            />

            <fieldset v-else-if="field.type === 'multi_choice'" class="mb-3" :aria-describedby="errorOf(field) ? `${idOf(field)}-error` : null">
                <legend class="form-label fs-6 mb-1">{{ labelOf(field) }}<span v-if="field.is_required" class="text-danger" aria-hidden="true"> *</span></legend>
                <div v-for="option in optionsOf(field)" :key="option.value" class="form-check form-check-inline">
                    <input
                        :id="`${idOf(field)}-${option.value}`"
                        class="form-check-input"
                        :class="{ 'is-invalid': errorOf(field) }"
                        type="checkbox"
                        :checked="(modelValue[field.key] || []).includes(option.value)"
                        @change="toggle(field, option.value, $event.target.checked)"
                    >
                    <label class="form-check-label" :for="`${idOf(field)}-${option.value}`">{{ option.label }}</label>
                </div>
                <div v-if="errorOf(field)" :id="`${idOf(field)}-error`" class="text-danger small">{{ errorOf(field) }}</div>
            </fieldset>

            <div v-else-if="field.type === 'file'">
                <div v-if="modelValue[field.key]" class="mb-3">
                    <span class="form-label d-block">{{ labelOf(field) }}<span v-if="field.is_required" class="text-danger" aria-hidden="true"> *</span></span>
                    <div class="d-flex align-items-center gap-2">
                        <AppIcon name="check" class="text-success" />
                        <span class="text-truncate">{{ fileNames[modelValue[field.key]] || $t('customFields.input.fileAttached') }}</span>
                        <button type="button" class="btn btn-sm btn-link text-danger" :aria-label="$t('customFields.input.removeFile', { field: labelOf(field) })" @click="set(field, null)">
                            {{ $t('customFields.input.remove') }}
                        </button>
                    </div>
                    <div v-if="errorOf(field)" class="text-danger small mt-1">{{ errorOf(field) }}</div>
                </div>
                <template v-else>
                    <FileUploader
                        :model-value="[]"
                        :label="labelOf(field) + (field.is_required ? ' *' : '')"
                        :accept="FILE_ACCEPT"
                        :max-bytes="FILE_MAX_BYTES"
                        :error="errorOf(field)"
                        @update:model-value="(files) => upload(field, files[0])"
                    />
                    <p v-if="uploading[field.key]" class="small text-body-secondary" role="status">{{ $t('customFields.input.uploading') }}</p>
                </template>
            </div>
        </div>
    </div>
</template>

<script>
import { uploadFile } from '@/api/files';
import { errorMessage } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import DateField from './DateField.vue';
import FileUploader from './FileUploader.vue';
import SelectField from './SelectField.vue';
import TextField from './TextField.vue';
import { nextFieldId } from './fieldId';

/**
 * The school's custom fields for a record, drawn from their definitions (decision 64), so a
 * module's form needs no code per field. v-model is the record's `custom_fields` object;
 * `errors` takes the server's validation errors as they come (keys `custom_fields.{key}`).
 *
 * Usage: <CustomFieldInputs v-model="form.custom_fields" :fields="fields" entity="student" :errors="errors" />
 */
export default {
    name: 'CustomFieldInputs',
    components: { AppIcon, DateField, FileUploader, SelectField, TextField },
    props: {
        modelValue: { type: Object, default: () => ({}) },
        /** Definitions from fetchCustomFields(entity). Removed fields are not shown. */
        fields: { type: Array, required: true },
        /** The entity key, which names the file category its file fields upload into. */
        entity: { type: String, required: true },
        errors: { type: Object, default: () => ({}) },
    },
    emits: ['update:modelValue'],
    data() {
        return {
            FILE_ACCEPT: '.pdf,.jpg,.jpeg,.png,.webp',
            FILE_MAX_BYTES: 5 * 1024 * 1024,
            ids: {},
            uploading: {},
            uploadErrors: {},
            fileNames: {},
        };
    },
    computed: {
        shownFields() {
            return this.fields.filter((field) => !field.archived);
        },
        local() {
            return this.$i18n.locale !== 'en';
        },
    },
    methods: {
        labelOf(field) {
            return this.local && field.label_local ? field.label_local : field.label;
        },
        optionsOf(field) {
            return (field.options || []).map((o) => ({ value: o.value, label: this.local && o.label_local ? o.label_local : o.label }));
        },
        idOf(field) {
            if (!this.ids[field.key]) {
                this.ids[field.key] = nextFieldId('vm-custom');
            }
            return this.ids[field.key];
        },
        errorOf(field) {
            const error = this.uploadErrors[field.key] || this.errors[`custom_fields.${field.key}`] || this.errors[field.key];
            return Array.isArray(error) ? error[0] : error || null;
        },
        yesNoValue(field) {
            const value = this.modelValue[field.key];
            if (value === true) return 'yes';
            if (value === false) return 'no';
            return '';
        },
        set(field, value) {
            this.uploadErrors[field.key] = null;
            this.$emit('update:modelValue', { ...this.modelValue, [field.key]: value === '' ? null : value });
        },
        toggle(field, value, checked) {
            const chosen = new Set(this.modelValue[field.key] || []);
            if (checked) chosen.add(value); else chosen.delete(value);
            // Kept in the order the choices are listed, as the server stores them.
            this.set(field, field.options.map((o) => o.value).filter((v) => chosen.has(v)));
        },
        async upload(field, file) {
            if (!file) return;
            this.uploading[field.key] = true;
            this.uploadErrors[field.key] = null;
            try {
                const stored = await uploadFile(`custom_fields.${this.entity}`, file);
                this.fileNames[stored.id] = stored.name;
                this.set(field, stored.id);
            } catch (error) {
                this.uploadErrors[field.key] = errorMessage(error) || this.$t('customFields.input.uploadFailed');
            } finally {
                this.uploading[field.key] = false;
            }
        },
    },
};
</script>
