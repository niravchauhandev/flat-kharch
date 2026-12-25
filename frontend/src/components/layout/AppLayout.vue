<template>
  <div class="min-h-screen bg-[#F5F7F8] text-slate-900 flex">
    <!-- Desktop Left Sidebar (lg+) -->
    <aside
      class="hidden lg:flex fixed inset-y-0 left-0 z-40 w-[264px] bg-white border-r border-[#E6ECF0] flex-col justify-between"
    >
      <div>
        <!-- Brand Header -->
        <div class="h-[72px] flex items-center gap-3 px-6 border-b border-[#E6ECF0]">
          <div class="w-10 h-10 rounded-xl bg-white p-1 flex items-center justify-center border border-[#E6ECF0] shadow-xs shrink-0">
            <BrandLogo variant="icon" :size="32" class="w-8 h-8" />
          </div>
          <div class="min-w-0">
            <div class="flex items-baseline gap-1 font-extrabold text-[17px] tracking-tight leading-none">
              <span class="text-slate-900">Flat</span>
              <span class="text-emerald-600">Kharch</span>
            </div>
            <span class="block text-[10px] text-sky-600 font-semibold tracking-wider uppercase mt-1">
              Smart Expense Hub
            </span>
          </div>
        </div>

        <!-- Primary CTA -->
        <div class="px-4 pt-5 pb-2">
          <button
            @click="openQuickSheet"
            class="w-full fk-btn-blue rounded-2xl px-4 py-3 text-sm font-bold flex items-center justify-center gap-2 cursor-pointer"
          >
            <Plus class="w-4 h-4 stroke-[2.75]" />
            <span>Quick Add</span>
          </button>
        </div>

        <!-- Navigation Links -->
        <nav class="p-4 space-y-1.5">
          <router-link
            v-for="item in sidebarLinks"
            :key="item.to"
            :to="item.to"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-2xl font-semibold text-sm transition-all duration-150"
            :class="isActive(item.to)
              ? 'bg-sky-100 text-sky-700 border border-sky-200/80 shadow-xs'
              : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100/80 border border-transparent'"
          >
            <component :is="item.icon" class="w-[18px] h-[18px]" :class="isActive(item.to) ? 'text-sky-600' : 'text-slate-400'" />
            <span>{{ item.label }}</span>
            <span
              v-if="item.badge"
              class="ml-auto text-[10px] px-2 py-0.5 rounded-full font-bold"
              :class="item.badgeType === 'live'
                ? 'bg-[#DCFCE7] text-[#15803D]'
                : 'bg-slate-100 text-slate-500'"
            >
              {{ item.badge }}
            </span>
          </router-link>
        </nav>
      </div>

      <!-- User Profile Bottom Card -->
      <div class="p-4 border-t border-[#E6ECF0]">
        <div class="p-3 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0] flex items-center justify-between gap-2.5">
          <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-sky-400 to-sky-500 flex items-center justify-center font-bold text-white text-sm shrink-0 overflow-hidden shadow-xs">
              <img v-if="authStore.userAvatar" :src="authStore.userAvatar" class="w-full h-full object-cover" />
              <span v-else>{{ (authStore.userName || 'U')[0].toUpperCase() }}</span>
            </div>
            <div class="min-w-0">
              <p class="text-xs font-bold text-slate-900 truncate">{{ authStore.userName }}</p>
              <span
                class="inline-block text-[10px] px-1.5 py-0.5 rounded-full font-semibold mt-0.5"
                :class="authStore.isAdmin ? 'bg-sky-100 text-sky-700' : 'bg-[#DCFCE7] text-[#15803D]'"
              >
                {{ authStore.isAdmin ? 'Admin' : 'Member' }}
              </span>
            </div>
          </div>

          <button
            @click="handleLogout"
            title="Log Out"
            class="p-2 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
          >
            <LogOut class="w-4 h-4" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main Content Column -->
    <div class="flex-1 lg:pl-[264px] flex flex-col min-w-0">
      <!-- Top App Bar (Matches reference screenshot on mobile!) -->
      <header class="sticky top-0 z-30 bg-[#F5F7F8]/90 backdrop-blur-md px-4 sm:px-6 lg:px-8 pt-3 pb-2.5">
        <div class="max-w-6xl mx-auto flex items-center justify-between gap-3">
          <!-- Left: Mobile Logo / Desktop Breadcrumb -->
          <div class="flex items-center gap-2.5 min-w-0">
            <router-link to="/dashboard" class="flex lg:hidden items-center gap-2 shrink-0">
              <BrandLogo variant="icon" :size="32" class="w-8 h-8 rounded-lg" />
              <div class="flex items-baseline gap-1 font-extrabold text-[17px] tracking-tight leading-none">
                <span class="text-slate-900">Flat</span>
                <span class="text-emerald-600">Kharch</span>
              </div>
            </router-link>

            <div class="hidden lg:flex items-center gap-2 text-xs text-slate-500 font-medium">
              <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white border border-[#E6ECF0] text-slate-700">
                <Home class="w-3.5 h-3.5 text-sky-500" />
                <span>Flat <strong class="text-slate-900">B-402, Shivalik</strong></span>
              </span>
              <span class="px-3 py-1.5 rounded-full bg-[#DCFCE7] text-[#15803D] font-semibold">
                {{ currentMonthYear }}
              </span>
            </div>
          </div>

          <!-- Right: Install PWA + Synced Pill + Bell -->
          <div class="flex items-center gap-2 shrink-0">
            <button
              v-if="deferredPrompt"
              @click="installPwa"
              class="px-3 py-1.5 rounded-full fk-btn-blue font-bold text-[11px] flex items-center gap-1.5 cursor-pointer"
            >
              <Smartphone class="w-3.5 h-3.5" />
              <span class="hidden sm:inline">Install</span>
            </button>

            <div class="px-3 py-1.5 rounded-full bg-white border border-[#E6ECF0] shadow-xs text-slate-700 text-xs font-semibold flex items-center gap-1.5">
              <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
              <span>Synced</span>
            </div>

            <button
              @click="showNotifications = true"
              aria-label="Notifications"
              class="w-9 h-9 rounded-xl bg-white border border-[#E6ECF0] shadow-xs flex items-center justify-center text-slate-700 hover:border-sky-200 hover:text-sky-600 transition cursor-pointer relative"
            >
              <Bell class="w-[18px] h-[18px]" />
              <span class="absolute top-2 right-2 w-1.5 h-1.5 rounded-full bg-sky-500"></span>
            </button>
          </div>
        </div>
      </header>

      <!-- Page Content Outlet -->
      <main class="flex-1 px-4 sm:px-6 lg:px-8 pt-2 fk-main-pb max-w-6xl w-full mx-auto">
        <slot />
      </main>
    </div>

    <!-- Mobile / Tablet Signature Bottom Navigation Bar (5 items w/ raised Light Blue center button) -->
    <nav
      aria-label="Bottom Navigation"
      class="lg:hidden fixed inset-x-0 bottom-0 z-40 bg-white/95 backdrop-blur-xl border-t border-[#E6ECF0] rounded-t-[26px] shadow-[0_-8px_30px_rgba(15,23,42,0.06)] fk-bottom-nav px-2 pt-2"
    >
      <div class="grid grid-cols-5 items-end max-w-lg mx-auto relative">
        <!-- 1. Home / Dashboard -->
        <router-link
          to="/dashboard"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/dashboard') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <Home class="w-[20px] h-[20px]" :class="isActive('/dashboard') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/dashboard') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Home
          </span>
        </router-link>

        <!-- 2. Pool -->
        <router-link
          to="/pool"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/pool') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <WalletCards class="w-[20px] h-[20px]" :class="isActive('/pool') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/pool') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Pool
          </span>
        </router-link>

        <!-- 3. Center Raised Hero Action Button (+ Add in Light Blue) -->
        <button
          @click="openQuickSheet"
          class="flex flex-col items-center justify-end gap-1 py-1 cursor-pointer group -mt-8 relative z-10"
        >
          <span class="w-[62px] h-[62px] rounded-[22px] fk-fab-halo p-1.5 flex items-center justify-center transition-transform duration-150 group-active:scale-95">
            <span class="w-full h-full rounded-[16px] fk-fab-inner flex items-center justify-center text-white">
              <Plus class="w-7 h-7 stroke-[2.75]" />
            </span>
          </span>
          <span class="text-[11px] leading-none font-bold text-sky-600 tracking-tight">
            Add
          </span>
        </button>

        <!-- 4. Kharch (Expenses) -->
        <router-link
          to="/expenses"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/expenses') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <Receipt class="w-[20px] h-[20px]" :class="isActive('/expenses') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/expenses') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Kharch
          </span>
        </router-link>

        <!-- 5. Profile (opens sleek Profile & Flat Menu sheet) -->
        <button
          @click="showProfileSheet = true"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors cursor-pointer"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isProfileMenuActive ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <User class="w-[20px] h-[20px]" :class="isProfileMenuActive ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isProfileMenuActive ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Profile
          </span>
        </button>
      </div>
    </nav>

    <!-- Quick Action Bottom Sheet (+ Add button) -->
    <div
      v-if="showQuickSheet"
      @click.self="showQuickSheet = false"
      class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white w-full sm:max-w-md rounded-t-[28px] sm:rounded-[26px] p-5 pb-7 sm:pb-6 shadow-2xl border border-[#E6ECF0] fk-animate-up">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between mb-4">
          <div>
            <h2 class="text-base font-extrabold text-slate-900">Quick Actions</h2>
            <p class="text-xs text-slate-500 mt-0.5">Jump right into Flat-Kharch modules</p>
          </div>
          <button @click="showQuickSheet = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 hover:text-slate-800 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <button
            @click="goTo('/pool')"
            class="p-4 rounded-2xl bg-[#F0F9FF] border border-sky-200/80 text-left hover:border-sky-300 transition cursor-pointer"
          >
            <div class="w-10 h-10 rounded-xl bg-white shadow-xs flex items-center justify-center text-sky-600 mb-3">
              <WalletCards class="w-5 h-5" />
            </div>
            <p class="text-xs font-bold text-slate-900">Monthly Pool</p>
            <p class="text-[11px] text-slate-500 mt-0.5">Record deposit or cycle</p>
          </button>

          <button
            @click="goTo('/members')"
            class="p-4 rounded-2xl bg-[#F0FDF4] border border-emerald-200/80 text-left hover:border-emerald-300 transition cursor-pointer"
          >
            <div class="w-10 h-10 rounded-xl bg-white shadow-xs flex items-center justify-center text-emerald-600 mb-3">
              <Users class="w-5 h-5" />
            </div>
            <p class="text-xs font-bold text-slate-900">Flat Members</p>
            <p class="text-[11px] text-slate-500 mt-0.5">Add or manage roommates</p>
          </button>

          <button
            @click="goTo('/expenses')"
            class="p-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-left hover:border-slate-300 transition cursor-pointer"
          >
            <div class="w-10 h-10 rounded-xl bg-white shadow-xs flex items-center justify-center text-slate-600 mb-3">
              <Receipt class="w-5 h-5" />
            </div>
            <p class="text-xs font-bold text-slate-900">Daily Kharch</p>
            <p class="text-[11px] text-slate-400 mt-0.5">Coming soon</p>
          </button>

          <button
            @click="goTo('/settlements')"
            class="p-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-left hover:border-slate-300 transition cursor-pointer"
          >
            <div class="w-10 h-10 rounded-xl bg-white shadow-xs flex items-center justify-center text-slate-600 mb-3">
              <Calculator class="w-5 h-5" />
            </div>
            <p class="text-xs font-bold text-slate-900">Settlement</p>
            <p class="text-[11px] text-slate-400 mt-0.5">UPI split &amp; close</p>
          </button>
        </div>
      </div>
    </div>

    <!-- Mobile Profile & Account Sheet -->
    <div
      v-if="showProfileSheet"
      @click.self="showProfileSheet = false"
      class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white w-full sm:max-w-sm rounded-t-[28px] sm:rounded-[26px] p-5 pb-7 sm:pb-6 shadow-2xl border border-[#E6ECF0] fk-animate-up">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>

        <!-- User Header -->
        <div class="flex items-center gap-3.5 p-3.5 rounded-2xl bg-gradient-to-br from-[#DCFCE7] to-[#BBF7D0]/80 border border-emerald-200/80 mb-4">
          <div class="w-12 h-12 rounded-2xl bg-white border border-emerald-200 flex items-center justify-center font-extrabold text-emerald-700 text-lg overflow-hidden shrink-0 shadow-xs">
            <img v-if="authStore.userAvatar" :src="authStore.userAvatar" class="w-full h-full object-cover" />
            <span v-else>{{ (authStore.userName || 'U')[0].toUpperCase() }}</span>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-sm font-extrabold text-[#064E3B] truncate">{{ authStore.userName }}</p>
            <p class="text-xs text-[#15803D] truncate">{{ authStore.user?.email || authStore.user?.phone || 'Flat B-402, Shivalik' }}</p>
          </div>
          <span class="px-2.5 py-1 rounded-full bg-white text-[10px] font-bold text-[#065F46] shrink-0">
            {{ authStore.isAdmin ? 'Admin' : 'Member' }}
          </span>
        </div>

        <div class="space-y-1.5">
          <button
            @click="goTo('/members')"
            class="w-full flex items-center justify-between px-3.5 py-3 rounded-2xl hover:bg-[#F5F7F8] text-sm font-semibold text-slate-800 transition cursor-pointer"
          >
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-sky-50 text-sky-600 flex items-center justify-center">
                <Users class="w-4 h-4" />
              </span>
              Flat Members
            </span>
            <ChevronRight class="w-4 h-4 text-slate-400" />
          </button>

          <button
            @click="goTo('/settlements')"
            class="w-full flex items-center justify-between px-3.5 py-3 rounded-2xl hover:bg-[#F5F7F8] text-sm font-semibold text-slate-800 transition cursor-pointer"
          >
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center">
                <Calculator class="w-4 h-4" />
              </span>
              Settlement &amp; UPI
            </span>
            <span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-bold">Soon</span>
          </button>

          <button
            v-if="deferredPrompt"
            @click="installPwa"
            class="w-full flex items-center justify-between px-3.5 py-3 rounded-2xl hover:bg-sky-50 text-sm font-semibold text-sky-700 transition cursor-pointer"
          >
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center">
                <Smartphone class="w-4 h-4" />
              </span>
              Install Mobile App
            </span>
            <ChevronRight class="w-4 h-4 text-sky-500" />
          </button>
        </div>

        <div class="pt-4 mt-3 border-t border-[#E6ECF0]">
          <button
            @click="handleLogout"
            class="w-full py-3 rounded-2xl bg-rose-50 hover:bg-rose-100 border border-rose-200/80 text-rose-600 font-bold text-sm flex items-center justify-center gap-2 transition cursor-pointer"
          >
            <LogOut class="w-4 h-4" />
            <span>Log Out</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Notifications Popover / Sheet -->
    <div
      v-if="showNotifications"
      @click.self="showNotifications = false"
      class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex items-end sm:items-start sm:justify-end p-0 sm:p-4 sm:pt-16"
    >
      <div class="bg-white w-full sm:max-w-xs rounded-t-[28px] sm:rounded-[22px] p-5 shadow-2xl border border-[#E6ECF0] fk-animate-up">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between mb-3.5">
          <h3 class="text-sm font-extrabold text-slate-900">Alerts &amp; Status</h3>
          <button @click="showNotifications = false" class="w-7 h-7 rounded-lg bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>
        <div class="space-y-2.5 text-xs">
          <div class="p-3 rounded-2xl bg-[#DCFCE7]/70 border border-emerald-200/70 flex items-start gap-2.5">
            <span class="w-2 h-2 rounded-full bg-emerald-500 mt-1 shrink-0"></span>
            <div>
              <p class="font-bold text-[#065F46]">API Live &amp; Synced</p>
              <p class="text-[#15803D] mt-0.5">All flat pool &amp; member records are up to date.</p>
            </div>
          </div>
          <div class="p-3 rounded-2xl bg-[#F0F9FF] border border-sky-200/70 flex items-start gap-2.5">
            <Bell class="w-3.5 h-3.5 text-sky-600 mt-0.5 shrink-0" />
            <div>
              <p class="font-bold text-slate-900">Monthly Pool Reminder</p>
              <p class="text-slate-600 mt-0.5">Open Pool Ledger to send one-tap WhatsApp reminders to pending flatmates.</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import BrandLogo from '@/components/common/BrandLogo.vue';
import {
  Home,
  LayoutDashboard,
  Users,
  Receipt,
  WalletCards,
  HandCoins,
  Calculator,
  LogOut,
  Plus,
  Bell,
  User,
  X,
  Smartphone,
  ChevronRight,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();

const showQuickSheet = ref(false);
const showProfileSheet = ref(false);
const showNotifications = ref(false);
const deferredPrompt = ref(null);
const currentMonthYear = new Date().toLocaleString('en-US', { month: 'long', year: 'numeric' });

const sidebarLinks = [
  { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { to: '/pool', label: 'Monthly Pool', icon: WalletCards, badge: 'Live', badgeType: 'live' },
  { to: '/cash-advance', label: 'Cash Advances', icon: HandCoins, badge: 'Live', badgeType: 'live' },
  { to: '/members', label: 'Flat Members', icon: Users },
  { to: '/expenses', label: 'Daily Kharch', icon: Receipt, badge: 'Soon', badgeType: 'soon' },
  { to: '/settlements', label: 'Settlement', icon: Calculator, badge: 'Soon', badgeType: 'soon' },
];

const isActive = (path) => route.path === path;
const isProfileMenuActive = computed(() => showProfileSheet.value || route.path === '/members' || route.path === '/settlements');

const openQuickSheet = () => {
  showQuickSheet.value = true;
};

const goTo = (path) => {
  showQuickSheet.value = false;
  showProfileSheet.value = false;
  router.push(path);
};

const handleLogout = async () => {
  showProfileSheet.value = false;
  await authStore.logout();
  router.push('/login');
};

const handleBeforeInstallPrompt = (e) => {
  e.preventDefault();
  deferredPrompt.value = e;
};

const handleAppInstalled = () => {
  deferredPrompt.value = null;
};

const installPwa = async () => {
  if (!deferredPrompt.value) return;
  deferredPrompt.value.prompt();
  const { outcome } = await deferredPrompt.value.userChoice;
  if (outcome === 'accepted') {
    deferredPrompt.value = null;
  }
};

onMounted(() => {
  window.addEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
  window.addEventListener('appinstalled', handleAppInstalled);
});

onUnmounted(() => {
  window.removeEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
  window.removeEventListener('appinstalled', handleAppInstalled);
});
</script>
