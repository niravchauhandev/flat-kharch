<template>
  <AppLayout>
    <div class="max-w-lg mx-auto py-8 sm:py-14">
      <div class="fk-card p-7 sm:p-10 text-center space-y-4">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-[22px] bg-[#F0F9FF] border border-sky-200 text-sky-500 mx-auto shadow-xs">
          <Sparkles class="w-7 h-7" />
        </div>

        <div>
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#DCFCE7] text-[#15803D] text-[11px] font-bold mb-3">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
            Upcoming Module
          </span>
          <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">{{ title }}</h1>
          <p class="text-sm text-slate-500 mt-2 leading-relaxed">
            {{ description }}
          </p>
        </div>

        <div class="pt-3 flex flex-col sm:flex-row items-center justify-center gap-2.5">
          <router-link
            to="/dashboard"
            class="w-full sm:w-auto px-5 py-2.5 rounded-2xl bg-[#F5F7F8] hover:bg-slate-200 border border-[#E6ECF0] text-slate-700 text-xs font-bold transition"
          >
            Back to Dashboard
          </router-link>
          <router-link
            to="/pool"
            class="w-full sm:w-auto px-5 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold"
          >
            Open Monthly Pool
          </router-link>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import AppLayout from '@/components/layout/AppLayout.vue';
import { Sparkles } from 'lucide-vue-next';

defineProps({
  title: {
    type: String,
    default: 'Module Coming Soon',
  },
  description: {
    type: String,
    default: 'This module will be built next with Laravel REST API & Vue 3.',
  },
});
</script>
