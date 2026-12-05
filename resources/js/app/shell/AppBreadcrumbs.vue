<template>
    <nav v-if="trail.length > 1" :aria-label="$t('shell.breadcrumbs')" class="d-none d-md-block text-truncate">
        <ol class="breadcrumb mb-0 small flex-nowrap">
            <li v-for="(crumb, i) in trail" :key="crumb.name" class="breadcrumb-item text-truncate" :class="{ active: i === trail.length - 1 }" :aria-current="i === trail.length - 1 ? 'page' : null">
                <RouterLink v-if="i < trail.length - 1" :to="{ name: crumb.name }">{{ $t(crumb.title) }}</RouterLink>
                <template v-else>{{ $t(crumb.title) }}</template>
            </li>
        </ol>
    </nav>
</template>

<script>
import { breadcrumbs } from '../navigation';

/** Where this page sits: Home › Roles and access. */
export default {
    name: 'AppBreadcrumbs',
    computed: {
        trail() {
            return breadcrumbs(this.$router, this.$route);
        },
    },
};
</script>
