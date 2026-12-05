<template>
    <div role="status" :aria-label="$t('common.loading')">
        <div v-for="n in rows" :key="n" class="d-flex gap-3 mb-3">
            <span class="vm-skeleton flex-grow-1" :style="{ maxWidth: `${60 + ((n * 17) % 40)}%` }" />
        </div>
    </div>
</template>

<script>
/** Skeleton lines while data loads (spec, Section 9). */
export default {
    name: 'LoadingState',
    props: {
        rows: { type: Number, default: 3 },
    },
};
</script>
