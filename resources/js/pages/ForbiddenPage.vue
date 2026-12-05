<template>
    <main class="container py-5" style="max-width: 560px">
        <h1 class="h4">{{ $t('forbidden.title') }}</h1>
        <p class="text-body-secondary">{{ $t('forbidden.text') }}</p>
        <RouterLink :to="{ name: 'home' }" class="btn btn-outline-primary btn-sm">{{ $t('common.backHome') }}</RouterLink>
    </main>
</template>

<script>
export default {
    name: 'ForbiddenPage',
};
</script>
