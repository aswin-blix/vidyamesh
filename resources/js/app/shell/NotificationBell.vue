<template>
    <AppDropdown button-class="btn btn-light btn-sm position-relative" :aria-label="label" end>
        <template #button>
            <AppIcon name="bell" />
            <span v-if="unread > 0" class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-danger" aria-hidden="true">
                {{ unread > 99 ? '99+' : unread }}
            </span>
        </template>
        <div class="vm-bell">
            <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom" data-keep-open>
                <h2 class="h6 mb-0">{{ $t('notifications.title') }}</h2>
                <button v-if="unread > 0" type="button" class="btn btn-link btn-sm p-0" @click="readAll">{{ $t('notifications.markAllRead') }}</button>
            </div>
            <div v-if="loading && !items.length" class="px-3 py-4 text-center text-body-secondary small">{{ $t('common.loading') }}</div>
            <div v-else-if="error" class="px-3 py-4 text-center text-danger small" role="alert">{{ $t('notifications.loadFailed') }}</div>
            <div v-else-if="!items.length" class="px-3 py-4 text-center text-body-secondary small">{{ $t('notifications.empty') }}</div>
            <ul v-else class="list-unstyled mb-0 vm-bell-list">
                <li v-for="item in items" :key="item.id">
                    <button type="button" class="dropdown-item text-wrap py-2" :class="{ 'vm-unread': !item.read_at }" @click="openItem(item)">
                        <span class="d-block fw-semibold small">{{ item.title }}</span>
                        <span v-if="item.body" class="d-block small text-body-secondary">{{ item.body }}</span>
                        <span class="d-block small text-body-tertiary">{{ formatDateTime(item.created_at) }}</span>
                    </button>
                </li>
            </ul>
            <div v-if="nextCursor" class="border-top text-center py-1" data-keep-open>
                <button type="button" class="btn btn-link btn-sm" :disabled="loading" @click="loadMore">{{ $t('notifications.older') }}</button>
            </div>
        </div>
    </AppDropdown>
</template>

<script>
import { fetchNotifications, fetchUnreadCount, markAllNotificationsRead, markNotificationRead } from '@/api/messaging';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { formatDateTime } from '@/utils/format';
import { listenForNotifications } from '@/utils/realtime';

/** How often the unread count is asked for while the page is visible: every minute, or every five with a live socket (decision 68). */
const POLL_MS = 60_000;
const LIVE_POLL_EVERY = 5;

/** The bell: the person's own messages in this school, newest first. */
export default {
    name: 'NotificationBell',
    components: { AppDropdown, AppIcon },
    data() {
        return { unread: 0, items: [], nextCursor: null, loading: false, error: false, timer: null, live: false, ticks: 0, disconnect: null, unmounted: false };
    },
    computed: {
        label() {
            return this.unread > 0 ? this.$t('notifications.labelUnread', { count: this.unread }) : this.$t('notifications.title');
        },
    },
    mounted() {
        this.load();
        this.timer = window.setInterval(this.tick, POLL_MS);
        document.addEventListener('visibilitychange', this.poll);
        this.connect();
    },
    beforeUnmount() {
        this.unmounted = true;
        window.clearInterval(this.timer);
        document.removeEventListener('visibilitychange', this.poll);
        this.disconnect?.();
    },
    methods: {
        formatDateTime,

        async load() {
            this.loading = true;
            this.error = false;
            try {
                const result = await fetchNotifications();
                this.items = result.data;
                this.unread = result.meta.unread;
                this.nextCursor = result.meta.next_cursor;
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },

        async loadMore() {
            this.loading = true;
            try {
                const result = await fetchNotifications({ cursor: this.nextCursor });
                this.items.push(...result.data);
                this.nextCursor = result.meta.next_cursor;
            } catch {
                this.error = true;
            } finally {
                this.loading = false;
            }
        },

        async connect() {
            try {
                const disconnect = await listenForNotifications({
                    onNotification: () => this.load(),
                    onStateChange: (connected) => {
                        this.live = connected;
                    },
                });
                if (this.unmounted) disconnect?.();
                else this.disconnect = disconnect;
            } catch {
                // No live updates; polling carries on.
            }
        },

        tick() {
            this.ticks += 1;
            if (!this.live || this.ticks % LIVE_POLL_EVERY === 0) this.poll();
        },

        /** A new message since the last look reloads the list. */
        async poll() {
            if (document.hidden) return;
            try {
                const unread = await fetchUnreadCount();
                if (unread !== this.unread) await this.load();
            } catch {
                // The next poll tries again; the bell keeps what it has.
            }
        },

        async openItem(item) {
            if (!item.read_at) {
                try {
                    Object.assign(item, await markNotificationRead(item.id));
                    this.unread = Math.max(0, this.unread - 1);
                } catch {
                    // Opening the link still helps; the item stays unread.
                }
            }
            if (item.link) this.$router.push(item.link);
        },

        async readAll() {
            try {
                await markAllNotificationsRead();
                const now = new Date().toISOString();
                this.items.forEach((item) => {
                    item.read_at ??= now;
                });
                this.unread = 0;
            } catch {
                this.error = true;
            }
        },
    },
};
</script>

<style scoped>
.vm-bell {
    width: min(24rem, calc(100vw - 2rem));
}
.vm-bell-list {
    max-height: 26rem;
    overflow-y: auto;
}
.vm-unread {
    background: var(--bs-primary-bg-subtle);
}
</style>
