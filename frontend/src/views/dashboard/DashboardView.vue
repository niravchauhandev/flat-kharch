<template>
  <AppLayout>
    <div class="space-y-6">
      <!-- Welcome Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white tracking-tight">
            Kem Chho, {{ authStore.userName }} 👋
          </h1>
          <p class="text-xs sm:text-sm text-slate-400 mt-1">
            Live Central Pool &amp; Flatmate Overview
            <span v-if="activePool" class="text-emerald-400 font-medium">
              • {{ activePool.month_name }} {{ activePool.target_year }} ({{ activePool.pool_code }})
            </span>
          </p>
        </div>

        <div class="flex items-center gap-2.5">
          <router-link
            to="/members"
            class="px-3.5 py-2 rounded-xl bg-slate-900 border border-slate-700/80 hover:bg-slate-800 text-slate-200 text-xs font-semibold flex items-center gap-2 transition"
          >
            <Users class="w-3.5 h-3.5 text-slate-400" />
            <span>Flat Members</span>
          </router-link>

          <router-link
            to="/pool"
            class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 text-white text-xs font-semibold shadow-lg shadow-emerald-500/20 flex items-center gap-1.5 transition"
          >
            <WalletCards class="w-4 h-4" />
            <span>Manage Monthly Pool</span>
          </router-link>
        </div>
      </div>

      <!-- Loading -->
      <div v-if="loading" class="py-16 flex flex-col items-center justify-center text-slate-400">
        <Loader2 class="w-8 h-8 animate-spin text-emerald-400 mb-2" />
        <span class="text-xs">Loading live dashboard from Laravel API...</span>
      </div>

      <template v-else>
        <!-- Key Metrics KPI Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <!-- Pool Collected -->
          <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
            <div class="flex items-center justify-between text-slate-400 text-xs font-medium">
              <span>Pool Collected</span>
              <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-400 flex items-center justify-center">
                <WalletCards class="w-4 h-4" />
              </div>
            </div>
            <div class="mt-3">
              <span class="text-2xl font-extrabold text-white">
                {{ formatRupee(activePool?.total_collected ?? 0) }}
              </span>
              <span class="block text-[11px] text-emerald-400 mt-1">
                <template v-if="activePool">
                  {{ activePool.percentage }}% of {{ formatRupee(activePool.total_target) }} target
                </template>
                <template v-else>
                  No active pool cycle yet
                </template>
              </span>
            </div>
          </div>

          <!-- Pending Collection -->
          <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
            <div class="flex items-center justify-between text-slate-400 text-xs font-medium">
              <span>Pending Collection</span>
              <div class="w-8 h-8 rounded-lg bg-amber-500/10 text-amber-400 flex items-center justify-center">
                <Clock class="w-4 h-4" />
              </div>
            </div>
            <div class="mt-3">
              <span class="text-2xl font-extrabold text-amber-400">
                {{ formatRupee(activePool?.remaining_target ?? 0) }}
              </span>
              <span class="block text-[11px] text-slate-400 mt-1">
                <template v-if="activePool">
                  {{ activePool.pending_count + activePool.partial_count }} roommate(s) pending
                </template>
                <template v-else>
                  Create a pool to start tracking
                </template>
              </span>
            </div>
          </div>

          <!-- My Share -->
          <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
            <div class="flex items-center justify-between text-slate-400 text-xs font-medium">
              <span>My Pool Share</span>
              <div class="w-8 h-8 rounded-lg bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
                <PieChart class="w-4 h-4" />
              </div>
            </div>
            <div class="mt-3">
              <span class="text-2xl font-extrabold text-white">
                {{ formatRupee(myContribution?.expected_amount ?? activePool?.target_amount_per_member ?? 0) }}
              </span>
              <span class="block text-[11px] mt-1" :class="myContribution?.payment_status === 1 ? 'text-emerald-400' : 'text-cyan-400'">
                <template v-if="myContribution">
                  Status: {{ myContribution.status_label }} (Paid {{ formatRupee(myContribution.paid_amount) }})
                </template>
                <template v-else>
                  Per flatmate monthly target
                </template>
              </span>
            </div>
          </div>

          <!-- Active Roommates -->
          <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
            <div class="flex items-center justify-between text-slate-400 text-xs font-medium">
              <span>Active Flatmates</span>
              <div class="w-8 h-8 rounded-lg bg-indigo-500/10 text-indigo-400 flex items-center justify-center">
                <Users class="w-4 h-4" />
              </div>
            </div>
            <div class="mt-3 flex items-end justify-between gap-2">
              <div>
                <span class="text-2xl font-extrabold text-white">{{ stats.active_members }}</span>
                <span class="block text-[11px] text-indigo-300 mt-1">
                  {{ stats.admin_count }} Admin • {{ stats.total_members }} Total
                </span>
              </div>
              <div class="flex -space-x-2">
                <img
                  v-for="m in membersPreview.slice(0, 4)"
                  :key="m.id"
                  :src="m.avatar_url"
                  :title="m.name"
                  class="w-7 h-7 rounded-full border-2 border-slate-900 object-cover"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- Main Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
          <!-- Pool Contributions Feed -->
          <div class="lg:col-span-2 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl p-5">
            <div class="flex items-center justify-between mb-4">
              <div>
                <h2 class="text-base font-bold text-white">Monthly Pool Contributions</h2>
                <p class="text-xs text-slate-400">
                  <template v-if="activePool">
                    Live flatmate deposit ledger for {{ activePool.month_name }} {{ activePool.target_year }}
                  </template>
                  <template v-else>
                    No active pool cycle found
                  </template>
                </p>
              </div>
              <router-link to="/pool" class="text-xs text-emerald-400 font-semibold hover:underline">
                Open Pool Ledger
              </router-link>
            </div>

            <div v-if="recentContributions.length === 0" class="py-10 text-center text-xs text-slate-400">
              No contributions recorded yet. Visit Monthly Pool to initialize a cycle.
            </div>

            <div v-else class="divide-y divide-slate-800/80">
              <div v-for="item in recentContributions" :key="item.id" class="py-3 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                  <img
                    v-if="item.avatar_url"
                    :src="item.avatar_url"
                    :alt="item.user_name"
                    class="w-10 h-10 rounded-xl object-cover border border-slate-800 shrink-0"
                  />
                  <div class="min-w-0">
                    <h3 class="text-sm font-semibold text-slate-100 truncate">{{ item.user_name }}</h3>
                    <div class="flex items-center gap-2 text-[11px] text-slate-400 mt-0.5">
                      <span>{{ item.payment_mode_name !== '-' ? item.payment_mode_name : 'Not paid yet' }}</span>
                      <span v-if="item.payment_date">• {{ item.payment_date }}</span>
                      <span v-if="item.transaction_reference">• {{ item.transaction_reference }}</span>
                    </div>
                  </div>
                </div>

                <div class="text-right shrink-0">
                  <span
                    class="text-sm font-bold block"
                    :class="item.payment_status === 1 ? 'text-emerald-400' : (item.payment_status === 3 ? 'text-amber-400' : 'text-rose-400')"
                  >
                    {{ formatRupee(item.paid_amount) }} / {{ formatRupee(item.expected_amount) }}
                  </span>
                  <span class="inline-block text-[10px] text-slate-400">{{ item.payment_status_name }}</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Pool Breakdown & WhatsApp Share -->
          <div class="space-y-6">
            <div class="rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl p-5">
              <h2 class="text-base font-bold text-white mb-1">Collection Breakdown</h2>
              <p class="text-xs text-slate-400 mb-4">Current cycle progress summary</p>

              <div v-if="activePool" class="space-y-3.5 text-xs">
                <div>
                  <div class="flex justify-between mb-1">
                    <span class="text-slate-300">Overall Collection</span>
                    <span class="font-semibold text-emerald-400">{{ activePool.percentage }}%</span>
                  </div>
                  <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                    <div class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-cyan-400" :style="{ width: activePool.percentage + '%' }"></div>
                  </div>
                </div>

                <div class="grid grid-cols-3 gap-2 pt-2">
                  <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <span class="block text-lg font-bold text-emerald-400">{{ activePool.paid_count }}</span>
                    <span class="text-[11px] text-slate-400">Paid</span>
                  </div>
                  <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <span class="block text-lg font-bold text-amber-400">{{ activePool.partial_count }}</span>
                    <span class="text-[11px] text-slate-400">Partial</span>
                  </div>
                  <div class="p-3 rounded-xl bg-slate-950/70 border border-slate-800 text-center">
                    <span class="block text-lg font-bold text-rose-400">{{ activePool.pending_count }}</span>
                    <span class="text-[11px] text-slate-400">Pending</span>
                  </div>
                </div>

                <div class="pt-4 border-t border-slate-800">
                  <button
                    @click="shareOnWhatsApp"
                    class="w-full py-2.5 px-4 rounded-xl bg-emerald-600/20 hover:bg-emerald-600/30 border border-emerald-500/40 text-emerald-300 font-semibold text-xs flex items-center justify-center gap-2 transition"
                  >
                    <span>📲 Share Pool Summary on WhatsApp</span>
                  </button>
                </div>
              </div>
              <div v-else class="text-xs text-slate-400 py-6 text-center">
                No active monthly pool cycle.
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import { useAuthStore } from '@/stores/auth';
import apiClient from '@/api/axios';
import { formatRupee } from '@/utils/format';
import {
  Users,
  WalletCards,
  PieChart,
  Clock,
  Loader2,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const loading = ref(true);
const stats = ref({ active_members: 0, total_members: 0, admin_count: 0, pools_count: 0 });
const activePool = ref(null);
const myContribution = ref(null);
const recentContributions = ref([]);
const membersPreview = ref([]);

const fetchDashboard = async () => {
  loading.value = true;
  try {
    const res = await apiClient.get('/dashboard');
    if (res.data?.success) {
      const data = res.data.data;
      stats.value = data.stats || stats.value;
      activePool.value = data.active_pool;
      myContribution.value = data.my_contribution;
      recentContributions.value = data.recent_contributions || [];
      membersPreview.value = data.members_preview || [];
    }
  } catch (err) {
    console.error('Failed to load dashboard:', err);
  } finally {
    loading.value = false;
  }
};

const shareOnWhatsApp = () => {
  if (!activePool.value) return;
  const text = encodeURIComponent(
    `🏠 Flat-Kharch Pool Summary (${activePool.value.month_name} ${activePool.value.target_year}):\n` +
    `🆔 Cycle: ${activePool.value.pool_code}\n` +
    `🎯 Total Target: ${formatRupee(activePool.value.total_target)}\n` +
    `✅ Collected: ${formatRupee(activePool.value.total_collected)} (${activePool.value.percentage}%)\n` +
    `⏳ Pending: ${formatRupee(activePool.value.remaining_target)}\n` +
    `👤 Per Member Share: ${formatRupee(activePool.value.target_amount_per_member)}`
  );
  window.open(`https://api.whatsapp.com/send?text=${text}`, '_blank');
};

onMounted(() => {
  fetchDashboard();
});
</script>
