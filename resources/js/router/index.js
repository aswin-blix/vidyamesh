import { createRouter, createWebHistory } from 'vue-router';
import { useSessionStore } from '@/stores/session';

const routes = [
    {
        path: '/',
        name: 'home',
        component: () => import('@/pages/HomePage.vue'),
        meta: { requiresAuth: true },
    },
    {
        path: '/access',
        name: 'access',
        component: () => import('@/pages/access/AccessPage.vue'),
        meta: { requiresAuth: true, permission: 'access.role.view' },
    },
    {
        path: '/no-access',
        name: 'forbidden',
        component: () => import('@/pages/ForbiddenPage.vue'),
    },
    {
        path: '/sign-in',
        name: 'sign-in',
        component: () => import('@/pages/auth/SignIn.vue'),
        meta: { guestOnly: true },
    },
    {
        path: '/reset-password',
        name: 'reset-password',
        component: () => import('@/pages/auth/ResetPassword.vue'),
    },
    {
        path: '/auth/handoff',
        name: 'handoff',
        component: () => import('@/pages/auth/HandoffLanding.vue'),
    },
    {
        path: '/status',
        name: 'system.status',
        component: () => import('@/pages/SystemStatus.vue'),
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFound.vue'),
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach(async (to) => {
    if (!to.meta.requiresAuth && !to.meta.guestOnly) {
        return true;
    }

    const session = useSessionStore();

    if (!session.checked) {
        try {
            await session.refresh();
        } catch {
            // The server is unreachable; the status page says why.
            return { name: 'system.status' };
        }
    }

    if (to.meta.requiresAuth && !session.signedIn) {
        return { name: 'sign-in', query: to.fullPath === '/' ? {} : { next: to.fullPath } };
    }

    if (to.meta.guestOnly && session.signedIn) {
        return { name: 'home' };
    }

    if (to.meta.permission && !session.can(to.meta.permission)) {
        return { name: 'forbidden' };
    }

    return true;
});

export default router;
