import { createRouter, createWebHistory } from 'vue-router';
import LoginView from '@/views/auth/LoginView.vue';
import DashboardView from '@/views/dashboard/DashboardView.vue';
import MembersView from '@/views/members/MembersView.vue';
import MonthlyPoolView from '@/views/pool/MonthlyPoolView.vue';
import CashAdvanceView from '@/views/cash-advance/CashAdvanceView.vue';
import ComingSoonView from '@/views/common/ComingSoonView.vue';

const routes = [
    {
        path: '/',
        redirect: '/dashboard',
    },
    {
        path: '/login',
        name: 'login',
        component: LoginView,
        meta: { guestOnly: true },
    },
    {
        path: '/dashboard',
        name: 'dashboard',
        component: DashboardView,
        meta: { requiresAuth: true },
    },
    {
        path: '/members',
        name: 'members',
        component: MembersView,
        meta: { requiresAuth: true },
    },
    {
        path: '/pool',
        name: 'pool',
        component: MonthlyPoolView,
        meta: { requiresAuth: true },
    },
    {
        path: '/cash-advance',
        name: 'cash-advance',
        component: CashAdvanceView,
        meta: { requiresAuth: true },
    },
    {
        path: '/expenses',
        name: 'expenses',
        component: ComingSoonView,
        props: {
            title: 'Daily Kharch & Expense Split',
            description: 'Daily expense logging and automated per-head split module is scheduled next.',
        },
        meta: { requiresAuth: true },
    },
    {
        path: '/settlements',
        name: 'settlements',
        component: ComingSoonView,
        props: {
            title: 'Debt Simplifier & UPI Settlement',
            description: 'Automated monthly settlement and UPI QR payout module is scheduled next.',
        },
        meta: { requiresAuth: true },
    },
    // Legacy URL redirects
    { path: '/user', redirect: '/members' },
    { path: '/monthly-pool', redirect: '/pool' },
    { path: '/cash-advances', redirect: '/cash-advance' },
    { path: '/spa', redirect: '/dashboard' },
    { path: '/spa/:pathMatch(.*)*', redirect: (to) => `/${Array.isArray(to.params.pathMatch) ? to.params.pathMatch.join('/') : (to.params.pathMatch || 'dashboard')}` },
    {
        path: '/:pathMatch(.*)*',
        redirect: '/dashboard',
    },
];

const router = createRouter({
    history: createWebHistory(),
    routes,
});

router.beforeEach((to, from, next) => {
    const token = localStorage.getItem('flat_kharch_token');

    if (to.meta.requiresAuth && !token) {
        return next({ name: 'login' });
    }

    if (to.meta.guestOnly && token) {
        return next({ name: 'dashboard' });
    }

    next();
});

export default router;
