import { defineStore } from 'pinia';
import { fetchMe, fetchWorkspace, signOut } from '@/api/auth';

/** Who is signed in, and which workspace this address belongs to. Shared by every screen. */
export const useSessionStore = defineStore('session', {
    state: () => ({
        /** @type {import('@/api/auth').Me|null} */
        me: null,
        workspace: null,
        checked: false,
    }),

    getters: {
        signedIn: (state) => state.me !== null,
        activeMembership: (state) => state.me?.memberships.find((m) => m.id === state.me.active_membership) ?? null,
        /**
         * Whether the person may do this here; given a list, any one of them. The server decides;
         * this only shapes the screen.
         */
        can: (state) => (permission) => [].concat(permission).some((p) => Boolean(state.me?.permissions?.includes(p))),
        /** Whether a feature that is built in steps is switched on (config/features.php). */
        feature: (state) => (name) => Boolean(state.me?.features?.[name]),
    },

    actions: {
        async loadWorkspace() {
            if (!this.workspace) {
                this.workspace = await fetchWorkspace();
            }

            return this.workspace;
        },

        /** After the school changes its name, logo or colour (decision 78). */
        async reloadWorkspace() {
            this.workspace = await fetchWorkspace();
            await this.refresh();

            return this.workspace;
        },

        /** Asks the server who is signed in. A 401 simply means nobody. */
        async refresh() {
            try {
                this.me = await fetchMe();
            } catch (error) {
                if (![401, 403].includes(error.response?.status)) {
                    throw error;
                }
                this.me = null;
            } finally {
                this.checked = true;
            }

            return this.me;
        },

        setMe(me) {
            this.me = me;
            this.checked = true;
        },

        /** The server ended the session (signed out elsewhere, or idle too long). */
        ended() {
            this.me = null;
            this.checked = true;
        },

        async signOut() {
            try {
                await signOut();
            } finally {
                this.me = null;
            }
        },
    },
});
