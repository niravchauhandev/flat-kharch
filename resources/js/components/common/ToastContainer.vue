<template>
  <teleport to="body">
    <div
      aria-live="polite"
      aria-atomic="true"
      class="fixed top-4 right-4 left-4 sm:left-auto sm:w-[340px] z-[9999] flex flex-col gap-2.5 pointer-events-none"
    >
      <TransitionGroup name="fk-toast">
        <div
          v-for="item in toastStore.items"
          :key="item.id"
          role="status"
          @mouseenter="toastStore.pause(item.id)"
          @mouseleave="toastStore.resume(item.id)"
          class="pointer-events-auto rounded-[12px] px-4 py-3.5 text-white flex items-start gap-3 select-none"
          :class="toastClasses(item.type)"
        >
          <component
            :is="toastIcon(item.type)"
            class="w-5 h-5 shrink-0 mt-0.5 text-white stroke-[2.2]"
          />

          <div class="flex-1 min-w-0 pr-1">
            <p class="text-[13px] font-extrabold leading-tight tracking-tight">
              {{ item.title }}
            </p>
            <p class="text-[12px] font-medium text-white/95 leading-snug mt-0.5 break-words">
              {{ item.message }}
            </p>
          </div>

          <button
            type="button"
            @click="toastStore.remove(item.id)"
            aria-label="Close notification"
            class="shrink-0 -mr-1 -mt-0.5 p-1 rounded-lg text-white/80 hover:text-white hover:bg-white/15 transition cursor-pointer"
          >
            <X class="w-3.5 h-3.5 stroke-[2.5]" />
          </button>
        </div>
      </TransitionGroup>
    </div>
  </teleport>
</template>

<script setup>
import { useToastStore } from '@/stores/toast';
import { ShieldCheck, ShieldAlert, AlertTriangle, Info, X } from 'lucide-vue-next';

const toastStore = useToastStore();

const toastClasses = (type) => {
  if (type === 'error') {
    return 'bg-[#E5484D] shadow-[0_12px_28px_rgba(229,72,77,0.34)]';
  }
  if (type === 'warning') {
    return 'bg-[#F59E0B] shadow-[0_12px_28px_rgba(245,158,11,0.34)]';
  }
  if (type === 'info') {
    return 'bg-[#0EA5E9] shadow-[0_12px_28px_rgba(14,165,233,0.34)]';
  }
  return 'bg-[#43C578] shadow-[0_12px_28px_rgba(34,197,94,0.34)]';
};

const toastIcon = (type) => {
  if (type === 'error') return ShieldAlert;
  if (type === 'warning') return AlertTriangle;
  if (type === 'info') return Info;
  return ShieldCheck;
};
</script>

<style scoped>
.fk-toast-enter-active {
  transition: all 240ms cubic-bezier(0.22, 1, 0.36, 1);
}

.fk-toast-leave-active {
  transition: all 180ms ease-in;
}

.fk-toast-enter-from {
  opacity: 0;
  transform: translateX(28px) scale(0.96);
}

.fk-toast-leave-to {
  opacity: 0;
  transform: translateX(28px) scale(0.96);
}

.fk-toast-move {
  transition: transform 200ms ease;
}
</style>
