<template>
    <div>
        <div class="nav nav-tabs mb-3" role="tablist" @keydown="onKeydown">
            <button
                v-for="tab in tabs"
                :id="`${id}-tab-${tab.key}`"
                :key="tab.key"
                type="button"
                class="nav-link"
                :class="{ active: tab.key === modelValue }"
                role="tab"
                :aria-selected="tab.key === modelValue"
                :aria-controls="`${id}-panel`"
                :tabindex="tab.key === modelValue ? 0 : -1"
                @click="$emit('update:modelValue', tab.key)"
            >
                {{ tab.label }}
            </button>
        </div>
        <div :id="`${id}-panel`" role="tabpanel" :aria-labelledby="`${id}-tab-${modelValue}`">
            <slot :name="modelValue" />
        </div>
    </div>
</template>

<script>
let counter = 0;

/** Tabs with arrow-key movement between them (WAI-ARIA tabs pattern). */
export default {
    name: 'AppTabs',
    props: {
        modelValue: { type: String, required: true },
        /** @type {{key: string, label: string}[]} */
        tabs: { type: Array, required: true },
    },
    emits: ['update:modelValue'],
    data() {
        counter += 1;
        return { id: `vm-tabs-${counter}` };
    },
    methods: {
        onKeydown(event) {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            const keys = this.tabs.map((t) => t.key);
            let index = keys.indexOf(this.modelValue);
            if (event.key === 'ArrowRight') index = (index + 1) % keys.length;
            if (event.key === 'ArrowLeft') index = (index - 1 + keys.length) % keys.length;
            if (event.key === 'Home') index = 0;
            if (event.key === 'End') index = keys.length - 1;
            this.$emit('update:modelValue', keys[index]);
            this.$nextTick(() => document.getElementById(`${this.id}-tab-${keys[index]}`)?.focus());
        },
    },
};
</script>
