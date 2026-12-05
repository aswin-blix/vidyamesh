<template>
    <div class="mb-3">
        <span :id="`${id}-label`" class="form-label d-block">{{ label }}</span>
        <div
            class="vm-dropzone"
            :class="{ 'vm-dragging': dragging }"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <AppIcon name="upload" class="text-body-secondary mb-2" style="width: 1.75rem; height: 1.75rem" />
            <p class="mb-2">{{ $t('form.upload.drop') }}</p>
            <label :for="id" class="btn btn-outline-primary btn-sm mb-0">{{ $t('form.upload.choose') }}</label>
            <input :id="id" ref="input" type="file" class="visually-hidden" :accept="accept" :multiple="multiple" :aria-labelledby="`${id}-label`" @change="onPick">
            <p class="form-text mb-0 mt-2">{{ $t('form.upload.limits', { size: formatBytes(maxBytes), types: accept || $t('form.upload.anyType') }) }}</p>
        </div>
        <ul v-if="modelValue.length" class="list-group mt-2">
            <li v-for="(file, index) in modelValue" :key="`${file.name}-${index}`" class="list-group-item d-flex justify-content-between align-items-center">
                <span class="text-truncate">{{ file.name }} <small class="text-body-secondary">({{ formatBytes(file.size) }})</small></span>
                <button type="button" class="btn btn-sm btn-link text-danger" :aria-label="$t('form.upload.remove', { name: file.name })" @click="remove(index)">
                    <AppIcon name="close" />
                </button>
            </li>
        </ul>
        <div v-if="shownError" class="text-danger small mt-1" role="alert">{{ shownError }}</div>
    </div>
</template>

<script>
import AppIcon from '@/components/ui/AppIcon.vue';
import { formatBytes } from '@/utils/format';
import { nextFieldId } from './fieldId';

/**
 * Picks files by button or drag and drop, and checks type and size before upload.
 * v-model is an array of File. The page sends them with its own API call; the
 * server checks again.
 */
export default {
    name: 'FileUploader',
    components: { AppIcon },
    props: {
        modelValue: { type: Array, default: () => [] },
        label: { type: String, required: true },
        /** For example '.pdf,.jpg,.png' or 'image/*' */
        accept: { type: String, default: '' },
        maxBytes: { type: Number, default: 5 * 1024 * 1024 },
        multiple: { type: Boolean, default: false },
        error: { type: String, default: null },
    },
    emits: ['update:modelValue'],
    data() {
        return { id: nextFieldId(), dragging: false, localError: null };
    },
    computed: {
        shownError() {
            return this.localError || this.error;
        },
    },
    methods: {
        formatBytes,
        onPick(event) {
            this.add([...event.target.files]);
            event.target.value = '';
        },
        onDrop(event) {
            this.dragging = false;
            this.add([...event.dataTransfer.files]);
        },
        allowed(file) {
            if (!this.accept) return true;
            return this.accept.split(',').map((t) => t.trim().toLowerCase()).some((type) => (
                type.startsWith('.') ? file.name.toLowerCase().endsWith(type)
                    : type.endsWith('/*') ? file.type.startsWith(type.slice(0, -1)) : file.type === type
            ));
        },
        add(files) {
            this.localError = null;
            const accepted = [];
            for (const file of files) {
                if (!this.allowed(file)) {
                    this.localError = this.$t('form.upload.wrongType', { name: file.name });
                } else if (file.size > this.maxBytes) {
                    this.localError = this.$t('form.upload.tooBig', { name: file.name, size: formatBytes(this.maxBytes) });
                } else {
                    accepted.push(file);
                }
            }
            if (!accepted.length) return;
            this.$emit('update:modelValue', this.multiple ? [...this.modelValue, ...accepted] : accepted.slice(0, 1));
        },
        remove(index) {
            this.$emit('update:modelValue', this.modelValue.filter((_, i) => i !== index));
        },
    },
};
</script>
