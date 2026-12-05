<template>
    <RouterView />
    <ConfirmDialog />
</template>

<script>
import ConfirmDialog from '@/components/feedback/ConfirmDialog.vue';

export default {
    name: 'App',
    components: { ConfirmDialog },
};
</script>
