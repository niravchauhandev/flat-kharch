import { createRouter, createWebHistory } from 'vue-router';
import LoginView from '@/views/auth/LoginView.vue';
import DashboardView from '@/views/dashboard/DashboardView.vue';
import MembersView from '@/views/members/MembersView.vue';
import MonthlyPoolView from '@/views/pool/MonthlyPoolView.vue';
import CashAdvanceView from '@/views/cash-advance/CashAdvanceView.vue';
import ExpensesView from '@/views/expenses/ExpensesView.vue';
import MealPollView from '@/views/meal-poll/MealPollView.vue';
import ChoresView from '@/views/chores/ChoresView.vue';
import FixedBillsView from '@/views/fixed-bills/FixedBillsView.vue';
import GroceryView from '@/views/grocery/GroceryView.vue';
import LeaveView from '@/views/leave/LeaveView.vue';
import RoomRulesView from '@/views/room-rules/RoomRulesView.vue';
import ReportsView from '@/views/reports/ReportsView.vue';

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
        component: ExpensesView,
        meta: { requiresAuth: true },
    },
    {
        path: '/meal-poll',
        name: 'meal-poll',
        component: MealPollView,
        meta: { requiresAuth: true },
    },
    {
        path: '/chores',
        name: 'chores',
        component: ChoresView,
        meta: { requiresAuth: true },
    },
    {
        path: '/fixed-bills',
        name: 'fixed-bills',
        component: FixedBillsView,
        meta: { requiresAuth: true },
    },
    {
        path: '/grocery',
        name: 'grocery',
        component: GroceryView,
        meta: { requiresAuth: true },
    },
    {
        path: '/inventory',
        redirect: '/grocery',
    },
    {
        path: '/leave',
        name: 'leave',
        component: LeaveView,
        meta: { requiresAuth: true },
    },
    {
        path: '/leaves',
        redirect: '/leave',
    },
    {
        path: '/room-rules',
        name: 'room-rules',
        component: RoomRulesView,
        meta: { requiresAuth: true },
    },
    {
        path: '/reports',
        name: 'reports',
        component: ReportsView,
        meta: { requiresAuth: true },
    },
    {
        path: '/report',
        redirect: '/reports',
    },
    // Legacy URL redirects
    { path: '/user', redirect: '/members' },
    { path: '/monthly-pool', redirect: '/pool' },
    { path: '/cash-advances', redirect: '/cash-advance' },
    { path: '/expense', redirect: '/expenses' },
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
