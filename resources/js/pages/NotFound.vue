<template>
    <main class="container py-5 text-center" style="max-width: 560px">
        <h1 class="h3">{{ $t('notFound.title') }}</h1>
        <p class="text-body-secondary">{{ $t('notFound.text') }}</p>
        <RouterLink :to="{ name: 'system.status' }" class="btn btn-primary">
            {{ $t('common.backHome') }}
        </RouterLink>
    </main>
</template>

<script>
export default {
    name: 'NotFound',
};
</script>
