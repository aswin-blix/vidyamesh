<template>
    <Teleport to="body">
        <template v-if="open">
            <div class="vm-overlay" @click="$emit('close')" />
            <aside ref="panel" class="vm-drawer" role="dialog" aria-modal="true" :aria-labelledby="titleId" tabindex="-1">
                <div class="d-flex align-items-center justify-content-between px-3 border-bottom" style="height: var(--vm-topbar-height)">
                    <h2 :id="titleId" class="h6 mb-0">{{ title }}</h2>
                    <button type="button" class="btn-close" :aria-label="$t('common.close')" @click="$emit('close')" />
                </div>
                <div class="vm-drawer-body">
                    <slot />
                </div>
                <div v-if="$slots.footer" class="border-top p-3 d-flex gap-2">
                    <slot name="footer" />
                </div>
            </aside>
        </template>
    </Teleport>
</template>

<script>
import { trapFocus } from '@/utils/focusTrap';

let counter = 0;

/** A panel from the right edge, for editing a record without leaving the list. */
export default {
    name: 'AppDrawer',
    props: {
        open: { type: Boolean, default: false },
        title: { type: String, required: true },
    },
    emits: ['close'],
    data() {
        counter += 1;
        return { titleId: `vm-drawer-${counter}`, release: null };
    },
    watch: {
        open: {
            immediate: true,
            handler(value) {
                if (value) {
                    this.$nextTick(() => { this.release = trapFocus(this.$refs.panel, () => this.$emit('close')); });
                } else if (this.release) {
                    this.release();
                    this.release = null;
                }
            },
        },
    },
    beforeUnmount() {
        if (this.release) this.release();
    },
};
</script>
