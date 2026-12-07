<template>
    <div v-if="me" class="vm-shell" :class="{ 'vm-collapsed': ui.sidebarCollapsed, 'vm-drawer-open': ui.drawerOpen }">
        <a href="#vm-content" class="vm-skip-link btn btn-primary btn-sm" @click.prevent="skipToContent">{{ $t('shell.skipToContent') }}</a>

        <SideNav
            :items="items"
            :collapsed="ui.sidebarCollapsed"
            :place-name="placeName"
            :logo-url="logoUrl"
            :active-section="activeSection"
            :inert="isSmall && !ui.drawerOpen ? '' : null"
            @toggle-collapse="ui.toggleSidebar()"
        />
        <div v-if="ui.drawerOpen" class="vm-backdrop d-lg-none" @click="closeDrawer" />

        <div class="vm-main">
            <header class="vm-topbar">
                <button
                    type="button"
                    class="btn btn-light btn-sm d-lg-none"
                    aria-controls="vm-sidebar"
                    :aria-expanded="ui.drawerOpen"
                    :aria-label="$t('shell.openMenu')"
                    @click="openDrawer"
                >
                    <AppIcon name="menu" />
                </button>
                <AppBreadcrumbs class="flex-grow-1 min-w-0" />
                <div class="ms-auto d-flex align-items-center gap-2">
                    <!-- The year switcher arrives behind its feature flag (decision 52). -->
                    <GlobalSearch v-if="session.feature('search') && me.search?.length" :sources="me.search" />
                    <!-- The console belongs to no school, so it has no in-app notifications. -->
                    <NotificationBell v-if="session.feature('notifications') && session.activeMembership?.type !== 'platform'" />
                    <PlaceSwitcher :me="me" />
                    <ProfileMenu :me="me" />
                </div>
            </header>

            <div v-if="me.impersonation" class="alert alert-info rounded-0 border-0 border-bottom mb-0 px-4 d-flex flex-wrap align-items-center gap-2" role="status" data-test="support-banner">
                <span class="flex-grow-1">
                    <strong>{{ $t('auth.impersonation.banner', { name: me.name, by: me.impersonation.by || $t('auth.impersonation.someone') }) }}</strong>
                    {{ $t('auth.impersonation.minutesLeft', { minutes: minutesLeft }) }}
                    <span class="d-block small">{{ $t('auth.impersonation.reason', { reason: me.impersonation.reason }) }}</span>
                </span>
                <button type="button" class="btn btn-sm btn-primary" :disabled="exiting" @click="exitSupport">{{ $t('auth.impersonation.exit') }}</button>
            </div>

            <div v-if="me.two_factor_required && !me.two_factor_enabled" class="alert alert-warning rounded-0 border-0 border-bottom mb-0 px-4" role="status">
                {{ $t('account.twoFactor.requiredHere') }}
                <RouterLink :to="{ name: 'account' }" class="alert-link ms-1">{{ $t('shell.setUpNow') }}</RouterLink>
            </div>

            <div v-if="readOnly" class="alert alert-danger rounded-0 border-0 border-bottom mb-0 px-4" role="status">
                {{ $t('shell.readOnly') }}
            </div>
            <div v-else-if="graceEndsOn" class="alert alert-warning rounded-0 border-0 border-bottom mb-0 px-4" role="status">
                {{ $t('shell.grace', { date: formatDate(graceEndsOn) }) }}
                <RouterLink :to="{ name: 'subscription' }" class="alert-link ms-1">{{ $t('shell.seeSubscription') }}</RouterLink>
            </div>

            <main id="vm-content" ref="content" class="vm-content" tabindex="-1">
                <RouterView />
            </main>
        </div>
    </div>
</template>

<script>
import { mapState, mapStores } from 'pinia';
import { exitImpersonation } from '@/api/auth';
import { errorMessage } from '@/api/client';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { useUiStore } from '@/stores/ui';
import { trapFocus } from '@/utils/focusTrap';
import { formatDate } from '@/utils/format';
import { notifyError } from '@/utils/notify';
import { applyAccent } from '../branding';
import { menuItems } from '../navigation';
import { placeName } from '../places';
import AppBreadcrumbs from '../shell/AppBreadcrumbs.vue';
import GlobalSearch from '../shell/GlobalSearch.vue';
import NotificationBell from '../shell/NotificationBell.vue';
import PlaceSwitcher from '../shell/PlaceSwitcher.vue';
import ProfileMenu from '../shell/ProfileMenu.vue';
import SideNav from '../shell/SideNav.vue';

const SMALL = window.matchMedia('(max-width: 991.98px)');

/** The frame around every signed-in page: menu, top bar, and the page itself. */
export default {
    name: 'AppLayout',
    components: { AppBreadcrumbs, AppIcon, GlobalSearch, NotificationBell, PlaceSwitcher, ProfileMenu, SideNav },
    data() {
        return { isSmall: SMALL.matches, releaseFocus: null, now: Date.now(), clock: null, exiting: false };
    },
    computed: {
        ...mapState(useSessionStore, ['me', 'activeMembership']),
        ...mapStores(useUiStore),
        ui() {
            return this.uiStore;
        },
        session() {
            return useSessionStore();
        },
        items() {
            return menuItems(this.$router.getRoutes(), useSessionStore());
        },
        /** Suspended or leaving: staff can look but not change anything (decision 73). */
        readOnly() {
            return ['suspended', 'leaving'].includes(this.me?.workspace?.status);
        },
        /** In grace, people who see the subscription are told when the workspace becomes read-only. */
        graceEndsOn() {
            const subscription = this.me?.workspace?.subscription;
            return subscription?.status === 'grace' ? subscription.grace_ends_on : null;
        },
        /** Whole minutes left in a support session (decision 76), never below zero. */
        minutesLeft() {
            const until = Date.parse(this.me?.impersonation?.until ?? '');
            return Number.isNaN(until) ? 0 : Math.max(0, Math.ceil((until - this.now) / 60000));
        },
        /** The school's logo and colour belong to this address, and only to its school. */
        branding() {
            const school = this.session.workspace?.school;
            return school && school.id === this.activeMembership?.school?.id ? school.branding : null;
        },
        logoUrl() {
            return this.branding?.logo_url || null;
        },
        placeName() {
            return this.activeMembership ? placeName(this.activeMembership, this.$t) : null;
        },
        /** The top-level menu item a page belongs to: itself, or the first ancestor in the menu. */
        activeSection() {
            const names = this.items.map((i) => i.name);
            let route = this.$route.matched.at(-1);
            while (route) {
                // Home is every page's ancestor; it is lit only on itself.
                if (route.name === 'home') return this.$route.name === 'home' ? 'home' : null;
                if (names.includes(route.name)) return route.name;
                const parent = route.meta.parent;
                route = parent ? this.$router.getRoutes().find((r) => r.name === parent) : null;
            }
            return null;
        },
    },
    watch: {
        'branding.accent': {
            immediate: true,
            handler(accent) {
                applyAccent(accent);
            },
        },
        $route: {
            immediate: true,
            handler(route) {
                this.closeDrawer();
                document.title = route.meta.title ? `${this.$t(route.meta.title)} · ${this.$t('auth.productName')}` : this.$t('auth.productName');
            },
        },
    },
    mounted() {
        SMALL.addEventListener('change', this.onResize);
        // The workspace says which logo and colour this address shows; a failure leaves the defaults.
        this.session.loadWorkspace().catch(() => {});
        this.clock = window.setInterval(() => { this.now = Date.now(); }, 15000);
    },
    beforeUnmount() {
        SMALL.removeEventListener('change', this.onResize);
        window.clearInterval(this.clock);
        this.releaseFocus?.();
    },
    methods: {
        formatDate,
        onResize(event) {
            this.isSmall = event.matches;
            if (!event.matches) this.closeDrawer();
        },
        openDrawer() {
            this.ui.drawerOpen = true;
            this.$nextTick(() => {
                this.releaseFocus = trapFocus(document.getElementById('vm-sidebar'), () => this.closeDrawer(true));
            });
        },
        closeDrawer(returnFocus = false) {
            if (!this.ui.drawerOpen) return;
            this.ui.drawerOpen = false;
            this.releaseFocus?.();
            this.releaseFocus = null;
            if (returnFocus) this.$el.querySelector('[aria-controls="vm-sidebar"]')?.focus();
        },
        /** Ends the support session and goes back to the console. */
        async exitSupport() {
            this.exiting = true;
            try {
                window.location.assign(await exitImpersonation());
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
                this.exiting = false;
            }
        },
        skipToContent() {
            this.$refs.content.focus();
        },
    },
};
</script>
