<template>
    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <span :id="`${id}-label`" class="form-label d-block fw-semibold">{{ label }}</span>
                <p class="small text-body-secondary">{{ hint }}</p>
                <div class="vm-branding-preview border rounded d-flex align-items-center justify-content-center mb-2">
                    <img v-if="preview" :src="preview" :alt="$t('schoolSetup.branding.previewOf', { name: label })" class="mw-100 mh-100">
                    <span v-else-if="modelValue" class="small text-body-secondary px-2 text-center">{{ $t('schoolSetup.branding.checking') }}</span>
                    <span v-else class="small text-body-secondary">{{ $t('schoolSetup.branding.none') }}</span>
                </div>
                <div v-if="editable" class="d-flex flex-wrap gap-2">
                    <label :for="id" class="btn btn-outline-primary btn-sm mb-0" :class="{ disabled: busy }">{{ modelValue ? $t('schoolSetup.branding.replace') : $t('schoolSetup.branding.choose') }}</label>
                    <input :id="id" type="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp" :aria-labelledby="`${id}-label`" :disabled="busy" @change="pick">
                    <button v-if="modelValue" type="button" class="btn btn-link btn-sm text-danger" :aria-label="$t('schoolSetup.branding.removeNamed', { name: label })" :disabled="busy" @click="clear">{{ $t('schoolSetup.branding.remove') }}</button>
                </div>
                <p v-if="busy" class="small text-body-secondary mt-2 mb-0" role="status">{{ $t('schoolSetup.branding.uploading') }}</p>
                <p v-if="error" class="small text-danger mt-2 mb-0" role="alert">{{ error }}</p>
            </div>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { uploadFile } from '@/api/files';
import { nextFieldId } from '@/components/form/fieldId';

const MAX_BYTES = 2 * 1024 * 1024;

/** One branding picture: shows it, uploads a new one at once, and hands back its file ID. */
export default {
    name: 'BrandingPicture',
    props: {
        modelValue: { type: String, default: null },
        url: { type: String, default: null },
        label: { type: String, required: true },
        hint: { type: String, required: true },
        editable: { type: Boolean, default: false },
        error: { type: String, default: null },
    },
    emits: ['update:modelValue', 'failed'],
    data() {
        return { id: nextFieldId(), busy: false, local: null };
    },
    computed: {
        preview() {
            return this.local || (this.modelValue ? this.url : null);
        },
    },
    beforeUnmount() {
        if (this.local) URL.revokeObjectURL(this.local);
    },
    methods: {
        async pick(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;
            if (file.size > MAX_BYTES) {
                this.$emit('failed', this.$t('schoolSetup.branding.tooLarge'));
                return;
            }
            this.busy = true;
            try {
                const stored = await uploadFile('school.branding', file);
                if (this.local) URL.revokeObjectURL(this.local);
                this.local = URL.createObjectURL(file);
                this.$emit('update:modelValue', stored.id);
            } catch (error) {
                this.$emit('failed', errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
        clear() {
            if (this.local) URL.revokeObjectURL(this.local);
            this.local = null;
            this.$emit('update:modelValue', null);
        },
    },
};
</script>

<style scoped>
.vm-branding-preview {
    height: 7rem;
    background: var(--bs-tertiary-bg);
}
</style>
