import { defineStore } from 'pinia';

const COLLAPSED_KEY = 'vidyamesh.sidebar.collapsed';

/** Screen-wide state that several components share: the sidebar and the open confirm dialog. */
export const useUiStore = defineStore('ui', {
    state: () => ({
        /** Wide screens: the sidebar shows icons only. Remembered in this browser. */
        sidebarCollapsed: window.localStorage.getItem(COLLAPSED_KEY) === '1',
        /** Small screens: the sidebar is open over the page. */
        drawerOpen: false,
        /** @type {{title: string, message: string, confirmLabel: string, danger: boolean, resolve: (ok: boolean) => void}|null} */
        confirmation: null,
    }),

    actions: {
        toggleSidebar() {
            this.sidebarCollapsed = !this.sidebarCollapsed;
            window.localStorage.setItem(COLLAPSED_KEY, this.sidebarCollapsed ? '1' : '0');
        },

        ask(options) {
            // A second question answers the first with "no".
            this.confirmation?.resolve(false);

            return new Promise((resolve) => {
                this.confirmation = { danger: false, ...options, resolve };
            });
        },

        answer(ok) {
            const pending = this.confirmation;
            this.confirmation = null;
            pending?.resolve(ok);
        },
    },
});
