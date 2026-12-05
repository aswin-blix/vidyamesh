<template>
    <div class="text-center py-5 px-3">
        <AppIcon :name="icon" class="text-body-secondary mb-2" style="width: 2rem; height: 2rem" />
        <h2 class="h6 fw-semibold mb-1">{{ title }}</h2>
        <p v-if="text" class="text-body-secondary mb-3">{{ text }}</p>
        <slot />
    </div>
</template>

<script>
import AppIcon from '@/components/ui/AppIcon.vue';

/** Nothing to show yet, with what to do next in the slot. */
export default {
    name: 'EmptyState',
    components: { AppIcon },
    props: {
        title: { type: String, required: true },
        text: { type: String, default: null },
        icon: { type: String, default: 'inbox' },
    },
};
</script>
