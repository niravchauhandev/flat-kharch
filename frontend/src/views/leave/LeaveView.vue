<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Occupancy &amp; Absence Calendar</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Away / Leave Mode
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Auto-skips chores, meal polls &amp; variable daily expenses. Fixed rent always stays equal for everyone.
          </p>
        </div>

        <button
          v-if="canAddLeave"
          type="button"
          @click="openCreateModal"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
          <Plus class="w-4 h-4 stroke-[2.5]" />
          <span>Mark Away</span>
        </button>
      </div>

      <!-- KPI Summary -->
      <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Present Today</span>
            <UserCheck class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
            {{ summary.present_today }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Away Today</span>
            <PlaneTakeoff class="w-4 h-4 text-amber-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-amber-700 tabular-nums tracking-tight block leading-tight">
            {{ summary.away_today }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Upcoming Leaves</span>
            <CalendarRange class="w-4 h-4 text-sky-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
            {{ summary.upcoming_count }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Active Flatmates</span>
            <Users class="w-4 h-4 text-emerald-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
            {{ summary.total_members }}
          </span>
        </div>
      </div>

      <!-- Visual Occupancy Calendar -->
      <div class="bg-white border border-[#E6ECF0] rounded-[20px] shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h2 class="text-base font-extrabold text-slate-900">Occupancy Calendar</h2>
            <p class="text-xs text-slate-500 mt-0.5">{{ calendar.month_label || '-' }}</p>
          </div>

          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="shiftCalendarMonth(-1)"
              class="w-9 h-9 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] hover:bg-slate-100 flex items-center justify-center text-slate-700 cursor-pointer"
              aria-label="Previous month"
            >
              <ChevronLeft class="w-4 h-4" />
            </button>
            <button
              type="button"
              @click="jumpCalendarToday"
              class="px-3 h-9 rounded-xl bg-sky-50 border border-sky-200/80 hover:bg-sky-100 text-xs font-bold text-sky-700 cursor-pointer"
            >
              Today
            </button>
            <button
              type="button"
              @click="shiftCalendarMonth(1)"
              class="w-9 h-9 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] hover:bg-slate-100 flex items-center justify-center text-slate-700 cursor-pointer"
              aria-label="Next month"
            >
              <ChevronRight class="w-4 h-4" />
            </button>
          </div>
        </div>

        <div class="p-3 sm:p-5">
          <div class="grid grid-cols-7 gap-1 sm:gap-2 mb-2">
            <div
              v-for="label in weekdayLabels"
              :key="label"
              class="text-center text-[10px] sm:text-[11px] font-bold uppercase tracking-wider text-slate-400 py-1"
            >
              {{ label }}
            </div>
          </div>

          <div class="grid grid-cols-7 gap-1 sm:gap-2">
            <div
              v-for="blank in calendarLeadingBlanks"
              :key="`blank-${blank}`"
              class="h-14 sm:h-20 rounded-xl bg-slate-50/50 border border-dashed border-slate-200/60"
            ></div>

            <button
              v-for="day in calendar.days"
              :key="day.date"
              type="button"
              @click="selectedDay = day"
              class="h-14 sm:h-20 rounded-xl border p-1 sm:p-2 flex flex-col justify-between text-left transition cursor-pointer"
              :class="[
                selectedDay?.date === day.date
                  ? 'border-sky-500 bg-sky-50/70 ring-2 ring-sky-200'
                  : day.away_count > 0
                    ? 'border-amber-200/90 bg-amber-50/50 hover:bg-amber-50'
                    : 'border-[#E6ECF0] bg-white hover:bg-slate-50',
                day.is_today ? 'shadow-[inset_0_0_0_1px_rgba(14,165,233,0.45)]' : '',
              ]"
            >
              <div class="flex items-center justify-between w-full">
                <span
                  class="text-[11px] sm:text-xs font-extrabold tabular-nums"
                  :class="day.is_today ? 'text-sky-700' : 'text-slate-700'"
                >
                  {{ day.day }}
                </span>
                <span
                  v-if="day.is_today"
                  class="hidden sm:inline-block text-[9px] font-bold px-1.5 py-0.5 rounded-full bg-sky-100 text-sky-700"
                >
                  Today
                </span>
              </div>

              <div class="flex flex-col gap-0.5 w-full">
                <span class="text-[9px] sm:text-[10px] font-bold text-emerald-700 truncate tabular-nums">
                  {{ day.present_count }} In
                </span>
                <span
                  v-if="day.away_count > 0"
                  class="text-[9px] sm:text-[10px] font-bold text-amber-700 truncate tabular-nums"
                >
                  {{ day.away_count }} Away
                </span>
              </div>
            </button>
          </div>

          <!-- Selected Day Breakdown -->
          <div
            v-if="selectedDay"
            class="mt-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] p-3.5 sm:p-4 grid grid-cols-1 md:grid-cols-2 gap-3 text-xs"
          >
            <div>
              <p class="font-bold text-emerald-700 mb-1.5">
                {{ formatDate(selectedDay.date) }} — Present ({{ selectedDay.present_count }})
              </p>
              <div v-if="selectedDay.present_members.length" class="flex flex-wrap gap-1.5">
                <span
                  v-for="member in selectedDay.present_members"
                  :key="`p-${member.id}`"
                  class="px-2.5 py-1 rounded-full bg-[#DCFCE7] text-[#15803D] font-semibold text-[11px]"
                >
                  {{ member.name }}
                </span>
              </div>
              <p v-else class="text-slate-400">-</p>
            </div>

            <div>
              <p class="font-bold text-amber-700 mb-1.5">
                Away ({{ selectedDay.away_count }})
              </p>
              <div v-if="selectedDay.away_members.length" class="flex flex-wrap gap-1.5">
                <span
                  v-for="member in selectedDay.away_members"
                  :key="`a-${member.id}`"
                  class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 font-semibold text-[11px]"
                >
                  {{ member.name }}<span v-if="member.destination !== '-'"> ({{ member.destination }})</span>
                </span>
              </div>
              <p v-else class="text-slate-400">-</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Records List Card -->
      <div class="bg-white border border-[#E6ECF0] rounded-[20px] shadow-xs overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="memberFilter"
              @change="fetchLeaves(1)"
              aria-label="Filter by flatmate"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Flatmates</option>
              <option v-for="member in members" :key="member.id" :value="String(member.id)">
                {{ member.name }}
              </option>
            </select>

            <select
              v-model="statusFilter"
              @change="fetchLeaves(1)"
              aria-label="Filter by status"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Status</option>
              <option value="1">Active</option>
              <option value="2">Cancelled</option>
            </select>

            <select
              v-model="monthFilter"
              @change="handleMonthFilterChange"
              aria-label="Filter by month"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Months</option>
              <option v-for="(label, num) in months" :key="num" :value="String(num)">
                {{ label }}
              </option>
            </select>
          </div>

          <div class="relative w-full lg:w-64 lg:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              @input="debouncedFetchLeaves"
              type="text"
              placeholder="Search..."
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            />
          </div>
        </div>

        <div v-if="loading" class="py-14 text-center">
          <div class="w-7 h-7 border-2 border-sky-500 border-t-transparent rounded-full animate-spin mx-auto mb-2.5"></div>
          <p class="text-xs font-semibold text-slate-500">Loading away records...</p>
        </div>

        <div v-else-if="leaves.length === 0" class="py-14 text-center px-4">
          <PlaneTakeoff class="w-10 h-10 text-slate-300 mx-auto mb-2.5" />
          <p class="text-sm font-bold text-slate-700">No away entries found</p>
          <p class="text-xs text-slate-400 mt-1">Mark vacation or travel dates to auto-skip chores, meals &amp; variable bills.</p>
        </div>

        <template v-else>
          <!-- Mobile Card List -->
          <div class="md:hidden divide-y divide-[#EEF2F5]">
            <div v-for="(row, index) in leaves" :key="row.id" class="p-4 space-y-2.5">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="text-sm font-extrabold text-slate-900 truncate">
                    {{ rowIndex(index) }}. {{ row.member_name }}
                  </p>
                  <p class="text-xs font-semibold text-slate-500 mt-0.5 tabular-nums">
                    {{ formatDate(row.start_date) }} → {{ formatDate(row.end_date) }} ({{ row.total_days }} days)
                  </p>
                </div>
                <span
                  class="px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                  :class="statusBadgeClass(row)"
                >
                  {{ row.status === 2 ? 'Cancelled' : row.approval_status_label }}
                </span>
              </div>

              <div class="text-xs text-slate-600 grid grid-cols-2 gap-2">
                <div><span class="text-slate-400 font-semibold">Destination:</span> {{ row.destination }}</div>
                <div><span class="text-slate-400 font-semibold">Reason:</span> {{ row.reason }}</div>
              </div>

              <div v-if="row.can_edit || row.can_cancel || row.can_delete" class="flex items-center gap-2 pt-1">
                <button
                  v-if="row.can_edit"
                  type="button"
                  @click="openEditModal(row)"
                  class="px-3 py-1.5 rounded-xl bg-sky-50 text-sky-700 text-[11px] font-bold cursor-pointer"
                >
                  Edit
                </button>
                <button
                  v-if="row.can_cancel"
                  type="button"
                  @click="openConfirmModal(row, 'cancel')"
                  class="px-3 py-1.5 rounded-xl bg-amber-50 text-amber-700 text-[11px] font-bold cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  v-if="row.can_delete"
                  type="button"
                  @click="openConfirmModal(row, 'delete')"
                  class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-700 text-[11px] font-bold cursor-pointer"
                >
                  Delete
                </button>
              </div>
            </div>
          </div>

          <!-- Desktop Table -->
          <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                  <th class="py-3 px-4 text-center w-14">#</th>
                  <th class="py-3 px-4">Flatmate</th>
                  <th class="py-3 px-4">Away Dates</th>
                  <th class="py-3 px-4 text-center">Days</th>
                  <th class="py-3 px-4">Destination</th>
                  <th class="py-3 px-4">Reason</th>
                  <th class="py-3 px-4 text-center">Status</th>
                  <th class="py-3 px-4 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#EEF2F5] text-xs">
                <tr v-for="(row, index) in leaves" :key="row.id" class="hover:bg-slate-50/70 transition">
                  <td class="py-3.5 px-4 text-center font-bold text-slate-500 tabular-nums">{{ rowIndex(index) }}</td>
                  <td class="py-3.5 px-4">
                    <p class="font-bold text-slate-900">{{ row.member_name }}</p>
                    <p class="text-[11px] text-slate-400">{{ row.member_phone }}</p>
                  </td>
                  <td class="py-3.5 px-4 font-semibold text-slate-700 tabular-nums whitespace-nowrap">
                    {{ formatDate(row.start_date) }} → {{ formatDate(row.end_date) }}
                  </td>
                  <td class="py-3.5 px-4 text-center font-extrabold text-slate-800 tabular-nums">{{ row.total_days }}</td>
                  <td class="py-3.5 px-4 text-slate-700">{{ row.destination }}</td>
                  <td class="py-3.5 px-4 text-slate-600 max-w-[220px] truncate">{{ row.reason }}</td>
                  <td class="py-3.5 px-4 text-center">
                    <span
                      class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                      :class="statusBadgeClass(row)"
                    >
                      <span class="w-1.5 h-1.5 rounded-full" :class="statusDotClass(row)"></span>
                      {{ row.status === 2 ? 'Cancelled' : row.approval_status_label }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <div class="inline-flex items-center justify-center gap-1.5">
                      <button
                        v-if="isAdmin && row.status === 1 && row.approval_status === 2"
                        type="button"
                        @click="handleApprove(row)"
                        title="Approve"
                        class="p-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 cursor-pointer"
                      >
                        <Check class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="row.can_edit"
                        type="button"
                        @click="openEditModal(row)"
                        title="Edit"
                        class="p-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 cursor-pointer"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="row.can_cancel"
                        type="button"
                        @click="openConfirmModal(row, 'cancel')"
                        title="Cancel Away"
                        class="p-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 cursor-pointer"
                      >
                        <Ban class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="row.can_delete"
                        type="button"
                        @click="openConfirmModal(row, 'delete')"
                        title="Delete"
                        class="p-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 cursor-pointer"
                      >
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
                      <span v-if="!row.can_edit && !row.can_cancel && !row.can_delete" class="text-slate-400">-</span>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Pagination Footer -->
          <div class="p-4 sm:px-5 border-t border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
            <p class="text-slate-500 font-medium tabular-nums">
              Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} results
            </p>
            <div class="flex items-center gap-1.5">
              <button
                type="button"
                :disabled="pagination.current_page <= 1"
                @click="fetchLeaves(pagination.current_page - 1)"
                class="px-3 py-1.5 rounded-lg border border-[#E6ECF0] bg-white text-slate-700 font-bold disabled:opacity-40 cursor-pointer"
              >
                Prev
              </button>
              <button
                v-for="pageNum in visiblePages"
                :key="pageNum"
                type="button"
                @click="fetchLeaves(pageNum)"
                class="w-8 h-8 rounded-lg text-xs font-bold cursor-pointer"
                :class="pageNum === pagination.current_page
                  ? 'fk-btn-blue'
                  : 'border border-[#E6ECF0] bg-white text-slate-700 hover:bg-slate-50'"
              >
                {{ pageNum }}
              </button>
              <button
                type="button"
                :disabled="pagination.current_page >= pagination.last_page"
                @click="fetchLeaves(pagination.current_page + 1)"
                class="px-3 py-1.5 rounded-lg border border-[#E6ECF0] bg-white text-slate-700 font-bold disabled:opacity-40 cursor-pointer"
              >
                Next
              </button>
            </div>
          </div>
        </template>
      </div>
    </div>

    <!-- Add / Edit Away Modal -->
    <div
      v-if="showFormModal"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-end sm:items-center justify-center p-0 sm:p-4"
      @click.self="closeFormModal"
    >
      <div class="bg-white w-full sm:max-w-lg rounded-t-[28px] sm:rounded-[24px] shadow-2xl border border-[#E6ECF0] overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between">
          <div>
            <h3 class="text-base font-extrabold text-slate-900">
              {{ isEditing ? 'Update Away Dates' : 'Mark Away / Vacation' }}
            </h3>
            <p class="text-[11px] text-slate-500 mt-0.5">Room rent remains full for all active members.</p>
          </div>
          <button
            type="button"
            @click="closeFormModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitLeaveForm" class="p-5 space-y-4">
          <div v-if="modalError" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-700">
            {{ modalError }}
          </div>

          <div v-if="isAdmin && !isEditing">
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Flatmate <span class="text-rose-600">*</span>
            </label>
            <select
              v-model="leaveForm.user_id"
              @change="clearFieldError('user_id')"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            >
              <option value="">Select</option>
              <option v-for="member in members" :key="member.id" :value="String(member.id)">
                {{ member.name }}
              </option>
            </select>
            <p v-if="fieldErrors.user_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.user_id }}</p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Start Date <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="leaveForm.start_date"
                @input="clearFieldError('start_date')"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="fieldErrors.start_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.start_date }}</p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                End Date <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="leaveForm.end_date"
                @input="clearFieldError('end_date')"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="fieldErrors.end_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.end_date }}</p>
            </div>
          </div>

          <div
            v-if="formTotalDays > 0"
            class="px-3.5 py-2.5 rounded-xl bg-amber-50/80 border border-amber-200/80 text-xs font-semibold text-amber-800 flex items-center justify-between"
          >
            <span>Duration</span>
            <span class="font-extrabold tabular-nums">{{ formTotalDays }} day{{ formTotalDays === 1 ? '' : 's' }}</span>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Destination</label>
            <input
              v-model="leaveForm.destination"
              type="text"
              maxlength="150"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            />
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Reason</label>
            <textarea
              v-model="leaveForm.reason"
              rows="2"
              maxlength="255"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
            ></textarea>
          </div>

          <div class="flex items-center justify-end gap-2 pt-2">
            <button
              type="button"
              @click="closeFormModal"
              class="px-4 py-2.5 rounded-xl border border-[#E6ECF0] bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer"
            >
              Close
            </button>
            <button
              type="submit"
              :disabled="submitting"
              class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
              <span>{{ submitting ? 'Please wait...' : (isEditing ? 'Update' : 'Save Away Dates') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Cancel / Delete Confirmation Modal -->
    <div
      v-if="showConfirmModal"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-center justify-center p-4"
      @click.self="closeConfirmModal"
    >
      <div class="bg-white w-full max-w-sm rounded-[24px] shadow-2xl border border-[#E6ECF0] p-5 space-y-4">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h3 class="text-base font-extrabold text-slate-900">
              {{ confirmAction === 'delete' ? 'Delete Away Entry' : 'Cancel Away Entry' }}
            </h3>
            <p class="text-xs text-slate-500 mt-1 leading-relaxed">
              {{ confirmAction === 'delete'
                ? `Remove ${confirmTarget?.member_name || '-'}'s entry (${confirmTarget?.start_date || '-'} to ${confirmTarget?.end_date || '-'})?`
                : `Mark ${confirmTarget?.member_name || '-'} back as present for ${confirmTarget?.start_date || '-'} to ${confirmTarget?.end_date || '-'}?`
              }}
            </p>
          </div>
          <button
            type="button"
            @click="closeConfirmModal"
            class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer shrink-0"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="flex items-center justify-end gap-2">
          <button
            type="button"
            @click="closeConfirmModal"
            class="px-4 py-2 rounded-xl border border-[#E6ECF0] bg-white text-xs font-bold text-slate-700 cursor-pointer"
          >
            Close
          </button>
          <button
            type="button"
            :disabled="confirmBusy"
            @click="executeConfirmAction"
            class="px-4 py-2 rounded-xl text-xs font-bold text-white flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            :class="confirmAction === 'delete' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-amber-600 hover:bg-amber-700'"
          >
            <Loader2 v-if="confirmBusy" class="w-3.5 h-3.5 animate-spin" />
            <span>{{ confirmBusy ? 'Please wait...' : (confirmAction === 'delete' ? 'Delete' : 'Cancel Away') }}</span>
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import {
  Plus,
  UserCheck,
  PlaneTakeoff,
  CalendarRange,
  Users,
  ChevronLeft,
  ChevronRight,
  Search,
  Pencil,
  Ban,
  Trash2,
  Check,
  X,
  Loader2,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const weekdayLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const todayIso = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' });

const loading = ref(false);
const leaves = ref([]);
const members = ref([]);
const months = ref({});
const summary = ref({
  today_date: todayIso(),
  total_members: 0,
  present_today: 0,
  away_today: 0,
  upcoming_count: 0,
  pending_count: 0,
});

const now = new Date();
const calendarMonth = ref(now.getMonth() + 1);
const calendarYear = ref(now.getFullYear());
const calendar = ref({
  month: calendarMonth.value,
  year: calendarYear.value,
  month_label: '',
  first_day_weekday: 1,
  total_members: 0,
  days: [],
});
const selectedDay = ref(null);

const memberFilter = ref('0');
const statusFilter = ref('0');
const monthFilter = ref('0');
const searchQuery = ref('');

const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const showFormModal = ref(false);
const isEditing = ref(false);
const submitting = ref(false);
const modalError = ref('');
const fieldErrors = ref({});

const showConfirmModal = ref(false);
const confirmTarget = ref(null);
const confirmAction = ref('cancel');
const confirmBusy = ref(false);

const isAdmin = computed(() => authStore.isAdmin);
const canAddLeave = computed(() => authStore.isAdmin || authStore.can?.('leave add') !== false);

const defaultForm = () => ({
  id: null,
  user_id: authStore.user?.id ? String(authStore.user.id) : '',
  start_date: todayIso(),
  end_date: todayIso(),
  destination: '',
  reason: '',
});

const leaveForm = ref(defaultForm());

const calendarLeadingBlanks = computed(() => {
  const first = Number(calendar.value.first_day_weekday || 1);
  return Math.max(0, first - 1);
});

const formTotalDays = computed(() => {
  if (!leaveForm.value.start_date || !leaveForm.value.end_date) return 0;
  const start = new Date(`${leaveForm.value.start_date}T00:00:00`);
  const end = new Date(`${leaveForm.value.end_date}T00:00:00`);
  if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime()) || end < start) return 0;
  return Math.floor((end - start) / 86400000) + 1;
});

const visiblePages = computed(() => {
  const total = pagination.value.last_page;
  const current = pagination.value.current_page;
  const pages = [];
  const start = Math.max(1, current - 2);
  const end = Math.min(total, current + 2);
  for (let i = start; i <= end; i += 1) {
    pages.push(i);
  }
  return pages;
});

const rowIndex = (index) => ((pagination.value.current_page - 1) * pagination.value.per_page) + index + 1;

const formatDate = (value) => {
  if (!value || value === '-') return '-';
  const parsed = new Date(`${value}T00:00:00`);
  if (Number.isNaN(parsed.getTime())) return value;
  return parsed.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
};

const statusBadgeClass = (row) => {
  if (row.status === 2) return 'bg-slate-100 text-slate-600';
  if (row.approval_status === 1) return 'bg-[#DCFCE7] text-[#15803D]';
  if (row.approval_status === 2) return 'bg-amber-100 text-amber-800';
  return 'bg-rose-100 text-rose-700';
};

const statusDotClass = (row) => {
  if (row.status === 2) return 'bg-slate-400';
  if (row.approval_status === 1) return 'bg-emerald-600';
  if (row.approval_status === 2) return 'bg-amber-600';
  return 'bg-rose-600';
};

const clearFieldError = (field) => {
  if (fieldErrors.value[field]) {
    const next = { ...fieldErrors.value };
    delete next[field];
    fieldErrors.value = next;
  }
};

const resetErrors = () => {
  modalError.value = '';
  fieldErrors.value = {};
};

let searchTimer = null;
const debouncedFetchLeaves = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => fetchLeaves(1), 300);
};

const syncSelectedDay = () => {
  const days = calendar.value.days || [];
  if (!days.length) {
    selectedDay.value = null;
    return;
  }
  const previousDate = selectedDay.value?.date;
  selectedDay.value = days.find((d) => d.date === previousDate)
    || days.find((d) => d.is_today)
    || days[0];
};

const fetchLeaves = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/leaves', {
        page,
        per_page: pagination.value.per_page,
        search: searchQuery.value,
        user_id: Number(memberFilter.value) || undefined,
        status: Number(statusFilter.value) || undefined,
        month: Number(monthFilter.value) || calendarMonth.value,
        year: calendarYear.value,
      });

    if (response.data?.status === 'success') {
      const payload = response.data.data;
      leaves.value = payload.leaves || [];
      summary.value = payload.summary || summary.value;
      members.value = payload.members || [];
      months.value = payload.months || {};
      if (payload.calendar) {
        calendar.value = payload.calendar;
        syncSelectedDay();
      }
      pagination.value = payload.pagination;
    }
  } catch (error) {
    toast.error(error.response?.data?.message || 'Failed to load away records.');
  } finally {
    loading.value = false;
  }
};

const fetchCalendarOnly = async () => {
  try {
    const response = await apiClient.post('/leaves/calendar', {
        month: calendarMonth.value,
        year: calendarYear.value,
      });
    if (response.data?.status === 'success') {
      calendar.value = response.data.data;
      syncSelectedDay();
    }
  } catch (error) {
    toast.error(error.response?.data?.message || 'Failed to load calendar.');
  }
};

const shiftCalendarMonth = (delta) => {
  let nextMonth = calendarMonth.value + delta;
  let nextYear = calendarYear.value;
  if (nextMonth < 1) {
    nextMonth = 12;
    nextYear -= 1;
  } else if (nextMonth > 12) {
    nextMonth = 1;
    nextYear += 1;
  }
  calendarMonth.value = nextMonth;
  calendarYear.value = nextYear;
  fetchCalendarOnly();
};

const jumpCalendarToday = () => {
  const current = new Date();
  calendarMonth.value = current.getMonth() + 1;
  calendarYear.value = current.getFullYear();
  selectedDay.value = null;
  fetchCalendarOnly();
};

const handleMonthFilterChange = () => {
  const selected = Number(monthFilter.value);
  if (selected >= 1 && selected <= 12) {
    calendarMonth.value = selected;
  }
  fetchLeaves(1);
};

const openCreateModal = () => {
  resetErrors();
  isEditing.value = false;
  leaveForm.value = defaultForm();
  showFormModal.value = true;
};

const openEditModal = (row) => {
  resetErrors();
  isEditing.value = true;
  leaveForm.value = {
    id: row.id,
    user_id: String(row.user_id),
    start_date: row.start_date === '-' ? todayIso() : row.start_date,
    end_date: row.end_date === '-' ? todayIso() : row.end_date,
    destination: row.destination === '-' ? '' : row.destination,
    reason: row.reason === '-' ? '' : row.reason,
  };
  showFormModal.value = true;
};

const closeFormModal = () => {
  showFormModal.value = false;
  isEditing.value = false;
  leaveForm.value = defaultForm();
  resetErrors();
};

const validateForm = () => {
  const errors = {};
  if (isAdmin.value && !isEditing.value && !leaveForm.value.user_id) {
    errors.user_id = 'Please select a flatmate.';
  }
  if (!leaveForm.value.start_date) {
    errors.start_date = 'Please select a start date.';
  }
  if (!leaveForm.value.end_date) {
    errors.end_date = 'Please select an end date.';
  } else if (leaveForm.value.start_date && leaveForm.value.end_date < leaveForm.value.start_date) {
    errors.end_date = 'End date cannot be earlier than start date.';
  }
  fieldErrors.value = errors;
  return Object.keys(errors).length === 0;
};

const submitLeaveForm = async () => {
  resetErrors();
  if (!validateForm()) return;

  submitting.value = true;
  try {
    const payload = {
      user_id: leaveForm.value.user_id ? Number(leaveForm.value.user_id) : undefined,
      start_date: leaveForm.value.start_date,
      end_date: leaveForm.value.end_date,
      destination: leaveForm.value.destination.trim() || null,
      reason: leaveForm.value.reason.trim() || null,
    };

    const response = isEditing.value
      ? await apiClient.post(`/leaves/update/${leaveForm.value.id}`, payload)
      : await apiClient.post('/leaves/store', payload);

    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Away dates saved.');
      closeFormModal();
      await fetchLeaves(isEditing.value ? pagination.value.current_page : 1);
    }
  } catch (error) {
    const serverErrors = error.response?.data?.errors || {};
    if (Object.keys(serverErrors).length) {
      const mapped = {};
      Object.keys(serverErrors).forEach((key) => {
        mapped[key] = serverErrors[key][0];
      });
      fieldErrors.value = mapped;
    }
    modalError.value = error.response?.data?.message || 'Unable to save away dates.';
  } finally {
    submitting.value = false;
  }
};

const openConfirmModal = (row, action) => {
  confirmTarget.value = row;
  confirmAction.value = action;
  showConfirmModal.value = true;
};

const closeConfirmModal = () => {
  showConfirmModal.value = false;
  confirmTarget.value = null;
};

const executeConfirmAction = async () => {
  if (!confirmTarget.value) return;
  confirmBusy.value = true;
  try {
    const targetId = confirmTarget.value.id;
    const response = confirmAction.value === 'delete'
      ? await apiClient.post(`/leaves/delete/${targetId}`)
      : await apiClient.post(`/leaves/${targetId}/cancel`);

    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Updated successfully.');
      closeConfirmModal();
      await fetchLeaves(pagination.value.current_page);
    }
  } catch (error) {
    toast.error(error.response?.data?.message || 'Action failed.');
  } finally {
    confirmBusy.value = false;
  }
};

const handleApprove = async (row) => {
  try {
    const response = await apiClient.post(`/leaves/${row.id}/approve`);
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Approved.');
      await fetchLeaves(pagination.value.current_page);
    }
  } catch (error) {
    toast.error(error.response?.data?.message || 'Approval failed.');
  }
};

onMounted(() => {
  fetchLeaves(1);
});
</script>
