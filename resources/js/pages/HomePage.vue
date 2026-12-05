<template>
    <div v-if="me">
        <PageHeader :title="$t('home.greeting', { name: me.name })" :subtitle="subtitle" />

        <PlatformDashboard v-if="active?.type === 'platform'" />

        <section v-if="links.length" :aria-labelledby="'home-links'">
            <h2 id="home-links" class="h6 text-body-secondary mb-3">{{ $t('home.whereToGo') }}</h2>
            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3">
                <div v-for="link in links" :key="link.name" class="col">
                    <RouterLink :to="{ name: link.name }" class="card card-body h-100 text-decoration-none vm-link-card">
                        <span class="d-flex align-items-center gap-2 fw-semibold">
                            <AppIcon :name="link.icon" /> {{ $t(link.title) }}
                        </span>
                        <small v-if="$te(`home.links.${link.name}`)" class="text-body-secondary mt-1">{{ $t(`home.links.${link.name}`) }}</small>
                    </RouterLink>
                </div>
            </div>
        </section>
        <EmptyState v-else :title="$t('home.nothingYet')" :text="$t('home.nothingYetHelp')" />
    </div>
</template>

<script>
import { mapState } from 'pinia';
import { defineAsyncComponent } from 'vue';
import { menuItems } from '@/app/navigation';
import { placeName } from '@/app/places';
import EmptyState from '@/components/feedback/EmptyState.vue';
import PageHeader from '@/components/layout/PageHeader.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';

/**
 * The first page after signing in: who you are, where you are, and the parts of
 * Vidyamesh your role here opens. On the console, the platform's figures come first (decision 77);
 * school dashboards come with the modules.
 */
export default {
    name: 'HomePage',
    components: {
        AppIcon,
        EmptyState,
        PageHeader,
        // Loaded only on the console.
        PlatformDashboard: defineAsyncComponent(() => import('@/pages/console/PlatformDashboard.vue')),
    },
    computed: {
        ...mapState(useSessionStore, { me: 'me', active: 'activeMembership' }),
        subtitle() {
            if (!this.active) return null;
            return `${this.$t(`home.memberTypes.${this.active.type}`)} · ${placeName(this.active, this.$t)}`;
        },
        links() {
            return menuItems(this.$router.getRoutes(), useSessionStore()).filter((item) => item.name !== 'home');
        },
    },
};
</script>
