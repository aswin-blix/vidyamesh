<template>
    <aside id="vm-sidebar" ref="sidebar" class="vm-sidebar" :aria-label="$t('shell.menu')">
        <RouterLink :to="{ name: 'home' }" class="vm-brand">
            <img v-if="logoUrl" :src="logoUrl" alt="" class="vm-brand-logo">
            <span v-else class="vm-brand-mark" aria-hidden="true">V</span>
            <span class="vm-brand-name text-truncate">{{ placeName || $t('auth.productName') }}</span>
        </RouterLink>
        <nav class="vm-nav">
            <ul class="list-unstyled mb-0 d-grid gap-1">
                <li v-for="item in items" :key="item.name">
                    <RouterLink
                        :to="{ name: item.name }"
                        class="vm-nav-link"
                        :class="{ 'vm-active': activeSection === item.name }"
                        :title="collapsed ? $t(item.title) : null"
                    >
                        <AppIcon :name="item.icon" />
                        <span class="vm-nav-label">{{ $t(item.title) }}</span>
                    </RouterLink>
                </li>
            </ul>
        </nav>
        <button type="button" class="btn btn-link vm-collapse-toggle d-none d-lg-flex" :aria-pressed="collapsed" @click="$emit('toggle-collapse')">
            <AppIcon :name="collapsed ? 'chevronRight' : 'chevronLeft'" />
            <span class="vm-nav-label">{{ $t(collapsed ? 'shell.expand' : 'shell.collapse') }}</span>
        </button>
    </aside>
</template>

<script>
import AppIcon from '@/components/ui/AppIcon.vue';

/** The menu down the left side. Collapses to icons on wide screens; a drawer on small ones. */
export default {
    name: 'SideNav',
    components: { AppIcon },
    props: {
        items: { type: Array, required: true },
        collapsed: { type: Boolean, default: false },
        placeName: { type: String, default: null },
        /** The school's logo, when it has one (decision 78). */
        logoUrl: { type: String, default: null },
        /** The menu item this page belongs to, for pages below it. */
        activeSection: { type: String, default: null },
    },
    emits: ['toggle-collapse'],
};
</script>
