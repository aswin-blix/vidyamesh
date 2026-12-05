<template>
    <EmptyState icon="shield" :title="$t('forbidden.title')" :text="$t('forbidden.text')">
        <RouterLink :to="{ name: 'home' }" class="btn btn-outline-primary btn-sm">{{ $t('common.backHome') }}</RouterLink>
    </EmptyState>
</template>

<script>
import EmptyState from './EmptyState.vue';

/** Shown in place of a page or section the person's role does not include. */
export default {
    name: 'NoPermission',
    components: { EmptyState },
};
</script>
