<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Hero Header (Matches reference layout) -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">
            Kem Chho, {{ authStore.userName }}
          </p>
          <h1 class="text-[30px] sm:text-[34px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Dashboard
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Flat B-402, Shivalik •
            <span class="font-semibold text-slate-700">
              {{ activePool ? `${activePool.month_name} ${activePool.target_year}` : currentMonthYear }}
            </span>
            <span v-if="activePool" class="text-sky-600 font-semibold"> ({{ activePool.pool_code }})</span>
          </p>
        </div>

        <div class="hidden sm:flex items-center gap-2">
          <button
            v-if="activePool"
            @click="shareOnWhatsApp"
            class="px-3.5 py-2.5 rounded-2xl bg-[#DCFCE7] hover:bg-[#BBF7D0] border border-emerald-200/80 text-[#065F46] text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
          >
            <Share2 class="w-3.5 h-3.5" />
            <span>Share Summary</span>
          </button>
          <router-link
            to="/pool"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center gap-1.5"
          >
            <WalletCards class="w-4 h-4" />
            <span>Manage Pool</span>
          </router-link>
        </div>
      </div>

      <!-- Segmented 3-Tab Switcher (Overview active in Light Blue) -->
      <SectionTabs />

      <!-- Loading State -->
      <div v-if="loading" class="py-16 flex flex-col items-center justify-center text-slate-500 fk-card">
        <Loader2 class="w-8 h-8 animate-spin text-sky-500 mb-2.5" />
        <span class="text-xs font-semibold">Loading live dashboard...</span>
      </div>

      <template v-else>
        <!-- 2x2 KPI Summary Card Grid (4-col on desktop!) -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
          <!-- Pool Collected -->
          <div class="fk-card fk-card-hover p-4 sm:p-5">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <WalletCards class="w-3.5 h-3.5 text-sky-500 shrink-0" />
              <span class="truncate">Pool Collected</span>
            </div>
            <div class="mt-2.5">
              <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                {{ formatRupee(activePool?.total_collected ?? 0) }}
              </span>
              <span class="block text-[11px] font-medium text-emerald-600 mt-1.5 truncate">
                <template v-if="activePool">
                  {{ activePool.percentage }}% of {{ formatRupee(activePool.total_target) }}
                </template>
                <template v-else>
                  No active cycle
                </template>
              </span>
            </div>
          </div>

          <!-- Pending Collection -->
          <div class="fk-card fk-card-hover p-4 sm:p-5">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <AlertTriangle class="w-3.5 h-3.5 text-amber-500 shrink-0" />
              <span class="truncate">Pending</span>
            </div>
            <div class="mt-2.5">
              <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                {{ formatRupee(activePool?.remaining_target ?? 0) }}
              </span>
              <span class="block text-[11px] font-medium text-slate-500 mt-1.5 truncate">
                <template v-if="activePool">
                  {{ activePool.pending_count + activePool.partial_count }} flatmate(s) pending
                </template>
                <template v-else>
                  Create pool cycle
                </template>
              </span>
            </div>
          </div>

          <!-- My Share -->
          <div class="fk-card fk-card-hover p-4 sm:p-5">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <PieChart class="w-3.5 h-3.5 text-sky-500 shrink-0" />
              <span class="truncate">My Share</span>
            </div>
            <div class="mt-2.5">
              <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                {{ formatRupee(myContribution?.expected_amount ?? activePool?.target_amount_per_member ?? 0) }}
              </span>
              <span
                class="block text-[11px] font-semibold mt-1.5 truncate"
                :class="myContribution?.payment_status === 1 ? 'text-emerald-600' : 'text-sky-600'"
              >
                <template v-if="myContribution">
                  {{ myContribution.status_label }} • {{ formatRupee(myContribution.paid_amount) }}
                </template>
                <template v-else>
                  Per flatmate share
                </template>
              </span>
            </div>
          </div>

          <!-- Active Flatmates -->
          <div class="fk-card fk-card-hover p-4 sm:p-5">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <Users class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
              <span class="truncate">Flatmates</span>
            </div>
            <div class="mt-2.5 flex items-end justify-between gap-2">
              <div class="min-w-0">
                <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                  {{ stats.active_members }}
                </span>
                <span class="block text-[11px] font-medium text-slate-500 mt-1.5 truncate">
                  {{ stats.admin_count }} Admin • {{ stats.total_members }} Total
                </span>
              </div>
              <div class="hidden sm:flex -space-x-2 shrink-0">
                <img
                  v-for="m in membersPreview.slice(0, 3)"
                  :key="m.id"
                  :src="m.avatar_url"
                  :alt="m.name"
                  :title="m.name"
                  class="w-7 h-7 rounded-full border-2 border-white object-cover shadow-xs"
                />
              </div>
            </div>
          </div>
        </div>

        <!-- Horizontal Week Date Strip (Active day in requested LIGHT GREEN!) -->
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-[14px] font-extrabold text-slate-900 tracking-tight">
              {{ weekRangeLabel }}
            </h2>
            <div class="flex items-center gap-1.5">
              <button
                @click="shiftWeek(-1)"
                aria-label="Previous week"
                class="w-8 h-8 rounded-xl bg-white border border-[#E6ECF0] shadow-xs flex items-center justify-center text-slate-600 hover:border-sky-300 hover:text-sky-600 transition cursor-pointer"
              >
                <ChevronLeft class="w-4 h-4" />
              </button>
              <button
                @click="shiftWeek(1)"
                aria-label="Next week"
                class="w-8 h-8 rounded-xl bg-white border border-[#E6ECF0] shadow-xs flex items-center justify-center text-slate-600 hover:border-sky-300 hover:text-sky-600 transition cursor-pointer"
              >
                <ChevronRight class="w-4 h-4" />
              </button>
            </div>
          </div>

          <div class="flex gap-2.5 overflow-x-auto fk-no-scrollbar pb-1 -mx-1 px-1">
            <button
              v-for="day in weekDays"
              :key="day.iso"
              @click="toggleDateFilter(day.iso)"
              class="shrink-0 w-[72px] sm:flex-1 sm:min-w-[82px] py-3 px-2 rounded-[18px] flex flex-col items-center justify-center gap-0.5 transition-all duration-150 cursor-pointer"
              :class="isDayHighlighted(day)
                ? 'fk-card-green'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:border-emerald-300 shadow-[0_2px_8px_rgba(15,23,42,0.03)]'"
            >
              <span
                class="text-[11px] font-semibold"
                :class="isDayHighlighted(day) ? 'text-[#065F46]' : 'text-slate-500'"
              >
                {{ day.isToday ? 'Today' : day.weekday }}
              </span>
              <span
                class="text-[20px] font-extrabold leading-tight tabular-nums"
                :class="isDayHighlighted(day) ? 'text-[#064E3B]' : 'text-slate-900'"
              >
                {{ day.dayNum }}
              </span>
              <span
                class="text-[10px] font-semibold tabular-nums mt-0.5"
                :class="isDayHighlighted(day) ? 'text-[#047857]' : 'text-slate-400'"
              >
                {{ day.total > 0 ? formatRupee(day.total) : `↓${day.count}` }}
              </span>
            </button>
          </div>
        </div>

        <!-- Filter Pill Track -->
        <div class="flex items-center justify-between gap-2">
          <div class="fk-pill-track p-1 flex items-center gap-1 overflow-x-auto fk-no-scrollbar max-w-full">
            <button
              v-for="pill in statusPills"
              :key="pill.value"
              @click="activeStatusFilter = pill.value"
              class="shrink-0 flex items-center gap-1.5 px-3 py-1.5 rounded-[12px] text-xs font-bold transition-all duration-150 cursor-pointer"
              :class="activeStatusFilter === pill.value
                ? 'bg-white text-slate-900 shadow-xs'
                : 'text-slate-600 hover:text-slate-900'"
            >
              <span>{{ pill.label }}</span>
              <span
                class="px-1.5 py-0.5 rounded-full text-[10px] font-bold tabular-nums"
                :class="activeStatusFilter === pill.value
                  ? 'bg-sky-100 text-sky-700'
                  : 'bg-white/70 text-slate-500'"
              >
                {{ pill.count }}
              </span>
            </button>
          </div>

          <button
            v-if="selectedDateIso"
            @click="selectedDateIso = ''"
            class="shrink-0 px-2.5 py-1.5 rounded-xl bg-sky-50 border border-sky-200 text-sky-700 text-[11px] font-bold flex items-center gap-1 cursor-pointer"
          >
            <span>All days</span>
            <X class="w-3 h-3" />
          </button>
        </div>

        <!-- Main Grid: Feed + Collection Breakdown -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
          <!-- Recent Pool Contributions Feed -->
          <div class="lg:col-span-2 space-y-3">
            <div class="flex items-end justify-between gap-3">
              <div>
                <h2 class="text-[20px] font-extrabold text-slate-900 tracking-tight leading-tight">
                  {{ selectedDateIso ? selectedDayTitle : 'Today' }}
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                  {{ selectedDateIso ? selectedDateIso : todayFullLabel }}
                </p>
              </div>

              <div class="flex items-center gap-2 text-xs font-semibold text-slate-500">
                <span v-if="activePool" class="tabular-nums">
                  <strong class="text-emerald-600">{{ activePool.paid_count }}</strong> paid •
                  <strong class="text-slate-700">{{ activePool.pending_count + activePool.partial_count }}</strong> due
                </span>
                <router-link to="/pool" class="text-sky-600 hover:text-sky-700 font-bold whitespace-nowrap">
                  Ledger →
                </router-link>
              </div>
            </div>

            <div v-if="filteredContributions.length === 0" class="fk-card p-10 text-center">
              <div class="w-11 h-11 rounded-2xl bg-sky-50 text-sky-500 flex items-center justify-center mx-auto mb-3">
                <WalletCards class="w-5 h-5" />
              </div>
              <p class="text-sm font-bold text-slate-800">No entries found</p>
              <p class="text-xs text-slate-500 mt-1">
                {{ selectedDateIso ? 'No pool payments recorded on this date.' : 'Try changing the filter or open Monthly Pool to initialize a cycle.' }}
              </p>
            </div>

            <div v-else class="space-y-2.5">
              <div
                v-for="item in filteredContributions"
                :key="item.id"
                class="fk-card fk-card-hover p-3.5 sm:p-4 flex items-center justify-between gap-3"
              >
                <div class="flex items-center gap-3 min-w-0">
                  <div class="w-11 h-11 rounded-[14px] bg-[#F0F9FF] border border-sky-100 overflow-hidden flex items-center justify-center shrink-0">
                    <img
                      v-if="item.avatar_url"
                      :src="item.avatar_url"
                      :alt="item.user_name"
                      class="w-full h-full object-cover"
                    />
                    <User v-else class="w-5 h-5 text-sky-500" />
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-[14px] font-bold text-slate-900 truncate leading-snug">
                      {{ item.user_name }}
                    </h3>
                    <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-[11px] text-slate-500 mt-0.5">
                      <span>{{ item.payment_mode_name !== '-' ? item.payment_mode_name : 'Not paid yet' }}</span>
                      <span v-if="item.payment_date">• {{ item.payment_date }}</span>
                      <span v-if="item.transaction_reference" class="truncate max-w-[120px]">• {{ item.transaction_reference }}</span>
                    </div>
                  </div>
                </div>

                <div class="text-right shrink-0">
                  <span class="text-[15px] font-extrabold text-slate-900 tabular-nums block leading-tight">
                    {{ formatRupee(item.paid_amount) }}
                  </span>
                  <span
                    class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full mt-1"
                    :class="item.payment_status === 1
                      ? 'bg-[#DCFCE7] text-[#15803D]'
                      : (item.payment_status === 3
                        ? 'bg-amber-100 text-amber-700'
                        : 'bg-rose-100 text-rose-700')"
                  >
                    {{ item.payment_status_name }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Collection Breakdown Card (Light Green Progress Theme!) -->
          <div class="space-y-4">
            <div class="fk-card p-5">
              <div class="flex items-start justify-between gap-2 mb-4">
                <div>
                  <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight">
                    Pool Progress
                  </h2>
                  <p class="text-xs text-slate-500 mt-0.5">Current month collection status</p>
                </div>
                <span
                  v-if="activePool"
                  class="px-2.5 py-1 rounded-full bg-[#DCFCE7] text-[#15803D] text-[11px] font-extrabold tabular-nums"
                >
                  {{ activePool.percentage }}%
                </span>
              </div>

              <div v-if="activePool" class="space-y-4">
                <div>
                  <div class="flex justify-between text-xs mb-1.5">
                    <span class="font-semibold text-slate-600">Collected</span>
                    <span class="font-bold text-slate-900 tabular-nums">
                      {{ formatRupee(activePool.total_collected) }} / {{ formatRupee(activePool.total_target) }}
                    </span>
                  </div>
                  <div class="w-full h-2.5 rounded-full bg-[#ECF1F4] overflow-hidden">
                    <div
                      class="h-full rounded-full bg-gradient-to-r from-[#4ADE80] to-[#16A34A] transition-all duration-500"
                      :style="{ width: activePool.percentage + '%' }"
                    ></div>
                  </div>
                </div>

                <div class="grid grid-cols-3 gap-2">
                  <div class="p-3 rounded-2xl bg-[#DCFCE7]/75 border border-emerald-200/80 text-center">
                    <span class="block text-lg font-extrabold text-[#065F46] tabular-nums">{{ activePool.paid_count }}</span>
                    <span class="text-[11px] font-semibold text-[#15803D]">Paid</span>
                  </div>
                  <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200/80 text-center">
                    <span class="block text-lg font-extrabold text-amber-700 tabular-nums">{{ activePool.partial_count }}</span>
                    <span class="text-[11px] font-semibold text-amber-600">Partial</span>
                  </div>
                  <div class="p-3 rounded-2xl bg-rose-50 border border-rose-200/80 text-center">
                    <span class="block text-lg font-extrabold text-rose-700 tabular-nums">{{ activePool.pending_count }}</span>
                    <span class="text-[11px] font-semibold text-rose-600">Pending</span>
                  </div>
                </div>

                <button
                  @click="shareOnWhatsApp"
                  class="w-full py-3 px-4 rounded-2xl fk-btn-blue font-bold text-xs flex items-center justify-center gap-2 cursor-pointer"
                >
                  <Share2 class="w-4 h-4" />
                  <span>Share Pool Summary on WhatsApp</span>
                </button>
              </div>
              <div v-else class="text-xs text-slate-500 py-6 text-center">
                No active monthly pool cycle.
                <router-link to="/pool" class="block mt-2 text-sky-600 font-bold">Create Pool Cycle →</router-link>
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import SectionTabs from '@/components/common/SectionTabs.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import apiClient from '@/api/axios';
import { formatRupee } from '@/utils/format';
import {
  Users,
  WalletCards,
  PieChart,
  AlertTriangle,
  Loader2,
  ChevronLeft,
  ChevronRight,
  Share2,
  User,
  X,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();
const loading = ref(true);
const stats = ref({ active_members: 0, total_members: 0, admin_count: 0, pools_count: 0 });
const activePool = ref(null);
const myContribution = ref(null);
const recentContributions = ref([]);
const membersPreview = ref([]);

const activeStatusFilter = ref('all');
const weekOffset = ref(0);
const selectedDateIso = ref('');

const currentMonthYear = new Date().toLocaleString('en-US', { month: 'long', year: 'numeric' });
const todayFullLabel = new Date().toLocaleDateString('en-GB', {
  weekday: 'long',
  day: 'numeric',
  month: 'short',
});

const toIsoDate = (d) => {
  const yr = d.getFullYear();
  const mo = String(d.getMonth() + 1).padStart(2, '0');
  const dy = String(d.getDate()).padStart(2, '0');
  return `${yr}-${mo}-${dy}`;
};

const todayIso = toIsoDate(new Date());

// Build 7-day strip starting around today (Monday-based or Tuesday-based; Monday start is clean)
const weekDays = computed(() => {
  const base = new Date();
  base.setHours(0, 0, 0, 0);
  base.setDate(base.getDate() - 1 + weekOffset.value * 7);

  return Array.from({ length: 7 }, (_, i) => {
    const d = new Date(base);
    d.setDate(base.getDate() + i);
    const iso = toIsoDate(d);
    const matches = recentContributions.value.filter((c) => c.payment_date === iso);
    const total = matches.reduce((sum, c) => sum + Number(c.paid_amount || 0), 0);
    return {
      iso,
      weekday: d.toLocaleDateString('en-US', { weekday: 'short' }),
      dayNum: d.getDate(),
      monthShort: d.toLocaleDateString('en-US', { month: 'short' }),
      isToday: iso === todayIso,
      count: matches.length,
      total,
    };
  });
});

const weekRangeLabel = computed(() => {
  if (!weekDays.value.length) return '';
  const first = weekDays.value[0];
  const last = weekDays.value[weekDays.value.length - 1];
  return `${first.dayNum} ${first.monthShort} to ${last.dayNum} ${last.monthShort}`;
});

const selectedDayTitle = computed(() => {
  if (!selectedDateIso.value) return 'Today';
  const match = weekDays.value.find((d) => d.iso === selectedDateIso.value);
  return match?.isToday ? 'Today' : (match ? `${match.weekday} ${match.dayNum} ${match.monthShort}` : 'Selected Day');
});

const isDayHighlighted = (day) => {
  return selectedDateIso.value ? day.iso === selectedDateIso.value : day.isToday;
};

const shiftWeek = (delta) => {
  weekOffset.value += delta;
};

const toggleDateFilter = (iso) => {
  selectedDateIso.value = selectedDateIso.value === iso ? '' : iso;
};

const paidCount = computed(() => recentContributions.value.filter((c) => c.payment_status === 1).length);
const partialCount = computed(() => recentContributions.value.filter((c) => c.payment_status === 3).length);
const pendingCount = computed(() => recentContributions.value.filter((c) => c.payment_status !== 1 && c.payment_status !== 3).length);

const statusPills = computed(() => [
  { value: 'all', label: 'All', count: recentContributions.value.length },
  { value: 'paid', label: 'Paid', count: paidCount.value },
  { value: 'partial', label: 'Partial', count: partialCount.value },
  { value: 'pending', label: 'Pending', count: pendingCount.value },
]);

const filteredContributions = computed(() => {
  return recentContributions.value.filter((item) => {
    if (selectedDateIso.value && item.payment_date !== selectedDateIso.value) {
      return false;
    }
    if (activeStatusFilter.value === 'paid') return item.payment_status === 1;
    if (activeStatusFilter.value === 'partial') return item.payment_status === 3;
    if (activeStatusFilter.value === 'pending') return item.payment_status !== 1 && item.payment_status !== 3;
    return true;
  });
});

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
    toast.error(err.response?.data?.message || 'Failed to load dashboard.');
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
