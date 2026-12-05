<template>
    <div class="alert alert-danger d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
        <span>{{ message || $t('errors.generic') }}</span>
        <button v-if="retry" type="button" class="btn btn-sm btn-outline-danger" @click="$emit('retry')">{{ $t('common.retry') }}</button>
    </div>
</template>

<script>
/** Something failed to load; offers to try again. */
export default {
    name: 'ErrorState',
    props: {
        message: { type: String, default: null },
        retry: { type: Boolean, default: true },
    },
    emits: ['retry'],
};
</script>
