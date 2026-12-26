<template>
  <div class="space-y-4">
    <div
      v-if="isSoakPending"
      class="rounded-[20px] p-4 border flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
      :class="isAssignedToMe
        ? 'bg-rose-50 border-rose-300 text-rose-900'
        : 'bg-amber-50 border-amber-300 text-amber-900'"
    >
      <div class="flex items-start gap-3">
        <div
          class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
          :class="isAssignedToMe ? 'bg-rose-100 text-rose-600' : 'bg-amber-100 text-amber-700'"
        >
          <BellRing class="w-5 h-5" />
        </div>
        <div>
          <p class="text-sm font-extrabold">
            {{ isAssignedToMe ? 'Your Turn: Soak Kathol Tonight' : 'Kathol Soaking Pending' }}
          </p>
          <p class="text-xs font-medium mt-0.5 opacity-90">
            Item: <strong>{{ board.plan.soak_item_name || '-' }}</strong>
            <span v-if="board.plan.soak_assigned_user_name !== '-'">
              • Assigned to: <strong>{{ board.plan.soak_assigned_user_name }}</strong>
            </span>
            • For {{ formatDate(board.plan.plan_date) }} tiffin ({{ board.plan.menu_name }})
          </p>
        </div>
      </div>

      <button
        v-if="canAddPoll"
        :disabled="markingSoaked"
        @click="handleMarkSoaked(board.plan.id)"
        class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center justify-center gap-1.5 shrink-0 cursor-pointer disabled:opacity-60"
      >
        <CheckCircle2 class="w-4 h-4" />
        <span>{{ markingSoaked ? 'Please wait...' : 'Mark as Soaked' }}</span>
      </button>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2">
        <div class="flex items-center gap-2 px-3 py-2 rounded-2xl bg-white border border-[#E6ECF0] shadow-xs">
          <CalendarDays class="w-4 h-4 text-sky-600 shrink-0" />
          <input
            v-model="selectedPlanDate"
            @change="fetchTiffinData(1)"
            type="date"
            aria-label="Tiffin plan date"
            class="text-xs font-bold text-slate-800 bg-transparent focus:outline-none cursor-pointer"
          />
        </div>
        <span class="px-3 py-2 rounded-2xl bg-white border border-[#E6ECF0] text-[11px] font-semibold text-slate-600">
          Plan window: {{ board.decision_start_label }} – {{ board.cutoff_label }} IST
        </span>
      </div>

      <div class="flex items-center gap-2 self-start sm:self-auto">
        <button
          v-if="canAddPoll && (!isBoardLocked || canEditPoll)"
          @click="openPlanModal(board.plan)"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer"
        >
          <Pencil v-if="board.plan" class="w-4 h-4" />
          <Plus v-else class="w-4 h-4 stroke-[2.5]" />
          <span>{{ board.plan ? 'Edit Tiffin Plan' : 'Set Tiffin Plan' }}</span>
        </button>

        <button
          v-if="canEditPoll && board.plan"
          @click="openOverrideModal()"
          class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center gap-1.5 cursor-pointer shadow-xs"
        >
          <ShieldCheck class="w-4 h-4 text-sky-600" />
          <span>Override Order</span>
        </button>
      </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
      <div class="lg:col-span-5 fk-card p-5 flex flex-col justify-between gap-4">
        <div class="flex items-start justify-between gap-3">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
              Your Tiffin Request
            </p>
            <h2 class="text-lg font-extrabold text-slate-900 mt-0.5">
              {{ formatDate(board.plan_date) }}
            </h2>
            <p class="text-xs font-medium text-slate-500 mt-1 flex items-center gap-1.5">
              <Clock class="w-3.5 h-3.5 text-sky-500 shrink-0" />
              <span>Locks previous night 09:00 PM IST</span>
              <span v-if="!isBoardLocked && countdownLabel" class="font-bold text-sky-600">
                ({{ countdownLabel }})
              </span>
            </p>
          </div>

          <span
            class="px-2.5 py-1 rounded-full text-[11px] font-bold inline-flex items-center gap-1 shrink-0"
            :class="isBoardLocked ? 'bg-rose-50 text-rose-600 border border-rose-200/70' : 'bg-[#DCFCE7] text-[#15803D] border border-emerald-200/70'"
          >
            <Lock v-if="isBoardLocked" class="w-3 h-3" />
            <LockOpen v-else class="w-3 h-3" />
            <span>{{ board.lock_status_label }}</span>
          </span>
        </div>

        <div v-if="!board.plan" class="p-4 rounded-2xl bg-[#F5F7F8] border border-dashed border-slate-300 text-center">
          <p class="text-xs font-bold text-slate-700">Menu not decided yet for this date</p>
          <p class="text-[11px] text-slate-500 mt-1">
            Set the tiffin menu and soaking prep between 08:00 PM and 09:00 PM the night before.
          </p>
        </div>

        <div v-else class="grid grid-cols-2 gap-2.5">
          <button
            :disabled="orderLoading || isBoardLocked || !canAddPoll"
            @click="submitMyOrder(1)"
            class="p-3.5 rounded-2xl border text-center transition-all flex flex-col items-center justify-center gap-1.5 cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
            :class="board.my_order?.order_status === 1
              ? 'bg-[#DCFCE7] border-emerald-400 text-[#065F46] shadow-xs'
              : 'bg-[#F5F7F8] border-[#E6ECF0] text-slate-700 hover:bg-white hover:border-sky-200'"
          >
            <Briefcase class="w-5 h-5" />
            <span class="text-xs font-bold">
              {{ orderLoading && pendingOrderStatus === 1 ? 'Please wait...' : 'Tiffin Needed' }}
            </span>
          </button>

          <button
            :disabled="orderLoading || isBoardLocked || !canAddPoll"
            @click="submitMyOrder(2)"
            class="p-3.5 rounded-2xl border text-center transition-all flex flex-col items-center justify-center gap-1.5 cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
            :class="board.my_order?.order_status === 2
              ? 'bg-rose-50 border-rose-300 text-rose-700 shadow-xs'
              : 'bg-[#F5F7F8] border-[#E6ECF0] text-slate-700 hover:bg-white hover:border-sky-200'"
          >
            <XCircle class="w-5 h-5" />
            <span class="text-xs font-bold">
              {{ orderLoading && pendingOrderStatus === 2 ? 'Please wait...' : 'No Tiffin' }}
            </span>
          </button>
        </div>

        <div class="pt-3 border-t border-[#E6ECF0] flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="text-slate-600 font-medium flex items-center gap-1.5 flex-wrap">
            <span>Your status:</span>
            <strong class="text-slate-900">
              {{ board.my_order ? board.my_order.order_status_label : 'Not opted in' }}
            </strong>
            <span
              v-if="board.my_order?.is_away"
              class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-bold"
            >
              Away Mode
            </span>
          </div>

          <button
            v-if="canEditPoll && board.plan && !isBoardLocked"
            :disabled="lockingPlan"
            @click="showLockModal = true"
            class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200/80 text-rose-600 font-bold text-[11px] flex items-center gap-1.5 transition cursor-pointer disabled:opacity-60"
          >
            <Lock class="w-3.5 h-3.5" />
            <span>{{ lockingPlan ? 'Please wait...' : 'Lock Now' }}</span>
          </button>
        </div>
      </div>

      <div class="lg:col-span-7 fk-card-green rounded-[22px] p-5 flex flex-col justify-between gap-4">
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-[#047857]">
              Morning Tiffin &amp; Prep Board
            </p>
            <h2 class="text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tracking-tight mt-0.5">
              {{ board.plan ? board.plan.menu_name : 'No Tiffin Planned' }}
            </h2>
            <p v-if="board.plan" class="text-xs font-semibold text-[#065F46] mt-1">
              Ready by {{ formatTimeLabel(board.plan.ready_by_time) }}
            </p>
          </div>

          <span
            v-if="board.plan"
            class="px-3 py-1 rounded-full text-[11px] font-bold self-start shrink-0"
            :class="soakBadgeClass(board.plan.soak_status)"
          >
            Soak: {{ board.plan.soak_status_label }}
          </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
          <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
            <p class="text-[11px] font-bold text-[#047857]">Confirmed Tiffins</p>
            <p class="text-xl font-extrabold text-[#064E3B] tabular-nums mt-0.5">{{ board.counts.needed }}</p>
          </div>
          <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
            <p class="text-[11px] font-bold text-slate-600">Kathol / Soak Item</p>
            <p class="text-sm font-extrabold text-slate-900 mt-1 truncate">
              {{ board.plan?.needs_soaking === 2 ? (board.plan.soak_item_name || '-') : 'Not Required' }}
            </p>
          </div>
          <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
            <p class="text-[11px] font-bold text-slate-600">Assigned Turn</p>
            <p class="text-sm font-extrabold text-slate-900 mt-1 truncate">
              {{ board.plan?.needs_soaking === 2 ? (board.plan.soak_assigned_user_name || '-') : '-' }}
            </p>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
          <div class="bg-white/85 border border-emerald-200/70 rounded-2xl p-3">
            <p class="font-bold text-[11px] uppercase tracking-wide text-[#047857] mb-2">
              Tiffin Members
            </p>
            <div v-if="board.members.needed.length" class="flex flex-wrap gap-1.5">
              <button
                v-for="member in board.members.needed"
                :key="member.user_id"
                type="button"
                :disabled="!canEditPoll"
                @click="canEditPoll ? openOverrideModal(member) : null"
                class="px-2.5 py-1 rounded-full bg-[#DCFCE7] text-[#065F46] text-[11px] font-semibold"
                :class="canEditPoll ? 'cursor-pointer hover:opacity-85' : 'cursor-default'"
              >
                {{ member.member_name }}<span v-if="member.is_away" class="ml-1 opacity-75">(Away)</span>
              </button>
            </div>
            <p v-else class="text-slate-400 font-medium">-</p>
          </div>

          <div class="bg-white/85 border border-emerald-200/70 rounded-2xl p-3">
            <p class="font-bold text-[11px] uppercase tracking-wide text-rose-600 mb-2">
              Skipped / Off
            </p>
            <div v-if="board.members.skip.length" class="flex flex-wrap gap-1.5">
              <button
                v-for="member in board.members.skip"
                :key="member.user_id"
                type="button"
                :disabled="!canEditPoll"
                @click="canEditPoll ? openOverrideModal(member) : null"
                class="px-2.5 py-1 rounded-full text-[11px] font-semibold"
                :class="[
                  member.is_away ? 'bg-amber-50 text-amber-700 border border-amber-200/80' : 'bg-rose-50 text-rose-700',
                  canEditPoll ? 'cursor-pointer hover:opacity-85' : 'cursor-default',
                ]"
              >
                {{ member.member_name }}<span v-if="member.is_away" class="ml-1 opacity-75">(Away)</span>
              </button>
            </div>
            <p v-else class="text-slate-400 font-medium">-</p>
          </div>
        </div>

        <p v-if="board.plan?.soak_status === 3" class="text-[11px] font-semibold text-[#065F46] bg-white/80 border border-emerald-200 rounded-xl px-3 py-2">
          Soaked by {{ board.plan.soaked_by_name }} — ready for morning cooking.
        </p>
      </div>
    </div>

    <div class="fk-card overflow-hidden">
      <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="needsSoakingFilter"
            @change="fetchTiffinData(1)"
            aria-label="Filter by soaking requirement"
            class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
          >
            <option value="0">All Prep Types</option>
            <option value="2">Needs Soaking</option>
            <option value="1">No Soaking</option>
          </select>

          <select
            v-model="soakStatusFilter"
            @change="fetchTiffinData(1)"
            aria-label="Filter by soak status"
            class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
          >
            <option value="0">All Soak Status</option>
            <option value="2">Pending</option>
            <option value="3">Soaked</option>
            <option value="1">Not Required</option>
          </select>

          <select
            v-model="lockStatusFilter"
            @change="fetchTiffinData(1)"
            aria-label="Filter by lock status"
            class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
          >
            <option value="0">All Locks</option>
            <option value="1">Open</option>
            <option value="2">Locked</option>
          </select>

          <select
            v-model="assignedFilter"
            @change="fetchTiffinData(1)"
            aria-label="Filter by assigned member"
            class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
          >
            <option value="0">All Assigned</option>
            <option v-for="member in members" :key="member.id" :value="String(member.id)">
              {{ member.name }}
            </option>
          </select>
        </div>

        <div class="relative w-full lg:w-60 lg:ml-auto">
          <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
          <input
            v-model="searchQuery"
            @input="debouncedFetch"
            type="text"
            placeholder="Search..."
            class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
          />
        </div>
      </div>

      <div v-if="loading" class="p-12 text-center text-slate-500 text-sm font-medium">
        <div class="w-7 h-7 border-2 border-sky-500 border-t-transparent rounded-full animate-spin mx-auto mb-3"></div>
        Loading tiffin schedule...
      </div>

      <div v-else-if="history.length === 0" class="p-12 text-center">
        <Briefcase class="w-10 h-10 text-slate-300 mx-auto mb-2.5" />
        <p class="text-sm font-bold text-slate-700">No tiffin plans found</p>
        <p class="text-xs text-slate-400 mt-1">Create tomorrow's tiffin menu to track counts and soaking reminders.</p>
      </div>

      <div v-else>
        <div class="md:hidden divide-y divide-[#E6ECF0]">
          <div v-for="(row, index) in history" :key="row.id" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="text-sm font-bold text-slate-900 truncate">
                  {{ rowNumber(index) }}. {{ row.menu_name }}
                </p>
                <p class="text-[11px] font-medium text-slate-500 mt-0.5">
                  {{ formatDate(row.plan_date) }} • Ready {{ formatTimeLabel(row.ready_by_time) }} • {{ row.needed_count }} tiffin(s)
                </p>
              </div>
              <span
                class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                :class="soakBadgeClass(row.soak_status)"
              >
                {{ row.soak_status_label }}
              </span>
            </div>

            <div class="flex items-center justify-between gap-2 text-[11px]">
              <p class="text-slate-600 truncate">
                {{ row.needs_soaking === 2 ? `${row.soak_item_name || '-'} (${row.soak_assigned_user_name})` : 'No soaking' }}
              </p>
              <div class="flex items-center gap-1.5 shrink-0">
                <button
                  v-if="canAddPoll && row.needs_soaking === 2 && row.soak_status === 2"
                  @click="handleMarkSoaked(row.id)"
                  title="Mark Soaked"
                  class="p-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 cursor-pointer"
                >
                  <CheckCircle2 class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canEditPoll || (canAddPoll && row.lock_status === 1)"
                  @click="openPlanModal(row)"
                  title="Edit Plan"
                  class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 cursor-pointer"
                >
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canDeletePoll"
                  @click="openDeleteModal(row)"
                  title="Delete Plan"
                  class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 cursor-pointer"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>
        </div>

        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-xs">
            <thead>
              <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th class="py-3.5 px-4 text-center w-14">#</th>
                <th class="py-3.5 px-4 text-left">Plan Date</th>
                <th class="py-3.5 px-4 text-left">Menu</th>
                <th class="py-3.5 px-4 text-center">Ready</th>
                <th class="py-3.5 px-4 text-center">Tiffins</th>
                <th class="py-3.5 px-4 text-left">Kathol Item</th>
                <th class="py-3.5 px-4 text-left">Assigned To</th>
                <th class="py-3.5 px-4 text-center">Status</th>
                <th class="py-3.5 px-4 text-center">Lock</th>
                <th class="py-3.5 px-4 text-center w-32">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#E6ECF0]">
              <tr
                v-for="(row, index) in history"
                :key="row.id"
                class="hover:bg-[#F8FAFC]/80 transition-colors"
              >
                <td class="py-3.5 px-4 text-center font-semibold text-slate-500 tabular-nums">
                  {{ rowNumber(index) }}
                </td>
                <td class="py-3.5 px-4 font-semibold text-slate-700 whitespace-nowrap">
                  {{ formatDate(row.plan_date) }}
                </td>
                <td class="py-3.5 px-4 font-bold text-slate-900">
                  {{ row.menu_name }}
                </td>
                <td class="py-3.5 px-4 text-center font-semibold text-slate-700 whitespace-nowrap">
                  {{ formatTimeLabel(row.ready_by_time) }}
                </td>
                <td class="py-3.5 px-4 text-center font-extrabold text-slate-900 tabular-nums">
                  {{ row.needed_count }}
                </td>
                <td class="py-3.5 px-4 text-slate-600">
                  {{ row.needs_soaking === 2 ? (row.soak_item_name || '-') : '-' }}
                </td>
                <td class="py-3.5 px-4 font-medium text-slate-700 whitespace-nowrap">
                  {{ row.needs_soaking === 2 ? row.soak_assigned_user_name : '-' }}
                </td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <span
                    class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                    :class="soakBadgeClass(row.soak_status)"
                  >
                    {{ row.soak_status_label }}
                  </span>
                </td>
                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                  <span
                    class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                    :class="row.lock_status === 2 ? 'bg-rose-50 text-rose-600' : 'bg-[#DCFCE7] text-[#15803D]'"
                  >
                    {{ row.lock_status_label }}
                  </span>
                </td>
                <td class="py-3.5 px-4">
                  <div class="flex items-center justify-center gap-1.5">
                    <button
                      v-if="canAddPoll && row.needs_soaking === 2 && row.soak_status === 2"
                      @click="handleMarkSoaked(row.id)"
                      title="Mark Soaked"
                      class="p-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 transition cursor-pointer"
                    >
                      <CheckCircle2 class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canEditPoll || (canAddPoll && row.lock_status === 1)"
                      @click="openPlanModal(row)"
                      title="Edit Plan"
                      class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 transition cursor-pointer"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canDeletePoll"
                      @click="openDeleteModal(row)"
                      title="Delete Plan"
                      class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                    <span
                      v-if="!canDeletePoll && !(canEditPoll || (canAddPoll && row.lock_status === 1)) && !(canAddPoll && row.needs_soaking === 2 && row.soak_status === 2)"
                      class="text-slate-400"
                    >-</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div
        v-if="!loading && pagination.total > 0"
        class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] bg-[#F8FAFC] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs"
      >
        <p class="text-slate-500 font-medium">
          Showing <strong class="text-slate-800">{{ pagination.from }}</strong> to
          <strong class="text-slate-800">{{ pagination.to }}</strong> of
          <strong class="text-slate-800">{{ pagination.total }}</strong> results
        </p>

        <div class="flex items-center gap-1.5">
          <button
            :disabled="pagination.current_page <= 1"
            @click="fetchTiffinData(pagination.current_page - 1)"
            class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
          >
            Prev
          </button>

          <button
            v-for="pageNum in visiblePages"
            :key="pageNum"
            @click="fetchTiffinData(pageNum)"
            class="min-w-[32px] h-8 px-2 rounded-xl text-xs font-bold transition cursor-pointer"
            :class="pageNum === pagination.current_page
              ? 'fk-btn-blue'
              : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-100'"
          >
            {{ pageNum }}
          </button>

          <button
            :disabled="pagination.current_page >= pagination.last_page"
            @click="fetchTiffinData(pagination.current_page + 1)"
            class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
          >
            Next
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showPlanModal"
      @click.self="closePlanModal"
      class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[92vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-base font-extrabold text-slate-900">
            {{ isEditingPlan ? 'Update Tiffin Plan' : 'Set Tiffin Plan' }}
          </h3>
          <button
            @click="closePlanModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitPlan" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Tiffin Date <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="planForm.plan_date"
                @input="planErrors.plan_date = ''"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="planErrors.plan_date" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ planErrors.plan_date }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Ready By Time <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="planForm.ready_by_time"
                @input="planErrors.ready_by_time = ''"
                type="time"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="planErrors.ready_by_time" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ planErrors.ready_by_time }}
              </p>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Tiffin Menu <span class="text-rose-600">*</span>
            </label>
            <input
              v-model="planForm.menu_name"
              @input="planErrors.menu_name = ''"
              type="text"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            />
            <p v-if="planErrors.menu_name" class="text-[11px] font-semibold text-rose-600 mt-1">
              {{ planErrors.menu_name }}
            </p>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Kathol Soaking Required <span class="text-rose-600">*</span>
            </label>
            <select
              v-model="planForm.needs_soaking"
              @change="onSoakingToggleChange"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            >
              <option value="1">No</option>
              <option value="2">Yes</option>
            </select>
          </div>

          <div v-if="planForm.needs_soaking === '2'" class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-amber-50/60 border border-amber-200/80">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Kathol Item Name <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="planForm.soak_item_name"
                @input="planErrors.soak_item_name = ''"
                type="text"
                class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-amber-200 text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-300"
              />
              <p v-if="planErrors.soak_item_name" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ planErrors.soak_item_name }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Assign Reminder To
              </label>
              <select
                v-model="planForm.soak_assigned_user_id"
                class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-amber-200 text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amber-300"
              >
                <option value="">All Active Members</option>
                <option v-for="member in members" :key="member.id" :value="String(member.id)">
                  {{ member.name }}
                </option>
              </select>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Notes
            </label>
            <textarea
              v-model="planForm.notes"
              rows="2"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
            ></textarea>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E6ECF0]">
            <button
              type="button"
              @click="closePlanModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="savingPlan"
              class="px-4 py-2.5 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60"
            >
              {{ savingPlan ? 'Please wait...' : 'Save Plan' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <div
      v-if="showOverrideModal"
      @click.self="closeOverrideModal"
      class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-md p-5 sm:p-6 shadow-2xl fk-animate-up">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-base font-extrabold text-slate-900">Override Tiffin Order</h3>
          <button
            @click="closeOverrideModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitOverrideOrder" class="space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Flat Member <span class="text-rose-600">*</span>
            </label>
            <select
              v-model="overrideForm.user_id"
              @change="overrideErrors.user_id = ''"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            >
              <option value="">Choose Member</option>
              <option v-for="member in members" :key="member.id" :value="String(member.id)">
                {{ member.name }}
              </option>
            </select>
            <p v-if="overrideErrors.user_id" class="text-[11px] font-semibold text-rose-600 mt-1">
              {{ overrideErrors.user_id }}
            </p>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Tiffin Status <span class="text-rose-600">*</span>
            </label>
            <select
              v-model="overrideForm.order_status"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            >
              <option value="1">Tiffin Needed</option>
              <option value="2">No Tiffin</option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Notes
            </label>
            <textarea
              v-model="overrideForm.notes"
              rows="2"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
            ></textarea>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2 border-t border-[#E6ECF0]">
            <button
              type="button"
              @click="closeOverrideModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="savingOverride"
              class="px-4 py-2.5 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer disabled:opacity-60"
            >
              {{ savingOverride ? 'Please wait...' : 'Save Order' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <div
      v-if="showLockModal"
      @click.self="showLockModal = false"
      class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
    >
      <div class="bg-white border border-[#E6ECF0] rounded-[26px] w-full max-w-sm p-6 shadow-2xl fk-animate-up">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-base font-extrabold text-slate-900">Lock Tiffin Plan</h3>
          <button
            @click="showLockModal = false"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>
        <p class="text-xs text-slate-600 leading-relaxed">
          Locking tiffin plan for <strong>{{ formatDate(board.plan_date) }}</strong> stops member updates before morning preparation. Only admins can override afterward.
        </p>
        <div class="flex items-center justify-end gap-2 mt-5">
          <button
            @click="showLockModal = false"
            class="px-4 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
          >
            Cancel
          </button>
          <button
            :disabled="lockingPlan"
            @click="confirmLockPlan"
            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60"
          >
            {{ lockingPlan ? 'Please wait...' : 'Confirm Lock' }}
          </button>
        </div>
      </div>
    </div>

    <div
      v-if="showDeleteModal"
      @click.self="closeDeleteModal"
      class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
    >
      <div class="bg-white border border-[#E6ECF0] rounded-[26px] w-full max-w-sm p-6 shadow-2xl fk-animate-up">
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-base font-extrabold text-slate-900">Delete Tiffin Plan</h3>
          <button
            @click="closeDeleteModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>
        <p class="text-xs text-slate-600 leading-relaxed">
          Delete <strong>{{ deleteTarget?.menu_name || '-' }}</strong> for <strong>{{ formatDate(deleteTarget?.plan_date) }}</strong>?
        </p>
        <div class="flex items-center justify-end gap-2 mt-5">
          <button
            @click="closeDeleteModal"
            class="px-4 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
          >
            Cancel
          </button>
          <button
            :disabled="deleting"
            @click="confirmDelete"
            class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60"
          >
            {{ deleting ? 'Please wait...' : 'Delete' }}
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { formatDate } from '@/utils/format';
import {
  BellRing,
  Briefcase,
  CalendarDays,
  CheckCircle2,
  Clock,
  Lock,
  LockOpen,
  Pencil,
  Plus,
  Search,
  ShieldCheck,
  Trash2,
  X,
  XCircle,
} from 'lucide-vue-next';

const props = defineProps({
  initialDate: {
    type: String,
    default: '',
  },
});

const authStore = useAuthStore();
const toastStore = useToastStore();

const canAddPoll = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll add'));
const canEditPoll = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll edit'));
const canDeletePoll = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll delete'));

const getIstTomorrow = () => {
  const tomorrow = new Date(Date.now() + 24 * 60 * 60 * 1000);
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(tomorrow);

  const year = parts.find((part) => part.type === 'year')?.value;
  const month = parts.find((part) => part.type === 'month')?.value;
  const day = parts.find((part) => part.type === 'day')?.value;

  return `${year}-${month}-${day}`;
};

const selectedPlanDate = ref(props.initialDate || getIstTomorrow());
const loading = ref(false);
const savingPlan = ref(false);
const orderLoading = ref(false);
const pendingOrderStatus = ref(null);
const markingSoaked = ref(false);
const lockingPlan = ref(false);
const savingOverride = ref(false);
const deleting = ref(false);

const board = ref({
  plan_date: selectedPlanDate.value,
  decision_start_label: '-',
  cutoff_label: '-',
  cutoff_at_iso: null,
  lock_status: 1,
  lock_status_label: 'Open',
  plan: null,
  counts: { needed: 0, skip: 0 },
  members: { needed: [], skip: [] },
  my_order: null,
});

const history = ref([]);
const members = ref([]);
const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const needsSoakingFilter = ref('0');
const soakStatusFilter = ref('0');
const lockStatusFilter = ref('0');
const assignedFilter = ref('0');
const searchQuery = ref('');

const showPlanModal = ref(false);
const isEditingPlan = ref(false);
const showOverrideModal = ref(false);
const showLockModal = ref(false);
const showDeleteModal = ref(false);
const deleteTarget = ref(null);

const defaultPlanForm = () => ({
  plan_date: selectedPlanDate.value,
  menu_name: '',
  ready_by_time: '08:00',
  needs_soaking: '1',
  soak_item_name: '',
  soak_assigned_user_id: '',
  notes: '',
});

const planForm = ref(defaultPlanForm());
const planErrors = ref({
  plan_date: '',
  ready_by_time: '',
  menu_name: '',
  soak_item_name: '',
});

const overrideForm = ref({
  user_id: '',
  order_status: '1',
  notes: '',
});
const overrideErrors = ref({
  user_id: '',
});

const nowTick = ref(Date.now());
let countdownTimer = null;
let searchDebounceTimer = null;

const isBoardLocked = computed(() => Number(board.value.lock_status) === 2);

const formatTimeLabel = (timeValue) => {
  if (!timeValue || typeof timeValue !== 'string') return '-';
  const parts = timeValue.split(':');
  if (parts.length < 2) return '-';
  const hourNum = Number(parts[0]);
  const minuteText = parts[1].padStart(2, '0');
  if (Number.isNaN(hourNum)) return '-';
  const period = hourNum >= 12 ? 'PM' : 'AM';
  const displayHour = hourNum % 12 === 0 ? 12 : hourNum % 12;
  return `${String(displayHour).padStart(2, '0')}:${minuteText} ${period}`;
};

const isSoakPending = computed(() => (
  board.value.plan?.needs_soaking === 2 && board.value.plan?.soak_status === 2
));

const isAssignedToMe = computed(() => (
  Boolean(
    board.value.plan?.soak_assigned_user_id
    && Number(board.value.plan.soak_assigned_user_id) === Number(authStore.user?.id)
  )
));

const countdownLabel = computed(() => {
  const cutoffIso = board.value.cutoff_at_iso;
  if (!cutoffIso) return '';
  const diffMs = new Date(cutoffIso).getTime() - nowTick.value;
  if (diffMs <= 0) return '';
  const totalSeconds = Math.floor(diffMs / 1000);
  const hours = Math.floor(totalSeconds / 3600);
  const minutes = Math.floor((totalSeconds % 3600) / 60);
  const seconds = totalSeconds % 60;
  return `${String(hours).padStart(2, '0')}h ${String(minutes).padStart(2, '0')}m ${String(seconds).padStart(2, '0')}s left`;
});

const visiblePages = computed(() => {
  const current = pagination.value.current_page;
  const last = pagination.value.last_page;
  const start = Math.max(1, current - 2);
  const end = Math.min(last, current + 2);
  const pages = [];
  for (let page = start; page <= end; page++) {
    pages.push(page);
  }
  return pages;
});

const rowNumber = (index) => (pagination.value.current_page - 1) * pagination.value.per_page + index + 1;

const soakBadgeClass = (status) => {
  if (Number(status) === 3) return 'bg-[#DCFCE7] text-[#15803D]';
  if (Number(status) === 2) return 'bg-rose-50 text-rose-600';
  return 'bg-slate-100 text-slate-600';
};

const notifyHeaderBellRefresh = () => {
  window.dispatchEvent(new CustomEvent('flat-kharch:notifications-updated'));
};

const fetchTiffinData = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/tiffin-plans', {
        plan_date: selectedPlanDate.value,
        page,
        per_page: 10,
        needs_soaking: needsSoakingFilter.value,
        soak_status: soakStatusFilter.value,
        lock_status: lockStatusFilter.value,
        soak_assigned_user_id: assignedFilter.value,
        search: searchQuery.value.trim(),
      });

    if (response.data?.status === 'success') {
      board.value = response.data.data.board;
      history.value = response.data.data.history;
      members.value = response.data.data.members;
      pagination.value = response.data.data.pagination;
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to load tiffin plans.');
  } finally {
    loading.value = false;
  }
};

const debouncedFetch = () => {
  clearTimeout(searchDebounceTimer);
  searchDebounceTimer = setTimeout(() => {
    fetchTiffinData(1);
  }, 350);
};

const resetPlanModal = () => {
  planForm.value = defaultPlanForm();
  planErrors.value = {
    plan_date: '',
    ready_by_time: '',
    menu_name: '',
    soak_item_name: '',
  };
  isEditingPlan.value = false;
};

const openPlanModal = (plan = null) => {
  resetPlanModal();
  if (plan) {
    isEditingPlan.value = true;
    planForm.value = {
      plan_date: plan.plan_date,
      menu_name: plan.menu_name === '-' ? '' : plan.menu_name,
      ready_by_time: plan.ready_by_time || '08:00',
      needs_soaking: String(plan.needs_soaking || 1),
      soak_item_name: plan.soak_item_name || '',
      soak_assigned_user_id: plan.soak_assigned_user_id ? String(plan.soak_assigned_user_id) : '',
      notes: plan.notes || '',
    };
  }
  showPlanModal.value = true;
};

const closePlanModal = () => {
  showPlanModal.value = false;
  resetPlanModal();
};

const onSoakingToggleChange = () => {
  planErrors.value.soak_item_name = '';
  if (planForm.value.needs_soaking !== '2') {
    planForm.value.soak_item_name = '';
    planForm.value.soak_assigned_user_id = '';
  }
};

const submitPlan = async () => {
  planErrors.value = {
    plan_date: '',
    ready_by_time: '',
    menu_name: '',
    soak_item_name: '',
  };

  let hasError = false;
  if (!planForm.value.plan_date) {
    planErrors.value.plan_date = 'Please select a tiffin date.';
    hasError = true;
  }
  if (!planForm.value.ready_by_time) {
    planErrors.value.ready_by_time = 'Please select ready-by time.';
    hasError = true;
  }
  if (!planForm.value.menu_name.trim()) {
    planErrors.value.menu_name = 'Please enter tiffin menu name.';
    hasError = true;
  }
  if (planForm.value.needs_soaking === '2' && !planForm.value.soak_item_name.trim()) {
    planErrors.value.soak_item_name = 'Please enter the kathol or item name to soak.';
    hasError = true;
  }
  if (hasError) return;

  savingPlan.value = true;
  try {
    const response = await apiClient.post('/tiffin-plans/store', {
      plan_date: planForm.value.plan_date,
      menu_name: planForm.value.menu_name.trim(),
      ready_by_time: planForm.value.ready_by_time,
      needs_soaking: Number(planForm.value.needs_soaking),
      soak_item_name: planForm.value.needs_soaking === '2' ? planForm.value.soak_item_name.trim() : null,
      soak_assigned_user_id: planForm.value.needs_soaking === '2' && planForm.value.soak_assigned_user_id
        ? Number(planForm.value.soak_assigned_user_id)
        : null,
      notes: planForm.value.notes.trim(),
    });

    if (response.data?.status === 'success') {
      selectedPlanDate.value = planForm.value.plan_date;
      toastStore.success(response.data.message || 'Tiffin plan saved.');
      closePlanModal();
      notifyHeaderBellRefresh();
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    const apiErrors = err.response?.data?.errors;
    if (apiErrors?.plan_date) planErrors.value.plan_date = apiErrors.plan_date[0];
    if (apiErrors?.menu_name) planErrors.value.menu_name = apiErrors.menu_name[0];
    if (apiErrors?.ready_by_time) planErrors.value.ready_by_time = apiErrors.ready_by_time[0];
    if (apiErrors?.soak_item_name) planErrors.value.soak_item_name = apiErrors.soak_item_name[0];
    toastStore.error(err.response?.data?.message || 'Unable to save tiffin plan.');
  } finally {
    savingPlan.value = false;
  }
};

const submitMyOrder = async (orderStatus) => {
  orderLoading.value = true;
  pendingOrderStatus.value = orderStatus;
  try {
    const response = await apiClient.post('/tiffin-plans/order', {
      plan_date: selectedPlanDate.value,
      order_status: orderStatus,
    });
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Tiffin preference saved.');
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to update tiffin preference.');
  } finally {
    orderLoading.value = false;
    pendingOrderStatus.value = null;
  }
};

const handleMarkSoaked = async (planId) => {
  markingSoaked.value = true;
  try {
    const response = await apiClient.post(`/tiffin-plans/${planId}/soaked`);
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Marked as soaked.');
      notifyHeaderBellRefresh();
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to mark as soaked.');
  } finally {
    markingSoaked.value = false;
  }
};

const openOverrideModal = (member = null) => {
  overrideErrors.value = { user_id: '' };
  overrideForm.value = {
    user_id: member ? String(member.user_id) : '',
    order_status: member ? String(member.order_status) : '1',
    notes: member?.notes || '',
  };
  showOverrideModal.value = true;
};

const closeOverrideModal = () => {
  showOverrideModal.value = false;
  overrideErrors.value = { user_id: '' };
  overrideForm.value = { user_id: '', order_status: '1', notes: '' };
};

const submitOverrideOrder = async () => {
  overrideErrors.value = { user_id: '' };
  if (!overrideForm.value.user_id) {
    overrideErrors.value.user_id = 'Please select a flat member.';
    return;
  }

  savingOverride.value = true;
  try {
    const response = await apiClient.post('/tiffin-plans/override-order', {
      user_id: Number(overrideForm.value.user_id),
      plan_date: selectedPlanDate.value,
      order_status: Number(overrideForm.value.order_status),
      notes: overrideForm.value.notes.trim(),
    });
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Tiffin order updated.');
      closeOverrideModal();
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to override tiffin order.');
  } finally {
    savingOverride.value = false;
  }
};

const confirmLockPlan = async () => {
  lockingPlan.value = true;
  try {
    const response = await apiClient.post('/tiffin-plans/lock', {
      plan_date: selectedPlanDate.value,
    });
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Tiffin plan locked.');
      showLockModal.value = false;
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to lock tiffin plan.');
  } finally {
    lockingPlan.value = false;
  }
};

const openDeleteModal = (row) => {
  deleteTarget.value = row;
  showDeleteModal.value = true;
};

const closeDeleteModal = () => {
  showDeleteModal.value = false;
  deleteTarget.value = null;
};

const confirmDelete = async () => {
  if (!deleteTarget.value) return;
  deleting.value = true;
  try {
    const response = await apiClient.post(`/tiffin-plans/delete/${deleteTarget.value.id}`);
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Tiffin plan deleted.');
      closeDeleteModal();
      notifyHeaderBellRefresh();
      await fetchTiffinData(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to delete tiffin plan.');
  } finally {
    deleting.value = false;
  }
};

watch(() => props.initialDate, (newDate) => {
  if (newDate && newDate !== selectedPlanDate.value) {
    selectedPlanDate.value = newDate;
    fetchTiffinData(1);
  }
});

onMounted(() => {
  fetchTiffinData(1);
  countdownTimer = setInterval(() => {
    nowTick.value = Date.now();
  }, 1000);
});

onUnmounted(() => {
  clearInterval(countdownTimer);
  clearTimeout(searchDebounceTimer);
});
</script>
