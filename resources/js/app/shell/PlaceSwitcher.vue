<template>
    <AppDropdown v-if="me.memberships.length > 1" button-class="btn btn-light btn-sm d-flex align-items-center gap-2 text-truncate" :aria-label="$t('shell.switchPlace')" end>
        <template #button>
            <AppIcon name="swap" />
            <span class="d-none d-sm-inline text-truncate" style="max-width: 14rem">{{ current }}</span>
        </template>
        <h2 class="dropdown-header">{{ $t('shell.yourPlaces') }}</h2>
        <button
            v-for="membership in me.memberships"
            :key="membership.id"
            type="button"
            class="dropdown-item d-flex justify-content-between align-items-center gap-3"
            :class="{ active: membership.id === me.active_membership }"
            :aria-current="membership.id === me.active_membership ? 'true' : null"
            :disabled="busy || (membership.id !== me.active_membership && !membership.host)"
            @click="choose(membership)"
        >
            <span>
                <span class="d-block">{{ placeName(membership) }}</span>
                <small :class="membership.id === me.active_membership ? '' : 'text-body-secondary'">{{ $t(`home.memberTypes.${membership.type}`) }}</small>
            </span>
            <AppIcon v-if="membership.id === me.active_membership" name="check" />
        </button>
    </AppDropdown>
    <span v-else class="small text-body-secondary d-none d-sm-inline text-truncate">{{ current }}</span>
</template>

<script>
import { startHandoff, switchMembership } from '@/api/auth';
import { errorMessage } from '@/api/client';
import AppDropdown from '@/components/ui/AppDropdown.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useSessionStore } from '@/stores/session';
import { notifyError } from '@/utils/notify';
import { placeName } from '../places';

/**
 * Moves between the person's schools and roles. On the same address the role
 * changes in place; another school's address is opened with a one-time handoff.
 */
export default {
    name: 'PlaceSwitcher',
    components: { AppDropdown, AppIcon },
    props: {
        me: { type: Object, required: true },
    },
    data() {
        return { busy: false };
    },
    computed: {
        current() {
            const active = this.me.memberships.find((m) => m.id === this.me.active_membership);
            return active ? this.placeName(active) : '';
        },
    },
    methods: {
        placeName(membership) {
            return placeName(membership, this.$t);
        },
        async choose(membership) {
            if (membership.id === this.me.active_membership) return;
            this.busy = true;
            try {
                if (membership.host === window.location.hostname) {
                    useSessionStore().setMe(await switchMembership(membership.id));
                    // What this role may see differs; start again from the home page.
                    await this.$router.replace({ name: 'home' });
                } else {
                    window.location.assign(await startHandoff(membership.id));
                }
            } catch (error) {
                notifyError(errorMessage(error) || this.$t('errors.generic'));
            } finally {
                this.busy = false;
            }
        },
    },
};
</script>
