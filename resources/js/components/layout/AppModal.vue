<template>
    <Teleport to="body">
        <template v-if="open">
            <div class="vm-overlay" @click="dismiss" />
            <div class="vm-modal" @click.self="dismiss">
                <div ref="panel" class="modal-content bg-white rounded-3 shadow" role="dialog" aria-modal="true" :aria-labelledby="titleId" tabindex="-1">
                    <div class="modal-header px-3 py-2 border-bottom">
                        <h2 :id="titleId" class="h6 mb-0">{{ title }}</h2>
                        <button type="button" class="btn-close" :aria-label="$t('common.close')" @click="dismiss" />
                    </div>
                    <div class="modal-body p-3">
                        <slot />
                    </div>
                    <div v-if="$slots.footer" class="modal-footer px-3 py-2 border-top d-flex justify-content-end gap-2">
                        <slot name="footer" />
                    </div>
                </div>
            </div>
        </template>
    </Teleport>
</template>

<script>
import { trapFocus } from '@/utils/focusTrap';

let counter = 0;

/** A dialog over the page. Esc and the backdrop close it unless `persistent`. */
export default {
    name: 'AppModal',
    props: {
        open: { type: Boolean, default: false },
        title: { type: String, required: true },
        persistent: { type: Boolean, default: false },
    },
    emits: ['close'],
    data() {
        counter += 1;
        return { titleId: `vm-modal-${counter}`, release: null };
    },
    watch: {
        open: {
            immediate: true,
            handler(value) {
                if (value) {
                    this.$nextTick(() => { this.release = trapFocus(this.$refs.panel, this.dismiss); });
                } else {
                    this.cleanup();
                }
            },
        },
    },
    beforeUnmount() {
        this.cleanup();
    },
    methods: {
        dismiss() {
            if (!this.persistent) this.$emit('close');
        },
        cleanup() {
            if (this.release) this.release();
            this.release = null;
        },
    },
};
</script>
