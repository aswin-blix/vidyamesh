import { createRouter, createWebHistory } from 'vue-router';

const routes = [
    {
        path: '/',
        name: 'system.status',
        component: () => import('@/pages/SystemStatus.vue'),
    },
    {
        path: '/:pathMatch(.*)*',
        name: 'not-found',
        component: () => import('@/pages/NotFound.vue'),
    },
];

export default createRouter({
    history: createWebHistory(),
    routes,
});
