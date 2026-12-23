import initApp from "~/layout";
import {createRouter, createWebHistory} from "vue-router";
import useAdminRoutes from "~/components/Admin/routes.js";
import DashboardWrapper from "~/components/DashboardWrapper.vue";
import useStationsRoutes from "~/components/Stations/routes.js";

initApp(DashboardWrapper, async (vueApp) => {
    const router = createRouter({
        history: createWebHistory('/'),
        scrollBehavior(to, _from, savedPosition) {
            if (savedPosition) {
                return savedPosition;
            }
            if (to.hash) {
                return { el: to.hash };
            }
            return { top: 0 };
        },
        routes: [
            {
                path: '/dashboard',
                component: () => import('~/components/Dashboard.vue'),
                name: 'dashboard'
            },
            {
                path: '/profile',
                component: () => import('~/components/Account.vue'),
                name: 'profile:index'
            },
            ...useAdminRoutes(),
            ...useStationsRoutes()
        ],
        scrollBehavior(to, from, savedPosition) {
            if (savedPosition) {
                return savedPosition
            } else {
                return {top: 0}
            }
        },
    });

    router.onError((err, to) => {
        const msg = String(err?.message ?? err ?? '');
        if (msg.includes('Failed to fetch dynamically imported module') || msg.includes('Importing a module script failed') || msg.includes('ChunkLoadError')) {
            const target = to?.fullPath || window.location.pathname;
            const key = `mcast_chunk_retry:${target}`;
            if (!sessionStorage.getItem(key)) {
                sessionStorage.setItem(key, '1');
                window.location.assign(target);
            } else {
                sessionStorage.removeItem(key);
            }
        }
    });

    vueApp.use(router);
});

