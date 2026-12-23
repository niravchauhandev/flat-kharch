<template>
  <div class="min-h-screen bg-[#F5F7F8] flex flex-col justify-center items-center px-4 py-10 relative overflow-hidden">
    <!-- Subtle Light Blue & Light Green ambient corner glows -->
    <div class="absolute -top-28 -left-24 w-80 h-80 bg-sky-200/50 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute -bottom-28 -right-24 w-80 h-80 bg-emerald-200/50 rounded-full blur-3xl pointer-events-none"></div>

    <div class="w-full max-w-md relative z-10">
      <!-- Brand Header -->
      <div class="text-center mb-6">
        <div class="inline-flex items-center justify-center rounded-[26px] bg-white px-5 py-3.5 shadow-[0_8px_30px_rgba(15,23,42,0.06)] border border-[#E6ECF0] mb-3">
          <BrandLogo variant="full" :size="136" class="w-[136px] h-[136px]" />
        </div>
        <div class="flex items-center justify-center gap-2 mt-1">
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#DCFCE7] text-[#15803D] text-[11px] font-bold">
            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
            Live Synced Hub
          </span>
        </div>
        <p class="text-[13px] text-slate-500 mt-2">
          Smart Roommate Expense &amp; Pool Management
        </p>
      </div>

      <!-- Login Card -->
      <div class="fk-card p-6 sm:p-8 shadow-[0_12px_40px_rgba(15,23,42,0.06)]">
        <div class="mb-6">
          <h1 class="text-xl font-extrabold text-slate-900 tracking-tight">Welcome Back</h1>
          <p class="text-xs text-slate-500 mt-1">
            Enter your email or mobile number to access your flat account
          </p>
        </div>

        <!-- Error Alert -->
        <div
          v-if="errorMessage"
          class="mb-5 p-3.5 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium flex items-start gap-2.5"
        >
          <AlertCircle class="w-4 h-4 shrink-0 mt-0.5 text-rose-500" />
          <span>{{ errorMessage }}</span>
        </div>

        <form @submit.prevent="handleSubmit" class="space-y-4">
          <!-- Email / Mobile -->
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Email or Mobile Number
            </label>
            <input
              v-model="form.login"
              type="text"
              required
              placeholder="e.g. admin@flatkharch.com or 9876543210"
              class="w-full px-4 py-3 fk-input text-sm"
            />
          </div>

          <!-- Password -->
          <div>
            <div class="flex items-center justify-between mb-1.5">
              <label class="block text-xs font-bold text-slate-700">Password</label>
              <a href="#" class="text-[11px] font-semibold text-sky-600 hover:underline">Forgot password?</a>
            </div>
            <div class="relative">
              <input
                v-model="form.password"
                :type="showPassword ? 'text' : 'password'"
                required
                placeholder="••••••••"
                class="w-full px-4 py-3 fk-input text-sm pr-11"
              />
              <button
                type="button"
                @click="showPassword = !showPassword"
                class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-sky-600 transition cursor-pointer"
              >
                <EyeOff v-if="showPassword" class="w-4 h-4" />
                <Eye v-else class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Remember me -->
          <div class="flex items-center gap-2 pt-0.5">
            <input
              v-model="form.remember"
              id="remember"
              type="checkbox"
              class="rounded-md border-slate-300 text-sky-500 focus:ring-sky-400/40 w-4 h-4 cursor-pointer"
            />
            <label for="remember" class="text-xs text-slate-600 font-medium select-none cursor-pointer">
              Remember this device
            </label>
          </div>

          <!-- Submit Button (Light Blue Gradient) -->
          <button
            type="submit"
            :disabled="loading"
            class="w-full py-3.5 px-4 mt-2 rounded-2xl fk-btn-blue font-bold text-sm flex items-center justify-center gap-2 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer"
          >
            <Loader2 v-if="loading" class="w-4 h-4 animate-spin" />
            <span>{{ loading ? 'Signing in...' : 'Sign In' }}</span>
          </button>
        </form>

        <div class="mt-6 pt-4 border-t border-[#E6ECF0] text-center">
          <p class="text-[11px] font-medium text-slate-400">
            Powered by Laravel REST API &amp; Vue 3 PWA
          </p>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import BrandLogo from '@/components/common/BrandLogo.vue';
import { Eye, EyeOff, AlertCircle, Loader2 } from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();

const form = reactive({
  login: '',
  password: '',
  remember: false,
});

const showPassword = ref(false);
const loading = ref(false);
const errorMessage = ref('');

const handleSubmit = async () => {
  loading.value = true;
  errorMessage.value = '';

  const res = await authStore.login(form.login, form.password);
  loading.value = false;

  if (res.success) {
    router.push('/dashboard');
  } else {
    errorMessage.value = res.message;
  }
};
</script>
