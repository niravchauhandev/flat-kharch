<template>
  <AppLayout>
    <div class="max-w-xl mx-auto py-16 text-center space-y-4">
      <div class="inline-flex items-center justify-center w-14 h-14 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-400 mx-auto">
        <Sparkles class="w-7 h-7" />
      </div>
      <h1 class="text-2xl font-bold text-white">{{ title }}</h1>
      <p class="text-sm text-slate-400">
        {{ description }}
      </p>
      <div class="pt-2 flex items-center justify-center gap-3">
        <router-link
          to="/dashboard"
          class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold transition"
        >
          Back to Dashboard
        </router-link>
        <router-link
          to="/pool"
          class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 text-white text-xs font-semibold transition"
        >
          Open Monthly Pool
        </router-link>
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
