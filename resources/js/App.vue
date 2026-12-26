<template>
  <div id="flat-kharch-app" class="min-h-screen bg-[#F5F7F8] text-slate-900 font-['Plus_Jakarta_Sans',sans-serif]">
    <ToastContainer />
    <router-view />
  </div>
</template>

<script setup>
import { onMounted } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { usePwaStore } from '@/stores/pwa';
import ToastContainer from '@/components/common/ToastContainer.vue';

const authStore = useAuthStore();
const pwaStore = usePwaStore();

onMounted(() => {
  pwaStore.init();
  if (authStore.token) {
    authStore.fetchUser();
  }
});
</script>
