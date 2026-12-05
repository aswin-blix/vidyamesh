<template>
    <header class="vm-page-header">
        <div>
            <h1>{{ title }}</h1>
            <p v-if="subtitle" class="text-body-secondary mb-0">{{ subtitle }}</p>
        </div>
        <div v-if="$slots.actions" class="d-flex flex-wrap gap-2">
            <slot name="actions" />
        </div>
    </header>
</template>

<script>
/** The title of a page and its main actions. */
export default {
    name: 'PageHeader',
    props: {
        title: { type: String, required: true },
        subtitle: { type: String, default: null },
    },
};
</script>
