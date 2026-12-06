<template>
    <div class="mb-3">
        <span :id="`${id}-label`" class="form-label d-block">{{ label || $t('students.photo') }}</span>
        <div class="d-flex align-items-center gap-3">
            <div class="vm-student-photo border rounded d-flex align-items-center justify-content-center">
                <img v-if="preview" :src="preview" :alt="$t('students.photoOf', { name })" class="mw-100 mh-100">
                <AppIcon v-else name="user" class="text-body-secondary" />
            </div>
            <div>
                <label :for="id" class="btn btn-outline-primary btn-sm mb-0" :class="{ disabled: busy }">{{ modelValue ? $t('students.photoReplace') : $t('students.photoChoose') }}</label>
                <input :id="id" type="file" class="visually-hidden" accept="image/png,image/jpeg,image/webp" :aria-labelledby="`${id}-label`" :disabled="busy" @change="pick">
                <button v-if="modelValue" type="button" class="btn btn-link btn-sm text-danger" :disabled="busy" @click="clear">{{ $t('students.photoRemove') }}</button>
                <p class="form-text mb-0">{{ $t('students.photoHint') }}</p>
                <p v-if="busy" class="small text-body-secondary mb-0" role="status">{{ $t('schoolSetup.branding.uploading') }}</p>
                <p v-if="shownError" class="small text-danger mb-0" role="alert">{{ shownError }}</p>
            </div>
        </div>
    </div>
</template>

<script>
import { errorMessage } from '@/api/client';
import { uploadFile } from '@/api/files';
import { nextFieldId } from '@/components/form/fieldId';
import AppIcon from '@/components/ui/AppIcon.vue';

const MAX_BYTES = 2 * 1024 * 1024;

/** A person's photo: shows it, uploads a new one at once into `category` (a student's photo unless told), and hands back its file ID. */
export default {
    name: 'StudentPhoto',
    components: { AppIcon },
    props: {
        modelValue: { type: String, default: null },
        url: { type: String, default: null },
        name: { type: String, default: '' },
        error: { type: String, default: null },
        category: { type: String, default: 'students.photo' },
        label: { type: String, default: null },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId(), busy: false, local: null, localError: null };
    },
    computed: {
        preview() {
            return this.local || (this.modelValue ? this.url : null);
        },
        shownError() {
            return this.localError || this.error;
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
            this.localError = null;
            if (file.size > MAX_BYTES) {
                this.localError = this.$t('students.photoTooLarge');
                return;
            }
            this.busy = true;
            try {
                const stored = await uploadFile(this.category, file);
                if (this.local) URL.revokeObjectURL(this.local);
                this.local = URL.createObjectURL(file);
                this.$emit('update:modelValue', stored.id);
            } catch (error) {
                this.localError = errorMessage(error) || this.$t('errors.generic');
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
.vm-student-photo {
    width: 6rem;
    height: 7.5rem;
    background: var(--bs-tertiary-bg);
}
</style>
