<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Daily Duties &amp; Discipline</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Chore Wheel
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Auto-rotation at 12:00 AM • ₹50 auto-fine &amp; -30 Karma after 11:00 PM IST
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <div class="flex items-center gap-2 px-3 py-2 rounded-2xl bg-white border border-[#E6ECF0] shadow-xs">
            <CalendarDays class="w-4 h-4 text-sky-600 shrink-0" />
            <input
              v-model="selectedDate"
              @change="fetchBoard(1)"
              type="date"
              aria-label="Duty date"
              class="text-xs font-bold text-slate-800 bg-transparent focus:outline-none cursor-pointer"
            />
          </div>

          <button
            v-if="canEditChores"
            :disabled="rotating"
            @click="triggerRotate"
            class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-slate-700 text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
          >
            <RefreshCw class="w-3.5 h-3.5" :class="rotating ? 'animate-spin' : ''" />
            <span>{{ rotating ? 'Please wait...' : 'Assign Wheel' }}</span>
          </button>

          <button
            v-if="canEditChores"
            @click="openMasterModal"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer"
          >
            <Settings2 class="w-4 h-4" />
            <span>Manage Chores</span>
          </button>
        </div>
      </div>

      <!-- Toast -->
      <div
        v-if="toast.message"
        class="px-4 py-3 rounded-2xl text-xs font-bold flex items-center justify-between gap-3 border shadow-xs"
        :class="toast.type === 'error'
          ? 'bg-rose-50 text-rose-700 border-rose-200'
          : 'bg-[#DCFCE7] text-[#15803D] border-emerald-200'"
      >
        <span>{{ toast.message }}</span>
        <button @click="toast.message = ''" class="cursor-pointer opacity-70 hover:opacity-100">
          <X class="w-4 h-4" />
        </button>
      </div>

      <!-- KPI Cards -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pending Today</p>
          <p class="text-2xl font-extrabold text-amber-600 mt-1">{{ board.kpis.pending_today }}</p>
        </div>
        <div class="fk-card p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Done Today</p>
          <p class="text-2xl font-extrabold text-emerald-600 mt-1">{{ board.kpis.completed_today }}</p>
        </div>
        <div class="fk-card p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Unpaid Fines</p>
          <p class="text-2xl font-extrabold text-rose-600 mt-1">₹{{ formatMoney(board.kpis.unpaid_fines_total) }}</p>
        </div>
        <div class="fk-card p-4">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Common Fund</p>
          <p class="text-2xl font-extrabold text-sky-600 mt-1">₹{{ formatMoney(board.kpis.common_fund_balance) }}</p>
        </div>
      </div>

      <!-- Section Tabs -->
      <div class="bg-white border border-[#E6ECF0] rounded-[18px] p-1.5 shadow-[0_2px_10px_rgba(15,23,42,0.035)] grid grid-cols-2 sm:grid-cols-4 gap-1.5">
        <button
          @click="switchTab('wheel')"
          class="flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'wheel' ? 'fk-btn-blue' : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <ListChecks class="w-4 h-4 shrink-0" />
          <span>Wheel &amp; History</span>
        </button>

        <button
          @click="switchTab('swaps')"
          class="flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'swaps' ? 'fk-btn-blue' : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <ArrowLeftRight class="w-4 h-4 shrink-0" />
          <span>Duty Swaps</span>
          <span
            v-if="board.open_swaps.length > 0"
            class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold leading-none"
            :class="activeTab === 'swaps' ? 'bg-white/25 text-white' : 'bg-sky-100 text-sky-700'"
          >
            {{ board.open_swaps.length }}
          </span>
        </button>

        <button
          @click="switchTab('penalties')"
          class="flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'penalties' ? 'fk-btn-blue' : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <AlertTriangle class="w-4 h-4 shrink-0" />
          <span>Penalties</span>
        </button>

        <button
          @click="switchTab('fund')"
          class="flex items-center justify-center gap-1.5 py-2.5 px-2 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'fund' ? 'fk-btn-blue' : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <PiggyBank class="w-4 h-4 shrink-0" />
          <span>Common Fund</span>
        </button>
      </div>

      <!-- TAB 1: WHEEL & HISTORY -->
      <template v-if="activeTab === 'wheel'">
        <!-- Open Duty Swap Requests -->
        <div
          v-if="board.open_swaps.length > 0"
          class="bg-[#F0F9FF] border border-sky-200 rounded-[20px] p-4 space-y-3"
        >
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-sky-900 flex items-center gap-2">
              <ArrowLeftRight class="w-4 h-4 text-sky-600" />
              <span>Open Swap Requests ({{ board.open_swaps.length }})</span>
            </h2>
            <span class="text-[11px] font-bold text-emerald-700 bg-[#DCFCE7] px-2.5 py-0.5 rounded-full">
              Accept = +20 Karma
            </span>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div
              v-for="swap in board.open_swaps"
              :key="swap.id"
              class="bg-white border border-sky-100 rounded-2xl p-3.5 flex flex-col justify-between gap-3"
            >
              <div class="min-w-0">
                <p class="text-xs font-extrabold text-slate-900">
                  {{ swap.chore_icon }} {{ swap.chore_name }} • {{ formatDate(swap.duty_date) }}
                </p>
                <p class="text-xs text-slate-600 mt-1">
                  From <strong>{{ swap.requester_name }}</strong> → {{ swap.target_user_name }}
                </p>
                <p v-if="swap.reason && swap.reason !== '-'" class="text-[11px] text-slate-500 mt-1">
                  {{ swap.reason }}
                </p>
              </div>

              <div class="flex items-center gap-2">
                <template v-if="canActOnSwap(swap)">
                  <button
                    :disabled="swapActionId === swap.id"
                    @click="handleAcceptSwap(swap.id)"
                    class="flex-1 py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60"
                  >
                    {{ swapActionId === swap.id ? 'Please wait...' : 'Accept (+20)' }}
                  </button>
                  <button
                    :disabled="swapActionId === swap.id"
                    @click="handleRejectSwap(swap.id)"
                    class="py-2 px-3 rounded-xl bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer disabled:opacity-60"
                  >
                    Reject
                  </button>
                </template>
                <button
                  v-else-if="Number(swap.requested_by) === Number(authStore.user?.id) || canDeleteChores"
                  :disabled="swapActionId === swap.id"
                  @click="handleCancelSwap(swap.id)"
                  class="py-2 px-3 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold cursor-pointer disabled:opacity-60"
                >
                  {{ swapActionId === swap.id ? 'Please wait...' : 'Cancel Request' }}
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Today's Chore Wheel Cards -->
        <div class="space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-extrabold text-slate-900">
              Assignments for {{ formatDate(board.duty_date) }}
            </h2>
            <span
              class="text-xs font-bold px-3 py-1 rounded-full inline-flex items-center gap-1.5"
              :class="board.is_past_cutoff
                ? 'bg-rose-50 text-rose-600 border border-rose-200/80'
                : 'bg-sky-50 text-sky-700 border border-sky-200/80'"
            >
              <Clock class="w-3.5 h-3.5" />
              <span>{{ countdownText }}</span>
            </span>
          </div>

          <div v-if="loading" class="fk-card p-10 text-center text-xs font-semibold text-slate-500">
            Loading chore wheel...
          </div>

          <div v-else-if="board.today_logs.length === 0" class="fk-card p-8 text-center space-y-3">
            <p class="text-sm font-bold text-slate-700">No duties assigned for {{ formatDate(board.duty_date) }}</p>
            <div v-if="canEditChores" class="flex flex-wrap items-center justify-center gap-2">
              <button
                v-if="masterChores.length === 0"
                :disabled="seedingDefaults"
                @click="seedDefaultChores"
                class="px-4 py-2 rounded-xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer disabled:opacity-60"
              >
                {{ seedingDefaults ? 'Please wait...' : 'Load 4 Default Duties' }}
              </button>
              <button
                :disabled="rotating"
                @click="triggerRotate"
                class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60"
              >
                {{ rotating ? 'Please wait...' : 'Generate Assignments' }}
              </button>
            </div>
          </div>

          <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div
              v-for="log in board.today_logs"
              :key="log.id"
              class="fk-card p-5 flex flex-col justify-between gap-4 border"
              :class="log.is_mine && log.duty_status === 1 ? 'border-sky-300 ring-1 ring-sky-100' : 'border-[#E6ECF0]'"
            >
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-start gap-3 min-w-0">
                  <div class="w-11 h-11 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0] flex items-center justify-center text-xl shrink-0">
                    {{ log.chore_icon }}
                  </div>
                  <div class="min-w-0">
                    <h3 class="text-sm font-extrabold text-slate-900 truncate">{{ log.chore_name }}</h3>
                    <p class="text-xs text-slate-500 mt-0.5">
                      Assigned to <strong class="text-slate-800">{{ log.assigned_user_name }}</strong>
                    </p>
                    <p v-if="log.swapped_with_user_name" class="text-[11px] font-semibold text-sky-600 mt-0.5">
                      Swapped from {{ log.swapped_with_user_name }}
                    </p>
                  </div>
                </div>

                <span
                  class="px-2.5 py-1 rounded-full text-[11px] font-bold shrink-0"
                  :class="statusBadgeClass(log.duty_status)"
                >
                  {{ log.duty_status_label }}
                </span>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-slate-500">
                <span>Fine: ₹{{ formatMoney(log.default_fine_amount) }}</span>
                <span v-if="log.karma_awarded !== 0" :class="log.karma_awarded > 0 ? 'text-emerald-600' : 'text-rose-600'">
                  {{ log.karma_awarded > 0 ? `+${log.karma_awarded}` : log.karma_awarded }} Karma
                </span>
                <button
                  v-if="log.proof_image_url"
                  @click="openProof(log.proof_image_url)"
                  class="text-sky-600 hover:underline font-bold cursor-pointer"
                >
                  View Proof
                </button>
              </div>

              <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-[#F1F5F9]">
                <button
                  v-if="log.duty_status === 1 && ((log.is_mine && canAddChores) || canEditChores)"
                  @click="openDoneModal(log)"
                  class="flex-1 py-2 px-3 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer"
                >
                  Mark Done
                </button>
                <button
                  v-if="log.duty_status === 1 && log.is_mine && canAddChores && !log.open_swap_id"
                  @click="openSwapModal(log)"
                  class="py-2 px-3 rounded-xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer"
                >
                  Swap Duty
                </button>
                <span
                  v-if="log.duty_status === 1 && log.open_swap_id"
                  class="text-[11px] font-bold text-sky-600 px-2"
                >
                  Swap Open
                </span>
                <button
                  v-if="canEditChores"
                  @click="openOverrideModal(log)"
                  class="py-2 px-3 rounded-xl bg-slate-50 hover:bg-slate-100 text-slate-600 text-xs font-bold cursor-pointer ml-auto"
                >
                  Override
                </button>
              </div>
            </div>
          </div>
        </div>

        <!-- Duty History Table -->
        <div class="fk-card p-5 space-y-4">
          <div class="flex flex-wrap items-center gap-2.5">
            <h2 class="text-sm font-extrabold text-slate-900 mr-2">Duty History</h2>

            <select
              v-model="filters.duty_status"
              @change="fetchBoard(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Statuses</option>
              <option value="1">Pending</option>
              <option value="2">Done</option>
              <option value="3">Swapped</option>
              <option value="4">Fined</option>
            </select>

            <select
              v-model="filters.chore_id"
              @change="fetchBoard(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Chores</option>
              <option v-for="chore in masterChores" :key="chore.id" :value="chore.id">
                {{ chore.chore_name }}
              </option>
            </select>

            <select
              v-model="filters.user_id"
              @change="fetchBoard(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Members</option>
              <option v-for="member in members" :key="member.id" :value="member.id">
                {{ member.name }}
              </option>
            </select>

            <div class="ml-auto relative w-full sm:w-56">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="filters.search"
                @input="debouncedSearch"
                type="text"
                placeholder="Search..."
                class="w-full h-9 pl-8 pr-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:border-sky-300"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                  <th class="py-2.5 px-2 text-center w-12">#</th>
                  <th class="py-2.5 px-2">Date</th>
                  <th class="py-2.5 px-2">Duty</th>
                  <th class="py-2.5 px-2">Member</th>
                  <th class="py-2.5 px-2 text-center">Karma</th>
                  <th class="py-2.5 px-2 text-center">Status</th>
                  <th class="py-2.5 px-2 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#F1F5F9]">
                <tr v-if="history.length === 0">
                  <td colspan="7" class="py-8 text-center text-slate-400 font-medium">No chore logs found.</td>
                </tr>
                <tr v-for="(row, idx) in history" :key="row.id" class="hover:bg-[#F8FAFC]">
                  <td class="py-3 px-2 text-center font-bold text-slate-500">
                    {{ (pagination.current_page - 1) * pagination.per_page + idx + 1 }}
                  </td>
                  <td class="py-3 px-2 font-semibold text-slate-700 whitespace-nowrap">{{ formatDate(row.duty_date) }}</td>
                  <td class="py-3 px-2 font-bold text-slate-900">{{ row.chore_icon }} {{ row.chore_name }}</td>
                  <td class="py-3 px-2 text-slate-700">{{ row.assigned_user_name }}</td>
                  <td class="py-3 px-2 text-center font-bold" :class="row.karma_awarded > 0 ? 'text-emerald-600' : (row.karma_awarded < 0 ? 'text-rose-600' : 'text-slate-400')">
                    {{ row.karma_awarded === 0 ? '-' : (row.karma_awarded > 0 ? `+${row.karma_awarded}` : row.karma_awarded) }}
                  </td>
                  <td class="py-3 px-2 text-center">
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold" :class="statusBadgeClass(row.duty_status)">
                      {{ row.duty_status_label }}
                    </span>
                  </td>
                  <td class="py-3 px-2 text-center whitespace-nowrap">
                    <button
                      v-if="row.proof_image_url"
                      @click="openProof(row.proof_image_url)"
                      class="px-2 py-1 rounded-lg bg-sky-50 text-sky-700 font-bold text-[11px] cursor-pointer mr-1"
                    >
                      Proof
                    </button>
                    <button
                      v-if="canEditChores"
                      @click="openOverrideModal(row)"
                      class="px-2 py-1 rounded-lg bg-slate-100 text-slate-700 font-bold text-[11px] cursor-pointer"
                    >
                      Edit
                    </button>
                    <span v-else-if="!row.proof_image_url" class="text-slate-400">-</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2 border-t border-[#F1F5F9] text-xs text-slate-500 font-medium">
            <span>
              Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} results
            </span>
            <div class="flex items-center gap-1.5">
              <button
                :disabled="pagination.current_page <= 1"
                @click="fetchBoard(pagination.current_page - 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Prev
              </button>
              <span class="px-3 py-1.5 font-bold text-slate-800">
                {{ pagination.current_page }} / {{ pagination.last_page }}
              </span>
              <button
                :disabled="pagination.current_page >= pagination.last_page"
                @click="fetchBoard(pagination.current_page + 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          </div>
        </div>
      </template>

      <!-- TAB 2: DUTY SWAPS -->
      <template v-else-if="activeTab === 'swaps'">
        <div class="fk-card p-5 space-y-4">
          <div class="flex flex-wrap items-center gap-2.5">
            <h2 class="text-sm font-extrabold text-slate-900 mr-2">Duty Swap Requests &amp; History</h2>

            <select
              v-model="swapFilters.swap_status"
              @change="fetchSwaps(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Statuses</option>
              <option value="1">Open</option>
              <option value="2">Accepted</option>
              <option value="3">Rejected</option>
              <option value="4">Cancelled</option>
            </select>

            <span class="text-[11px] font-bold text-emerald-700 bg-[#DCFCE7] px-2.5 py-1 rounded-full">
              Accept = +20 Karma
            </span>

            <div class="ml-auto relative w-full sm:w-56">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="swapFilters.search"
                @input="debouncedSwapSearch"
                type="text"
                placeholder="Search..."
                class="w-full h-9 pl-8 pr-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:border-sky-300"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                  <th class="py-2.5 px-2 text-center w-12">#</th>
                  <th class="py-2.5 px-2">Duty Date</th>
                  <th class="py-2.5 px-2">Duty</th>
                  <th class="py-2.5 px-2">From</th>
                  <th class="py-2.5 px-2">Target / Accepted By</th>
                  <th class="py-2.5 px-2">Reason</th>
                  <th class="py-2.5 px-2 text-center">Status</th>
                  <th class="py-2.5 px-2 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#F1F5F9]">
                <tr v-if="swapsLoading">
                  <td colspan="8" class="py-8 text-center text-slate-400 font-medium">Loading swap requests...</td>
                </tr>
                <tr v-else-if="swapHistory.length === 0">
                  <td colspan="8" class="py-8 text-center text-slate-400 font-medium">No swap requests found.</td>
                </tr>
                <tr v-for="(swap, idx) in swapHistory" :key="swap.id" class="hover:bg-[#F8FAFC]">
                  <td class="py-3 px-2 text-center font-bold text-slate-500">
                    {{ (swapPagination.current_page - 1) * swapPagination.per_page + idx + 1 }}
                  </td>
                  <td class="py-3 px-2 font-semibold text-slate-700 whitespace-nowrap">{{ formatDate(swap.duty_date) }}</td>
                  <td class="py-3 px-2 font-bold text-slate-900 whitespace-nowrap">{{ swap.chore_icon }} {{ swap.chore_name }}</td>
                  <td class="py-3 px-2 text-slate-700">{{ swap.requester_name }}</td>
                  <td class="py-3 px-2 text-slate-700">
                    {{ swap.swap_status === 2 ? swap.accepter_name : (swap.target_user_name !== '-' ? swap.target_user_name : 'Open to All') }}
                  </td>
                  <td class="py-3 px-2 text-slate-600">{{ swap.reason }}</td>
                  <td class="py-3 px-2 text-center">
                    <span class="px-2.5 py-1 rounded-full text-[11px] font-bold" :class="swapStatusBadgeClass(swap.swap_status)">
                      {{ swap.swap_status_label }}
                    </span>
                  </td>
                  <td class="py-3 px-2 text-center whitespace-nowrap">
                    <template v-if="Number(swap.swap_status) === 1 && canActOnSwap(swap)">
                      <button
                        :disabled="swapActionId === swap.id"
                        @click="handleAcceptSwap(swap.id)"
                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] cursor-pointer disabled:opacity-60 mr-1"
                      >
                        {{ swapActionId === swap.id ? 'Please wait...' : 'Accept' }}
                      </button>
                      <button
                        :disabled="swapActionId === swap.id"
                        @click="handleRejectSwap(swap.id)"
                        class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 font-bold text-[11px] cursor-pointer disabled:opacity-60"
                      >
                        Reject
                      </button>
                    </template>
                    <button
                      v-else-if="Number(swap.swap_status) === 1 && (Number(swap.requested_by) === Number(authStore.user?.id) || canDeleteChores)"
                      :disabled="swapActionId === swap.id"
                      @click="handleCancelSwap(swap.id)"
                      class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[11px] cursor-pointer disabled:opacity-60"
                    >
                      {{ swapActionId === swap.id ? 'Please wait...' : 'Cancel' }}
                    </button>
                    <span v-else class="text-slate-400">-</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2 border-t border-[#F1F5F9] text-xs text-slate-500 font-medium">
            <span>
              Showing {{ swapPagination.from }} to {{ swapPagination.to }} of {{ swapPagination.total }} results
            </span>
            <div class="flex items-center gap-1.5">
              <button
                :disabled="swapPagination.current_page <= 1"
                @click="fetchSwaps(swapPagination.current_page - 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Prev
              </button>
              <span class="px-3 py-1.5 font-bold text-slate-800">
                {{ swapPagination.current_page }} / {{ swapPagination.last_page }}
              </span>
              <button
                :disabled="swapPagination.current_page >= swapPagination.last_page"
                @click="fetchSwaps(swapPagination.current_page + 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          </div>
        </div>
      </template>

      <!-- TAB 3: PENALTIES -->
      <template v-else-if="activeTab === 'penalties'">
        <div class="fk-card p-5 space-y-4">
          <div class="flex flex-wrap items-center gap-2.5">
            <h2 class="text-sm font-extrabold text-slate-900 mr-2">Auto-Fine Ledger</h2>

            <select
              v-model="penaltyFilters.penalty_status"
              @change="fetchPenalties(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Statuses</option>
              <option value="1">Unpaid</option>
              <option value="2">Settled</option>
            </select>

            <div class="ml-auto relative w-full sm:w-56">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="penaltyFilters.search"
                @input="debouncedPenaltySearch"
                type="text"
                placeholder="Search..."
                class="w-full h-9 pl-8 pr-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:border-sky-300"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                  <th class="py-2.5 px-2 text-center w-12">#</th>
                  <th class="py-2.5 px-2">Date</th>
                  <th class="py-2.5 px-2">Member</th>
                  <th class="py-2.5 px-2">Reason</th>
                  <th class="py-2.5 px-2 text-right">Amount</th>
                  <th class="py-2.5 px-2 text-center">Status</th>
                  <th class="py-2.5 px-2 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#F1F5F9]">
                <tr v-if="penalties.length === 0">
                  <td colspan="7" class="py-8 text-center text-slate-400 font-medium">No penalties recorded.</td>
                </tr>
                <tr v-for="(item, idx) in penalties" :key="item.id" class="hover:bg-[#F8FAFC]">
                  <td class="py-3 px-2 text-center font-bold text-slate-500">
                    {{ (penaltyPagination.current_page - 1) * penaltyPagination.per_page + idx + 1 }}
                  </td>
                  <td class="py-3 px-2 font-semibold text-slate-700 whitespace-nowrap">{{ formatDate(item.fine_date) }}</td>
                  <td class="py-3 px-2 font-bold text-slate-900">{{ item.member_name }}</td>
                  <td class="py-3 px-2 text-slate-600">{{ item.reason }}</td>
                  <td class="py-3 px-2 text-right font-extrabold text-rose-600">₹{{ formatMoney(item.amount) }}</td>
                  <td class="py-3 px-2 text-center">
                    <span
                      class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                      :class="item.penalty_status === 2 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-50 text-rose-600'"
                    >
                      {{ item.penalty_status_label }}
                    </span>
                  </td>
                  <td class="py-3 px-2 text-center">
                    <button
                      v-if="item.penalty_status === 1 && canEditChores"
                      :disabled="settlingId === item.id"
                      @click="handleSettlePenalty(item.id)"
                      class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer disabled:opacity-60"
                    >
                      {{ settlingId === item.id ? 'Please wait...' : 'Mark Paid' }}
                    </button>
                    <span v-else class="text-slate-400">{{ item.settled_by_name || '-' }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2 border-t border-[#F1F5F9] text-xs text-slate-500 font-medium">
            <span>
              Showing {{ penaltyPagination.from }} to {{ penaltyPagination.to }} of {{ penaltyPagination.total }} results
            </span>
            <div class="flex items-center gap-1.5">
              <button
                :disabled="penaltyPagination.current_page <= 1"
                @click="fetchPenalties(penaltyPagination.current_page - 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Prev
              </button>
              <span class="px-3 py-1.5 font-bold text-slate-800">
                {{ penaltyPagination.current_page }} / {{ penaltyPagination.last_page }}
              </span>
              <button
                :disabled="penaltyPagination.current_page >= penaltyPagination.last_page"
                @click="fetchPenalties(penaltyPagination.current_page + 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          </div>
        </div>
      </template>

      <!-- TAB 3: COMMON FUND -->
      <template v-else>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div class="fk-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Penalty Inflow</p>
            <p class="text-xl font-extrabold text-emerald-600 mt-1">₹{{ formatMoney(fundSummary.total_inflow) }}</p>
          </div>
          <div class="fk-card p-4">
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Party / Cleaning Spend</p>
            <p class="text-xl font-extrabold text-rose-600 mt-1">₹{{ formatMoney(fundSummary.total_spend) }}</p>
          </div>
        </div>

        <div class="fk-card p-5 space-y-4">
          <div class="flex flex-wrap items-center gap-2.5">
            <h2 class="text-sm font-extrabold text-slate-900 mr-2">Fund Ledger</h2>

            <select
              v-model="fundFilterType"
              @change="fetchCommonFund(1)"
              class="h-9 px-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none"
            >
              <option value="0">All Types</option>
              <option value="1">Penalty Inflow</option>
              <option value="2">Party Spend</option>
              <option value="3">Deep Cleaning</option>
            </select>

            <button
              v-if="canEditChores"
              @click="openFundSpendModal"
              class="px-3.5 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer"
            >
              Record Spend
            </button>

            <div class="ml-auto relative w-full sm:w-56">
              <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                v-model="fundSearch"
                @input="debouncedFundSearch"
                type="text"
                placeholder="Search..."
                class="w-full h-9 pl-8 pr-3 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:border-sky-300"
              />
            </div>
          </div>

          <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-400">
                  <th class="py-2.5 px-2 text-center w-12">#</th>
                  <th class="py-2.5 px-2">Date</th>
                  <th class="py-2.5 px-2">Type</th>
                  <th class="py-2.5 px-2">Notes</th>
                  <th class="py-2.5 px-2">Logged By</th>
                  <th class="py-2.5 px-2 text-right">Amount</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#F1F5F9]">
                <tr v-if="fundEntries.length === 0">
                  <td colspan="6" class="py-8 text-center text-slate-400 font-medium">No fund transactions yet.</td>
                </tr>
                <tr v-for="(entry, idx) in fundEntries" :key="entry.id" class="hover:bg-[#F8FAFC]">
                  <td class="py-3 px-2 text-center font-bold text-slate-500">
                    {{ (fundPagination.current_page - 1) * fundPagination.per_page + idx + 1 }}
                  </td>
                  <td class="py-3 px-2 font-semibold text-slate-700 whitespace-nowrap">{{ formatDate(entry.transaction_date) }}</td>
                  <td class="py-3 px-2">
                    <span
                      class="px-2.5 py-1 rounded-full text-[11px] font-bold"
                      :class="entry.transaction_type === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-amber-50 text-amber-700'"
                    >
                      {{ entry.transaction_type_label }}
                    </span>
                  </td>
                  <td class="py-3 px-2 text-slate-600">{{ entry.notes }}</td>
                  <td class="py-3 px-2 text-slate-700">{{ entry.logged_by_name }}</td>
                  <td
                    class="py-3 px-2 text-right font-extrabold"
                    :class="entry.transaction_type === 1 ? 'text-emerald-600' : 'text-rose-600'"
                  >
                    {{ entry.transaction_type === 1 ? '+' : '-' }}₹{{ formatMoney(entry.amount) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2 border-t border-[#F1F5F9] text-xs text-slate-500 font-medium">
            <span>
              Showing {{ fundPagination.from }} to {{ fundPagination.to }} of {{ fundPagination.total }} results
            </span>
            <div class="flex items-center gap-1.5">
              <button
                :disabled="fundPagination.current_page <= 1"
                @click="fetchCommonFund(fundPagination.current_page - 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Prev
              </button>
              <span class="px-3 py-1.5 font-bold text-slate-800">
                {{ fundPagination.current_page }} / {{ fundPagination.last_page }}
              </span>
              <button
                :disabled="fundPagination.current_page >= fundPagination.last_page"
                @click="fetchCommonFund(fundPagination.current_page + 1)"
                class="px-3 py-1.5 rounded-xl border border-[#E6ECF0] bg-white font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          </div>
        </div>
      </template>
    </div>

    <!-- Mark Done Modal -->
    <div v-if="doneModal.open" @click.self="closeDoneModal" class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-md rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Complete Duty</h3>
          <button @click="closeDoneModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <p class="text-xs text-slate-600">
          <strong>{{ doneModal.log?.chore_icon }} {{ doneModal.log?.chore_name }}</strong> ({{ formatDate(doneModal.log?.duty_date) }})
        </p>

        <form @submit.prevent="submitMarkDone" class="space-y-3">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Proof Photo / PDF</label>
            <input
              ref="proofFileInput"
              type="file"
              accept=".jpg,.jpeg,.png,.gif,.pdf"
              @change="onProofFileChange"
              class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:bg-sky-50 file:text-sky-700 file:font-bold"
            />
            <p v-if="doneModal.error" class="text-[11px] font-semibold text-rose-600 mt-1">{{ doneModal.error }}</p>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Notes</label>
            <textarea
              v-model="doneModal.notes"
              rows="2"
              class="w-full rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            ></textarea>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2">
            <button type="button" @click="closeDoneModal" class="px-4 py-2 rounded-xl border border-[#E6ECF0] text-xs font-bold text-slate-700 cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="doneModal.submitting" class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60">
              {{ doneModal.submitting ? 'Please wait...' : 'Confirm Done' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Swap Request Modal -->
    <div v-if="swapModal.open" @click.self="closeSwapModal" class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-md rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Request Duty Swap</h3>
          <button @click="closeSwapModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitSwapRequest" class="space-y-3">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Request To</label>
            <select
              v-model="swapModal.target_user_id"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option value="">Open to All Roommates</option>
              <option
                v-for="member in swapTargetMembers"
                :key="member.id"
                :value="member.id"
              >
                {{ member.name }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Reason</label>
            <textarea
              v-model="swapModal.reason"
              @input="swapModal.error = ''"
              rows="2"
              class="w-full rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            ></textarea>
          </div>

          <p v-if="swapModal.error" class="text-[11px] font-semibold text-rose-600">{{ swapModal.error }}</p>

          <div class="flex items-center justify-end gap-2 pt-2">
            <button type="button" @click="closeSwapModal" class="px-4 py-2 rounded-xl border border-[#E6ECF0] text-xs font-bold text-slate-700 cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="swapModal.submitting" class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60">
              {{ swapModal.submitting ? 'Please wait...' : 'Post Swap' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Admin Override Modal -->
    <div v-if="overrideModal.open" @click.self="closeOverrideModal" class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-md rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Override Duty</h3>
          <button @click="closeOverrideModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitOverride" class="space-y-3">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Status <span class="text-rose-500">*</span>
            </label>
            <select
              v-model="overrideModal.duty_status"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option :value="1">Pending</option>
              <option :value="2">Done</option>
              <option :value="3">Swapped</option>
              <option :value="4">Fined</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Assigned Member</label>
            <select
              v-model="overrideModal.assigned_user_id"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option v-for="member in members" :key="member.id" :value="member.id">
                {{ member.name }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Notes</label>
            <textarea
              v-model="overrideModal.notes"
              @input="overrideModal.error = ''"
              rows="2"
              class="w-full rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            ></textarea>
          </div>

          <p v-if="overrideModal.error" class="text-[11px] font-semibold text-rose-600">{{ overrideModal.error }}</p>

          <div class="flex items-center justify-end gap-2 pt-2">
            <button type="button" @click="closeOverrideModal" class="px-4 py-2 rounded-xl border border-[#E6ECF0] text-xs font-bold text-slate-700 cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="overrideModal.submitting" class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60">
              {{ overrideModal.submitting ? 'Please wait...' : 'Save Changes' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Master Chores Manager Modal -->
    <div v-if="masterModal.open" @click.self="closeMasterModal" class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-2xl rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Manage Household Chores</h3>
          <button @click="closeMasterModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="saveMasterChore" class="grid grid-cols-1 sm:grid-cols-12 gap-3 p-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0]">
          <div class="sm:col-span-6">
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Chore Name <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="masterModal.form.chore_name"
              @input="masterModal.error = ''"
              type="text"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="block text-xs font-bold text-slate-700 mb-1">Icon</label>
            <input
              v-model="masterModal.form.icon"
              type="text"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs text-center text-slate-800 focus:outline-none"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Fine (₹) <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="masterModal.form.default_fine_amount"
              @input="masterModal.error = ''"
              type="number"
              min="1"
              step="1"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs text-slate-800 focus:outline-none"
            />
          </div>

          <div class="sm:col-span-2">
            <label class="block text-xs font-bold text-slate-700 mb-1">Order</label>
            <input
              v-model="masterModal.form.order_seq"
              type="number"
              min="1"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs text-slate-800 focus:outline-none"
            />
          </div>

          <div class="sm:col-span-4">
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Frequency <span class="text-rose-500">*</span>
            </label>
            <select
              v-model="masterModal.form.frequency"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option :value="1">Daily</option>
              <option :value="2">Weekly</option>
            </select>
          </div>

          <div class="sm:col-span-4">
            <label class="block text-xs font-bold text-slate-700 mb-1">Status</label>
            <select
              v-model="masterModal.form.status"
              class="w-full h-9 rounded-xl border border-[#E6ECF0] bg-white px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option :value="1">Active</option>
              <option :value="2">Inactive</option>
            </select>
          </div>

          <div class="sm:col-span-4 flex items-end gap-2">
            <button
              type="submit"
              :disabled="masterModal.submitting"
              class="flex-1 h-9 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60"
            >
              {{ masterModal.submitting ? 'Please wait...' : (masterModal.editingId ? 'Update' : 'Add Chore') }}
            </button>
            <button
              v-if="masterModal.editingId"
              type="button"
              @click="resetMasterForm"
              class="h-9 px-3 rounded-xl border border-[#E6ECF0] bg-white text-xs font-bold text-slate-600 cursor-pointer"
            >
              Clear
            </button>
          </div>

          <p v-if="masterModal.error" class="sm:col-span-12 text-[11px] font-semibold text-rose-600">
            {{ masterModal.error }}
          </p>
        </form>

        <div class="space-y-2">
          <div v-if="masterModal.list.length === 0" class="py-6 text-center text-xs text-slate-400">
            No chores configured yet.
          </div>
          <div
            v-for="item in masterModal.list"
            :key="item.id"
            class="flex items-center justify-between gap-3 p-3 rounded-2xl border border-[#E6ECF0]"
          >
            <div class="flex items-center gap-3 min-w-0">
              <span class="text-lg">{{ item.icon }}</span>
              <div class="min-w-0">
                <p class="text-xs font-extrabold text-slate-900 truncate">{{ item.chore_name }}</p>
                <p class="text-[11px] text-slate-500">
                  {{ item.frequency_label }} • ₹{{ formatMoney(item.default_fine_amount) }} • Seq #{{ item.order_seq }}
                </p>
              </div>
            </div>
            <div class="flex items-center gap-1.5 shrink-0">
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                :class="item.status === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-50 text-rose-600'"
              >
                {{ item.status_label }}
              </span>
              <button @click="editMasterChore(item)" class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-[11px] font-bold cursor-pointer">
                Edit
              </button>
              <button
                v-if="canDeleteChores"
                @click="openDeleteChoreModal(item)"
                class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-600 text-[11px] font-bold cursor-pointer"
              >
                Delete
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Common Fund Spend Modal -->
    <div v-if="fundModal.open" @click.self="closeFundSpendModal" class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-md rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Record Common Fund Spend</h3>
          <button @click="closeFundSpendModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitFundSpend" class="space-y-3">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Type <span class="text-rose-500">*</span>
            </label>
            <select
              v-model="fundModal.transaction_type"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs font-semibold text-slate-800 focus:outline-none"
            >
              <option :value="2">Party Spend</option>
              <option :value="3">Deep Cleaning Expense</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">
              Amount (₹) <span class="text-rose-500">*</span>
            </label>
            <input
              v-model="fundModal.amount"
              @input="fundModal.error = ''"
              type="number"
              min="1"
              step="0.01"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            />
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Date</label>
            <input
              v-model="fundModal.transaction_date"
              type="date"
              class="w-full h-10 rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 text-xs text-slate-800 focus:outline-none"
            />
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1">Notes</label>
            <textarea
              v-model="fundModal.notes"
              @input="fundModal.error = ''"
              rows="2"
              class="w-full rounded-xl border border-[#E6ECF0] bg-[#F8FAFC] px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-sky-300"
            ></textarea>
          </div>

          <p v-if="fundModal.error" class="text-[11px] font-semibold text-rose-600">{{ fundModal.error }}</p>

          <div class="flex items-center justify-end gap-2 pt-2">
            <button type="button" @click="closeFundSpendModal" class="px-4 py-2 rounded-xl border border-[#E6ECF0] text-xs font-bold text-slate-700 cursor-pointer">
              Cancel
            </button>
            <button type="submit" :disabled="fundModal.submitting" class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60">
              {{ fundModal.submitting ? 'Please wait...' : 'Save Spend' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Delete Chore Confirmation Modal -->
    <div v-if="deleteModal.open" @click.self="closeDeleteChoreModal" class="fixed inset-0 z-[60] bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4">
      <div class="bg-white w-full max-w-sm rounded-[24px] p-5 border border-[#E6ECF0] shadow-2xl space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-extrabold text-slate-900">Delete Chore</h3>
          <button @click="closeDeleteChoreModal" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
            <X class="w-4 h-4" />
          </button>
        </div>

        <p class="text-xs text-slate-600">
          Are you sure you want to delete <strong>{{ deleteModal.item?.chore_name || '-' }}</strong>?
        </p>

        <p v-if="deleteModal.error" class="text-[11px] font-semibold text-rose-600">{{ deleteModal.error }}</p>

        <div class="flex items-center justify-end gap-2 pt-1">
          <button type="button" @click="closeDeleteChoreModal" class="px-4 py-2 rounded-xl border border-[#E6ECF0] text-xs font-bold text-slate-700 cursor-pointer">
            Cancel
          </button>
          <button
            type="button"
            :disabled="deleteModal.submitting"
            @click="confirmDeleteMasterChore"
            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60"
          >
            {{ deleteModal.submitting ? 'Please wait...' : 'Delete' }}
          </button>
        </div>
      </div>
    </div>

    <!-- Proof Lightbox -->
    <div v-if="proofPreviewUrl" @click.self="proofPreviewUrl = ''" class="fixed inset-0 z-50 bg-slate-900/75 flex items-center justify-center p-4">
      <div class="relative bg-white rounded-2xl p-3 max-w-2xl w-full max-h-[85vh] overflow-auto">
        <button @click="proofPreviewUrl = ''" class="absolute top-3 right-3 w-8 h-8 rounded-full bg-slate-900/70 text-white flex items-center justify-center cursor-pointer">
          <X class="w-4 h-4" />
        </button>
        <iframe v-if="proofPreviewUrl.toLowerCase().endsWith('.pdf')" :src="proofPreviewUrl" class="w-full h-[70vh] rounded-xl"></iframe>
        <img v-else :src="proofPreviewUrl" alt="Duty proof" class="w-full h-auto rounded-xl" />
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import {
  CalendarDays,
  RefreshCw,
  Settings2,
  ListChecks,
  AlertTriangle,
  PiggyBank,
  ArrowLeftRight,
  Clock,
  Search,
  X,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const canAddChores = computed(() => authStore.isAdmin || Boolean(authStore.user?.permissions?.includes('chore add')));
const canEditChores = computed(() => authStore.isAdmin || Boolean(authStore.user?.permissions?.includes('chore edit')));
const canDeleteChores = computed(() => authStore.isAdmin || Boolean(authStore.user?.permissions?.includes('chore delete')));

const todayLocal = () => {
  const d = new Date();
  const y = d.getFullYear();
  const m = String(d.getMonth() + 1).padStart(2, '0');
  const day = String(d.getDate()).padStart(2, '0');
  return `${y}-${m}-${day}`;
};

const activeTab = ref('wheel');
const selectedDate = ref(todayLocal());
const loading = ref(false);
const rotating = ref(false);
const seedingDefaults = ref(false);
const swapActionId = ref(null);
const settlingId = ref(null);
const proofPreviewUrl = ref('');
const proofFileInput = ref(null);
const nowTick = ref(Date.now());
let countdownTimer = null;
let searchDebounce = null;
let swapSearchDebounce = null;
let penaltySearchDebounce = null;
let fundSearchDebounce = null;

const toast = reactive({ message: '', type: 'success' });
const showToast = (message, type = 'success') => {
  toast.message = message;
  toast.type = type;
  setTimeout(() => {
    if (toast.message === message) toast.message = '';
  }, 4000);
};

const board = reactive({
  duty_date: todayLocal(),
  cutoff_iso: '',
  is_past_cutoff: false,
  today_logs: [],
  open_swaps: [],
  kpis: {
    pending_today: 0,
    completed_today: 0,
    fined_today: 0,
    unpaid_fines_total: 0,
    common_fund_balance: 0,
    my_karma_points: 0,
  },
});

const history = ref([]);
const masterChores = ref([]);
const members = ref([]);
const pagination = reactive({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const filters = reactive({ duty_status: '0', chore_id: '0', user_id: '0', search: '' });

const swapHistory = ref([]);
const swapsLoading = ref(false);
const swapPagination = reactive({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const swapFilters = reactive({ swap_status: '0', search: '' });

const penalties = ref([]);
const penaltyPagination = reactive({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const penaltyFilters = reactive({ penalty_status: '0', search: '' });

const fundEntries = ref([]);
const fundSummary = reactive({ total_inflow: 0, total_spend: 0, balance: 0, unpaid_fines: 0, settled_fines: 0 });
const fundPagination = reactive({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const fundFilterType = ref('0');
const fundSearch = ref('');

const doneModal = reactive({ open: false, log: null, file: null, notes: '', error: '', submitting: false });
const swapModal = reactive({ open: false, log: null, target_user_id: '', reason: '', error: '', submitting: false });
const overrideModal = reactive({ open: false, log: null, duty_status: 1, assigned_user_id: '', notes: '', error: '', submitting: false });
const masterModal = reactive({
  open: false,
  list: [],
  editingId: null,
  error: '',
  submitting: false,
  form: { chore_name: '', icon: '🧹', frequency: 1, default_fine_amount: 50, order_seq: 1, status: 1 },
});
const fundModal = reactive({
  open: false,
  transaction_type: 2,
  amount: '',
  transaction_date: todayLocal(),
  notes: '',
  error: '',
  submitting: false,
});
const deleteModal = reactive({
  open: false,
  item: null,
  error: '',
  submitting: false,
});

const swapTargetMembers = computed(() =>
  members.value.filter((member) => Number(member.id) !== Number(authStore.user?.id))
);

const countdownText = computed(() => {
  if (!board.cutoff_iso) return 'Cutoff: 11:00 PM IST';
  const diff = new Date(board.cutoff_iso).getTime() - nowTick.value;
  if (diff <= 0) return '11:00 PM Cutoff Passed';
  const hours = Math.floor(diff / 3600000);
  const mins = Math.floor((diff % 3600000) / 60000);
  return `${hours}h ${mins}m left to 11:00 PM`;
});

const formatDate = (value) => {
  if (!value || value === '-') return '-';
  const d = new Date(`${value}T00:00:00`);
  if (Number.isNaN(d.getTime())) return value;
  return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
};

const formatMoney = (value) => {
  const num = Number(value || 0);
  return num.toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
};

const swapStatusBadgeClass = (status) => {
  switch (Number(status)) {
    case 1: return 'bg-sky-50 text-sky-700 border border-sky-200/70';
    case 2: return 'bg-[#DCFCE7] text-[#15803D] border border-emerald-200/70';
    case 3: return 'bg-rose-50 text-rose-600 border border-rose-200/70';
    case 4: return 'bg-slate-100 text-slate-600 border border-slate-200/70';
    default: return 'bg-slate-100 text-slate-600';
  }
};

const statusBadgeClass = (status) => {
  switch (Number(status)) {
    case 1: return 'bg-amber-50 text-amber-700 border border-amber-200/70';
    case 2: return 'bg-[#DCFCE7] text-[#15803D] border border-emerald-200/70';
    case 3: return 'bg-sky-50 text-sky-700 border border-sky-200/70';
    case 4: return 'bg-rose-50 text-rose-600 border border-rose-200/70';
    default: return 'bg-slate-100 text-slate-600';
  }
};

const canActOnSwap = (swap) => {
  if (!canAddChores.value) return false;
  const myId = Number(authStore.user?.id);
  if (Number(swap.requested_by) === myId) return false;
  return !swap.target_user_id || Number(swap.target_user_id) === myId;
};

const fetchBoard = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/chores', {
        duty_date: selectedDate.value,
        page,
        per_page: 10,
        duty_status: filters.duty_status,
        chore_id: filters.chore_id,
        user_id: filters.user_id,
        search: filters.search,
      });
    if (response.data?.status === 'success') {
      const data = response.data.data;
      Object.assign(board, data.board);
      history.value = data.history || [];
      masterChores.value = data.master_chores || [];
      members.value = data.members || [];
      Object.assign(pagination, data.pagination);
    }
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to load chore wheel.', 'error');
  } finally {
    loading.value = false;
  }
};

const fetchSwaps = async (page = 1) => {
  swapsLoading.value = true;
  try {
    const response = await apiClient.post('/chores/swaps', {
      page,
      per_page: 10,
      swap_status: swapFilters.swap_status,
      search: swapFilters.search,
    });
    if (response.data?.status === 'success') {
      swapHistory.value = response.data.data.items || [];
      Object.assign(swapPagination, response.data.data.pagination);
    }
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to load swap requests.', 'error');
  } finally {
    swapsLoading.value = false;
  }
};

const fetchPenalties = async (page = 1) => {
  try {
    const response = await apiClient.post('/chores/penalties', {
        page,
        per_page: 10,
        penalty_status: penaltyFilters.penalty_status,
        search: penaltyFilters.search,
      });
    if (response.data?.status === 'success') {
      penalties.value = response.data.data.items || [];
      Object.assign(penaltyPagination, response.data.data.pagination);
    }
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to load penalties.', 'error');
  }
};

const fetchCommonFund = async (page = 1) => {
  try {
    const response = await apiClient.post('/chores/common-fund', {
        page,
        per_page: 10,
        transaction_type: fundFilterType.value,
        search: fundSearch.value,
      });
    if (response.data?.status === 'success') {
      Object.assign(fundSummary, response.data.data.summary);
      fundEntries.value = response.data.data.entries || [];
      Object.assign(fundPagination, response.data.data.pagination);
    }
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to load common fund.', 'error');
  }
};

const switchTab = (tab) => {
  activeTab.value = tab;
  if (tab === 'swaps') fetchSwaps(1);
  if (tab === 'penalties') fetchPenalties(1);
  if (tab === 'fund') fetchCommonFund(1);
};

const debouncedSearch = () => {
  clearTimeout(searchDebounce);
  searchDebounce = setTimeout(() => fetchBoard(1), 300);
};

const debouncedSwapSearch = () => {
  clearTimeout(swapSearchDebounce);
  swapSearchDebounce = setTimeout(() => fetchSwaps(1), 300);
};

const debouncedPenaltySearch = () => {
  clearTimeout(penaltySearchDebounce);
  penaltySearchDebounce = setTimeout(() => fetchPenalties(1), 300);
};

const debouncedFundSearch = () => {
  clearTimeout(fundSearchDebounce);
  fundSearchDebounce = setTimeout(() => fetchCommonFund(1), 300);
};

const triggerRotate = async () => {
  rotating.value = true;
  try {
    const response = await apiClient.post('/chores/rotate', { duty_date: selectedDate.value });
    showToast(response.data?.message || 'Wheel updated.');
    await fetchBoard(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'Could not assign wheel.', 'error');
  } finally {
    rotating.value = false;
  }
};

const seedDefaultChores = async () => {
  seedingDefaults.value = true;
  try {
    const response = await apiClient.post('/chores/master/seed-defaults');
    showToast(response.data?.message || 'Defaults loaded.');
    await fetchBoard(1);
  } catch (err) {
    showToast(err.response?.data?.message || 'Could not load defaults.', 'error');
  } finally {
    seedingDefaults.value = false;
  }
};

const openDoneModal = (log) => {
  doneModal.log = log;
  doneModal.file = null;
  doneModal.notes = '';
  doneModal.error = '';
  doneModal.open = true;
};

const closeDoneModal = () => {
  doneModal.open = false;
  doneModal.log = null;
  doneModal.file = null;
  doneModal.notes = '';
  doneModal.error = '';
  doneModal.submitting = false;
  if (proofFileInput.value) proofFileInput.value.value = '';
};

const onProofFileChange = (event) => {
  const file = event.target.files?.[0];
  doneModal.error = '';
  if (!file) {
    doneModal.file = null;
    return;
  }
  const ext = file.name.split('.').pop()?.toLowerCase() || '';
  if (ext === 'webp' || !['jpg', 'jpeg', 'png', 'gif', 'pdf'].includes(ext)) {
    doneModal.error = 'Allowed file types: jpg, jpeg, png, gif, pdf.';
    event.target.value = '';
    doneModal.file = null;
    return;
  }
  doneModal.file = file;
};

const submitMarkDone = async () => {
  if (!doneModal.log) return;
  doneModal.submitting = true;
  doneModal.error = '';
  try {
    const formData = new FormData();
    if (doneModal.file) formData.append('proof_image', doneModal.file);
    if (doneModal.notes) formData.append('notes', doneModal.notes);

    const response = await apiClient.post(`/chores/logs/${doneModal.log.id}/done`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    showToast(response.data?.message || 'Duty marked as done.');
    closeDoneModal();
    await fetchBoard(pagination.current_page);
  } catch (err) {
    doneModal.error = err.response?.data?.message || 'Failed to complete duty.';
  } finally {
    doneModal.submitting = false;
  }
};

const openSwapModal = (log) => {
  swapModal.log = log;
  swapModal.target_user_id = '';
  swapModal.reason = '';
  swapModal.error = '';
  swapModal.open = true;
};

const closeSwapModal = () => {
  swapModal.open = false;
  swapModal.log = null;
  swapModal.target_user_id = '';
  swapModal.reason = '';
  swapModal.error = '';
  swapModal.submitting = false;
};

const submitSwapRequest = async () => {
  if (!swapModal.log) return;
  swapModal.submitting = true;
  swapModal.error = '';
  try {
    const payload = { reason: swapModal.reason || null };
    if (swapModal.target_user_id) payload.target_user_id = Number(swapModal.target_user_id);
    const response = await apiClient.post(`/chores/logs/${swapModal.log.id}/swap`, payload);
    showToast(response.data?.message || 'Swap requested.');
    closeSwapModal();
    await fetchBoard(pagination.current_page);
    window.dispatchEvent(new Event('flat-kharch:notifications-updated'));
  } catch (err) {
    swapModal.error = err.response?.data?.message || 'Could not request swap.';
  } finally {
    swapModal.submitting = false;
  }
};

const handleAcceptSwap = async (swapId) => {
  swapActionId.value = swapId;
  try {
    const response = await apiClient.post(`/chores/swaps/${swapId}/accept`);
    showToast(response.data?.message || 'Swap accepted.');
    await fetchBoard(pagination.current_page);
    if (activeTab.value === 'swaps') await fetchSwaps(swapPagination.current_page);
    window.dispatchEvent(new Event('flat-kharch:notifications-updated'));
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to accept swap.', 'error');
  } finally {
    swapActionId.value = null;
  }
};

const handleRejectSwap = async (swapId) => {
  swapActionId.value = swapId;
  try {
    const response = await apiClient.post(`/chores/swaps/${swapId}/reject`);
    showToast(response.data?.message || 'Swap rejected.');
    await fetchBoard(pagination.current_page);
    if (activeTab.value === 'swaps') await fetchSwaps(swapPagination.current_page);
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to reject swap.', 'error');
  } finally {
    swapActionId.value = null;
  }
};

const handleCancelSwap = async (swapId) => {
  swapActionId.value = swapId;
  try {
    const response = await apiClient.post(`/chores/swaps/delete/${swapId}`);
    showToast(response.data?.message || 'Swap cancelled.');
    await fetchBoard(pagination.current_page);
    if (activeTab.value === 'swaps') await fetchSwaps(swapPagination.current_page);
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to cancel swap.', 'error');
  } finally {
    swapActionId.value = null;
  }
};

const openOverrideModal = (log) => {
  overrideModal.log = log;
  overrideModal.duty_status = Number(log.duty_status);
  overrideModal.assigned_user_id = Number(log.assigned_user_id);
  overrideModal.notes = log.notes || '';
  overrideModal.error = '';
  overrideModal.open = true;
};

const closeOverrideModal = () => {
  overrideModal.open = false;
  overrideModal.log = null;
  overrideModal.duty_status = 1;
  overrideModal.assigned_user_id = '';
  overrideModal.notes = '';
  overrideModal.error = '';
  overrideModal.submitting = false;
};

const submitOverride = async () => {
  if (!overrideModal.log) return;
  overrideModal.submitting = true;
  overrideModal.error = '';
  try {
    const response = await apiClient.post(`/chores/logs/${overrideModal.log.id}/override`, {
      duty_status: Number(overrideModal.duty_status),
      assigned_user_id: Number(overrideModal.assigned_user_id),
      notes: overrideModal.notes,
    });
    showToast(response.data?.message || 'Duty updated.');
    closeOverrideModal();
    await fetchBoard(pagination.current_page);
  } catch (err) {
    overrideModal.error = err.response?.data?.message || 'Failed to override duty.';
  } finally {
    overrideModal.submitting = false;
  }
};

const resetMasterForm = () => {
  masterModal.editingId = null;
  masterModal.error = '';
  masterModal.form = {
    chore_name: '',
    icon: '🧹',
    frequency: 1,
    default_fine_amount: 50,
    order_seq: (masterModal.list.length || 0) + 1,
    status: 1,
  };
};

const fetchMasterChores = async () => {
  const response = await apiClient.post('/chores/master');
  if (response.data?.status === 'success') {
    masterModal.list = response.data.data || [];
  }
};

const openMasterModal = async () => {
  masterModal.open = true;
  await fetchMasterChores();
  resetMasterForm();
};

const closeMasterModal = () => {
  masterModal.open = false;
  resetMasterForm();
  masterModal.submitting = false;
};

const editMasterChore = (item) => {
  masterModal.editingId = item.id;
  masterModal.error = '';
  masterModal.form = {
    chore_name: item.chore_name,
    icon: item.icon || '🧹',
    frequency: Number(item.frequency),
    default_fine_amount: Number(item.default_fine_amount),
    order_seq: Number(item.order_seq),
    status: Number(item.status),
  };
};

const saveMasterChore = async () => {
  if (!masterModal.form.chore_name.trim()) {
    masterModal.error = 'Chore name is required.';
    return;
  }
  masterModal.submitting = true;
  masterModal.error = '';
  try {
    if (masterModal.editingId) {
      await apiClient.post(`/chores/master/update/${masterModal.editingId}`, masterModal.form);
      showToast('Chore updated.');
    } else {
      await apiClient.post('/chores/master/store', masterModal.form);
      showToast('Chore added.');
    }
    await fetchMasterChores();
    resetMasterForm();
    await fetchBoard(pagination.current_page);
  } catch (err) {
    masterModal.error = err.response?.data?.message || 'Could not save chore.';
  } finally {
    masterModal.submitting = false;
  }
};

const openDeleteChoreModal = (item) => {
  deleteModal.item = item;
  deleteModal.error = '';
  deleteModal.submitting = false;
  deleteModal.open = true;
};

const closeDeleteChoreModal = () => {
  deleteModal.open = false;
  deleteModal.item = null;
  deleteModal.error = '';
  deleteModal.submitting = false;
};

const confirmDeleteMasterChore = async () => {
  if (!deleteModal.item) return;
  deleteModal.submitting = true;
  deleteModal.error = '';
  try {
    await apiClient.post(`/chores/master/delete/${deleteModal.item.id}`);
    showToast('Chore deleted.');
    closeDeleteChoreModal();
    await fetchMasterChores();
    await fetchBoard(pagination.current_page);
  } catch (err) {
    deleteModal.error = err.response?.data?.message || 'Failed to delete chore.';
  } finally {
    deleteModal.submitting = false;
  }
};

const handleSettlePenalty = async (id) => {
  settlingId.value = id;
  try {
    const response = await apiClient.post(`/chores/penalties/${id}/settle`);
    showToast(response.data?.message || 'Penalty settled.');
    await fetchPenalties(penaltyPagination.current_page);
    await fetchBoard(pagination.current_page);
  } catch (err) {
    showToast(err.response?.data?.message || 'Failed to settle penalty.', 'error');
  } finally {
    settlingId.value = null;
  }
};

const openFundSpendModal = () => {
  fundModal.transaction_type = 2;
  fundModal.amount = '';
  fundModal.transaction_date = todayLocal();
  fundModal.notes = '';
  fundModal.error = '';
  fundModal.open = true;
};

const closeFundSpendModal = () => {
  fundModal.open = false;
  fundModal.transaction_type = 2;
  fundModal.amount = '';
  fundModal.transaction_date = todayLocal();
  fundModal.notes = '';
  fundModal.error = '';
  fundModal.submitting = false;
};

const submitFundSpend = async () => {
  if (!fundModal.amount || Number(fundModal.amount) <= 0) {
    fundModal.error = 'Enter a valid amount.';
    return;
  }
  fundModal.submitting = true;
  fundModal.error = '';
  try {
    const response = await apiClient.post('/chores/common-fund/store', {
      transaction_type: Number(fundModal.transaction_type),
      amount: Number(fundModal.amount),
      transaction_date: fundModal.transaction_date,
      notes: fundModal.notes,
    });
    showToast(response.data?.message || 'Fund spend recorded.');
    closeFundSpendModal();
    await fetchCommonFund(1);
    await fetchBoard(pagination.current_page);
  } catch (err) {
    fundModal.error = err.response?.data?.message || 'Failed to save spend.';
  } finally {
    fundModal.submitting = false;
  }
};

const openProof = (url) => {
  proofPreviewUrl.value = url;
};

onMounted(() => {
  fetchBoard(1);
  countdownTimer = setInterval(() => {
    nowTick.value = Date.now();
  }, 30000);
});

onUnmounted(() => {
  clearInterval(countdownTimer);
  clearTimeout(searchDebounce);
  clearTimeout(swapSearchDebounce);
  clearTimeout(penaltySearchDebounce);
  clearTimeout(fundSearchDebounce);
});
</script>
