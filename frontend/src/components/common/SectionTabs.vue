<template>
  <div class="bg-white border border-[#E6ECF0] rounded-[18px] p-1.5 shadow-[0_2px_10px_rgba(15,23,42,0.035)] grid grid-cols-5 gap-1">
    <router-link
      v-for="tab in tabs"
      :key="tab.to"
      :to="tab.to"
      class="flex items-center justify-center gap-1 sm:gap-1.5 px-1.5 sm:px-2.5 py-2.5 rounded-[13px] text-[11px] sm:text-[13px] font-bold transition-all duration-200 whitespace-nowrap"
      :class="route.path === tab.to
        ? 'fk-btn-blue'
        : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
    >
      <component :is="tab.icon" class="w-4 h-4 shrink-0" />
      <span class="hidden sm:inline">{{ tab.label }}</span>
    </router-link>
  </div>
</template>

<script setup>
import { useRoute } from 'vue-router';
import { LayoutGrid, WalletCards, Receipt, HandCoins, Users } from 'lucide-vue-next';

const route = useRoute();

const tabs = [
  { to: '/dashboard', label: 'Overview', icon: LayoutGrid },
  { to: '/pool', label: 'Pool', icon: WalletCards },
  { to: '/expenses', label: 'Expenses', icon: Receipt },
  { to: '/cash-advance', label: 'Cash', icon: HandCoins },
  { to: '/members', label: 'Members', icon: Users },
];
</script>
