<template>
    <AppModal :open="open" :title="title" @close="$emit('close')">
        <form :id="formId" novalidate @submit.prevent="submit">
            <p class="small text-body-secondary">{{ help }}</p>
            <FormErrors :errors="errors" />
            <slot name="before" />
            <div class="d-flex gap-2 mb-2">
                <button type="button" class="btn btn-link btn-sm p-0" :disabled="!free.length" @click="chosen = free.map((i) => i.key)">{{ $t('usualPicker.all') }}</button>
                <span aria-hidden="true">·</span>
                <button type="button" class="btn btn-link btn-sm p-0" :disabled="!chosen.length" @click="chosen = []">{{ $t('usualPicker.none') }}</button>
            </div>
            <div class="vm-usual-list border rounded p-2">
                <fieldset v-for="group in groups" :key="group.name" class="mb-2">
                    <legend v-if="group.name" class="fs-6 fw-semibold mb-1">{{ group.name }}</legend>
                    <div v-for="item in group.items" :key="item.key" class="form-check">
                        <input :id="`${formId}-${item.key}`" v-model="chosen" class="form-check-input" type="checkbox" :value="item.key" :disabled="item.taken">
                        <label class="form-check-label d-flex flex-wrap align-items-center gap-2" :for="`${formId}-${item.key}`">
                            <span v-if="item.colour" class="d-inline-block rounded-circle border" :style="{ width: '0.9rem', height: '0.9rem', background: item.colour }" aria-hidden="true" />
                            <span>{{ item.label }}</span>
                            <span v-if="item.detail" class="small text-body-secondary">{{ item.detail }}</span>
                            <span v-if="item.taken" class="badge text-bg-light">{{ $t('usualPicker.taken') }}</span>
                            <span v-else-if="item.fills" class="badge text-bg-info">{{ $t('usualPicker.fills') }}</span>
                        </label>
                    </div>
                </fieldset>
            </div>
        </form>
        <template #footer>
            <button type="submit" :form="formId" class="btn btn-primary" :disabled="busy || !chosen.length">{{ $t('usualPicker.add', { count: chosen.length }, chosen.length) }}</button>
            <button type="button" class="btn btn-outline-secondary" @click="$emit('close')">{{ $t('common.cancel') }}</button>
        </template>
    </AppModal>
</template>

<script>
import FormErrors from '@/components/form/FormErrors.vue';
import AppModal from '@/components/layout/AppModal.vue';

let counter = 0;

/**
 * Ticking the usual items of a list to add them in one step (decision 91): streams, houses,
 * subjects or holidays. Items the school already has are shown, marked, and cannot be ticked.
 * `items`: [{ key, label, detail?, colour?, group?, taken, fills? }]; `fills` marks one that only fills in
 * what the school's item of that name left empty. The `before` slot goes above the list.
 */
export default {
    name: 'UsualPicker',
    components: { AppModal, FormErrors },
    props: {
        open: { type: Boolean, default: false },
        title: { type: String, required: true },
        help: { type: String, required: true },
        items: { type: Array, required: true },
        busy: { type: Boolean, default: false },
        errors: { type: Object, default: () => ({}) },
        /** Tick every item not yet there when the dialog opens; otherwise none. */
        preselect: { type: Boolean, default: false },
    },
    emits: ['add', 'close'],
    data() {
        counter += 1;
        return { formId: `vm-usual-${counter}`, chosen: [] };
    },
    computed: {
        free() {
            return this.items.filter((i) => !i.taken);
        },
        groups() {
            const groups = [];
            for (const item of this.items) {
                const name = item.group ?? '';
                let group = groups.find((g) => g.name === name);
                if (!group) groups.push((group = { name, items: [] }));
                group.items.push(item);
            }
            return groups;
        },
    },
    watch: {
        open(open) {
            if (open) this.reset();
        },
        items() {
            if (this.open) this.reset();
        },
    },
    methods: {
        reset() {
            this.chosen = this.preselect ? this.free.map((i) => i.key) : [];
        },
        submit() {
            if (this.chosen.length) this.$emit('add', [...this.chosen]);
        },
    },
};
</script>

<style scoped>
.vm-usual-list {
    max-height: 40vh;
    overflow-y: auto;
}
</style>
