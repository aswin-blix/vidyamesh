<template>
    <component :is="to ? 'RouterLink' : 'div'" :to="to" class="card card-body vm-stat-card h-100">
        <span class="text-body-secondary small">{{ label }}</span>
        <span v-if="loading" class="vm-skeleton my-2" style="width: 60%; height: 1.75rem" />
        <span v-else class="vm-stat-value">{{ value }}</span>
        <span v-if="hint" class="small" :class="hintClass">{{ hint }}</span>
    </component>
</template>

<script>
/**
 * One number on a dashboard. Every card links to the detail behind it (spec, Section 8),
 * and its value always comes from the API.
 */
export default {
    name: 'StatCard',
    props: {
        label: { type: String, required: true },
        value: { type: [String, Number], default: null },
        hint: { type: String, default: null },
        tone: { type: String, default: 'muted', validator: (v) => ['muted', 'success', 'warning', 'danger'].includes(v) },
        to: { type: [String, Object], default: null },
        loading: { type: Boolean, default: false },
    },
    computed: {
        hintClass() {
            return this.tone === 'muted' ? 'text-body-secondary' : `text-${this.tone}`;
        },
    },
};
</script>
