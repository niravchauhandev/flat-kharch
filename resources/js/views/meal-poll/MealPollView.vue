<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Daily Kitchen Headcount</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Live Meal Poll
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Lunch (10:00 AM), Dinner (6:00 PM) &amp; Next-Day Tiffin (previous night 9:00 PM) IST
          </p>
        </div>

        <div v-if="activeTab !== 'tiffin'" class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <div class="flex items-center gap-2 px-3 py-2 rounded-2xl bg-white border border-[#E6ECF0] shadow-xs">
            <CalendarDays class="w-4 h-4 text-sky-600 shrink-0" />
            <input
              v-model="selectedDate"
              @change="fetchMealPolls(1)"
              type="date"
              aria-label="Poll date"
              class="text-xs font-bold text-slate-800 bg-transparent focus:outline-none cursor-pointer"
            />
          </div>

          <button
            v-if="canEditPoll"
            @click="openOverrideModal()"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer"
          >
            <ShieldCheck class="w-4 h-4" />
            <span>Admin Override</span>
          </button>
        </div>
      </div>

      <div class="bg-white border border-[#E6ECF0] rounded-[18px] p-1.5 shadow-[0_2px_10px_rgba(15,23,42,0.035)] grid grid-cols-3 gap-1.5">
        <button
          @click="switchTab('lunch')"
          class="flex items-center justify-center gap-1.5 sm:gap-2 py-2.5 px-2 sm:px-3 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'lunch'
            ? 'fk-btn-blue'
            : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <Sun class="w-4 h-4 shrink-0" />
          <span>Lunch</span>
        </button>

        <button
          @click="switchTab('dinner')"
          class="flex items-center justify-center gap-1.5 sm:gap-2 py-2.5 px-2 sm:px-3 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'dinner'
            ? 'fk-btn-blue'
            : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <Moon class="w-4 h-4 shrink-0" />
          <span>Dinner</span>
        </button>

        <button
          @click="switchTab('tiffin')"
          class="flex items-center justify-center gap-1.5 sm:gap-2 py-2.5 px-2 sm:px-3 rounded-[13px] text-xs sm:text-sm font-bold transition-all cursor-pointer"
          :class="activeTab === 'tiffin'
            ? 'fk-btn-blue'
            : 'text-slate-600 hover:text-slate-900 hover:bg-[#F5F7F8]'"
        >
          <Briefcase class="w-4 h-4 shrink-0" />
          <span>Tiffin</span>
        </button>
      </div>

      <TiffinPlannerSection
        v-if="activeTab === 'tiffin'"
        :initial-date="tiffinQueryDate"
      />

      <template v-else>

      <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
        <div class="lg:col-span-5 fk-card p-5 flex flex-col justify-between gap-4">
          <div class="flex items-start justify-between gap-3">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                Your Preference
              </p>
              <h2 class="text-lg font-extrabold text-slate-900 mt-0.5">
                {{ pctiveSlot.meal_type_label }} • {{ formatDate(board.poll_date) }}
              </h2>
              <p class="text-xs font-medium text-slate-500 mt-1 flex items-center gap-1.5">
                <Clock class="w-3.5 h-3.5 text-sky-500 shrink-0" />
                <span>Cutoff: {{ pctiveSlot.cutoff_label }} IST</span>
                <span v-if="!isActiveSlotLocked && countdownLabel" class="font-bold text-sky-600">
                  ({{ countdownLabel }})
                </span>
              </p>
            </div>

            <span
              class="px-2.5 py-1 rounded-full text-[11px] font-bold inline-flex items-center gap-1 shrink-0"
              :class="isActiveSlotLocked ? 'bg-rose-50 text-rose-600 border border-rose-200/70' : 'bg-[#DCFCE7] text-[#15803D] border border-emerald-200/70'"
            >
              <Lock v-if="isActiveSlotLocked" class="w-3 h-3" />
              <LockOpen v-else class="w-3 h-3" />
              <span>{{ pctiveSlot.lock_status_label }}</span>
            </span>
          </div>

          <div class="grid grid-cols-3 gap-2.5">
            <button
              v-for="option in mealOptions"
              :key="option.value"
              :disabled="voteLoading || isActiveSlotLocked || !cpnVote"
              @click="submitMyVote(option.value)"
              class="p-3 rounded-2xl border text-center transition-all flex flex-col items-center justify-center gap-1.5 cursor-pointer disabled:cursor-not-allowed disabled:opacity-60"
              :class="pctiveSlot.my_vote?.meal_status === option.value
                ? option.activeClass
                : 'bg-[#F5F7F8] border-[#E6ECF0] text-slate-700 hover:bg-white hover:border-sky-200'"
            >
              <component :is="option.icon" class="w-5 h-5" />
              <span class="text-xs font-bold leading-tight">
                {{ voteLoading && pendingVoteValue === option.value ? 'Please wait...' : option.label }}
              </span>
            </button>
          </div>

          <div class="pt-3 border-t border-[#E6ECF0] flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="text-slate-600 font-medium">
              Current choice:
              <strong class="text-slate-900">
                {{ pctiveSlot.my_vote ? pctiveSlot.my_vote.meal_status_label : 'Not voted' }}
              </strong>
              <span
                v-if="pctiveSlot.my_vote?.override_flag === 2"
                class="ml-1.5 px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-bold"
              >
                Admin Override
              </span>
            </div>

            <button
              v-if="canEditPoll && !isActiveSlotLocked"
              :disabled="lockingSlot"
              @click="openLockModal"
              class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200/80 text-rose-600 font-bold text-[11px] flex items-center gap-1.5 transition cursor-pointer disabled:opacity-60"
            >
              <Lock class="w-3.5 h-3.5" />
              <span>{{ lockingSlot ? 'Please wait...' : 'Lock Now' }}</span>
            </button>
          </div>

          <p v-if="isActiveSlotLocked" class="text-[11px] font-medium text-rose-600 bg-rose-50/70 border border-rose-200/60 rounded-xl px-3 py-2">
            Poll is locked ({{ pctiveSlot.locked_by_name }}). Members cannot change votes after cutoff; admin can override if needed.
          </p>
        </div>

        <div class="lg:col-span-7 fk-card-green rounded-[22px] p-5 flex flex-col justify-between gap-4">
          <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
            <div>
              <p class="text-[11px] font-bold uppercase tracking-wider text-[#047857]">
                Cook Headcount Summary
              </p>
              <h2 class="text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tracking-tight mt-0.5">
                {{ pctiveSlot.meal_type_label }} • {{ pctiveSlot.counts.total_members }} Members
              </h2>
            </div>

            <button
              :disabled="sharingSummary"
              @click="shareCookSummary"
              class="px-3.5 py-2 rounded-xl bg-white hover:bg-emerald-50 border border-emerald-200 text-[#065F46] font-bold text-xs flex items-center gap-1.5 shadow-xs transition cursor-pointer self-start disabled:opacity-60"
            >
              <Share2 class="w-3.5 h-3.5" />
              <span>{{ sharingSummary ? 'Please wait...' : 'Share to WhatsApp' }}</span>
            </button>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
            <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
              <p class="text-[11px] font-bold text-[#047857]">Eating</p>
              <p class="text-xl font-extrabold text-[#064E3B] tabular-nums mt-0.5">{{ pctiveSlot.counts.eating }}</p>
            </div>
            <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
              <p class="text-[11px] font-bold text-rose-600">Out</p>
              <p class="text-xl font-extrabold text-slate-900 tabular-nums mt-0.5">{{ pctiveSlot.counts.out }}</p>
            </div>
            <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
              <p class="text-[11px] font-bold text-amber-600">Fasting</p>
              <p class="text-xl font-extrabold text-slate-900 tabular-nums mt-0.5">{{ pctiveSlot.counts.fasting }}</p>
            </div>
            <div class="bg-white/85 border border-emerald-200/80 rounded-2xl p-3">
              <p class="text-[11px] font-bold text-slate-500">Pending</p>
              <p class="text-xl font-extrabold text-slate-900 tabular-nums mt-0.5">{{ pctiveSlot.counts.pending }}</p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
            <div
              v-for="group in rosterGroups"
              :key="group.key"
              class="bg-white/85 border border-emerald-200/70 rounded-2xl p-3"
            >
              <p class="font-bold text-[11px] uppercase tracking-wide mb-2" :class="group.labelClass">
                {{ group.title }}
              </p>
              <div v-if="pctiveSlot.members[group.key].length" class="flex flex-wrap gap-1.5">
                <button
                  v-for="member in pctiveSlot.members[group.key]"
                  :key="member.user_id"
                  type="button"
                  :disabled="!canEditPoll"
                  @click="canEditPoll ? openOverrideModal(member) : null"
                  class="px-2.5 py-1 rounded-full text-[11px] font-semibold transition"
                  :class="[
                    group.chipClass,
                    canEditPoll ? 'cursor-pointer hover:opacity-85' : 'cursor-default',
                  ]"
                >
                  {{ member.member_name }}<span v-if="member.is_away" class="ml-1 opacity-75">(Away)</span>
                </button>
              </div>
              <p v-else class="text-slate-400 font-medium">-</p>
            </div>
          </div>
        </div>
      </div>

      <div class="fk-card overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="mealTypeFilter"
              @change="fetchMealPolls(1)"
              aria-label="Filter by meal type"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Meals</option>
              <option value="1">Lunch</option>
              <option value="2">Dinner</option>
            </select>

            <select
              v-model="mealStatusFilter"
              @change="fetchMealPolls(1)"
              aria-label="Filter by preference"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Choices</option>
              <option value="1">Eating</option>
              <option value="2">Out / Skipping</option>
              <option value="3">Fasting</option>
            </select>

            <select
              v-model="lockStatusFilter"
              @change="fetchMealPolls(1)"
              aria-label="Filter by lock status"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Locks</option>
              <option value="1">Open</option>
              <option value="2">Locked</option>
            </select>

            <select
              v-model="memberFilter"
              @change="fetchMealPolls(1)"
              aria-label="Filter by member"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Members</option>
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
          Loading meal poll records...
        </div>

        <div v-else-if="history.length === 0" class="p-12 text-center">
          <UtensilsCrossed class="w-10 h-10 text-slate-300 mx-auto mb-2.5" />
          <p class="text-sm font-bold text-slate-700">No meal poll entries found</p>
          <p class="text-xs text-slate-400 mt-1">Vote for lunch or dinner above to build the live kitchen count.</p>
        </div>

        <div v-else>
          <div class="md:hidden divide-y divide-[#E6ECF0]">
            <div v-for="(row, index) in history" :key="row.id" class="p-4 space-y-2.5">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <p class="text-sm font-bold text-slate-900 truncate">
                    {{ rowNumber(index) }}. {{ row.member_name }}
                  </p>
                  <p class="text-[11px] font-medium text-slate-500 mt-0.5">
                    {{ formatDate(row.poll_date) }} • {{ row.meal_type_label }}
                  </p>
                </div>
                <span
                  class="px-2.5 py-0.5 rounded-full text-[11px] font-bold shrink-0"
                  :class="statusChipClass(row.meal_status)"
                >
                  {{ row.meal_status_label }}
                </span>
              </div>

              <div class="flex items-center justify-between gap-2 text-[11px]">
                <div class="flex items-center gap-1.5">
                  <span
                    class="px-2 py-0.5 rounded-full font-bold"
                    :class="row.lock_status === 2 ? 'bg-rose-50 text-rose-600' : 'bg-[#DCFCE7] text-[#15803D]'"
                  >
                    {{ row.lock_status_label }}
                  </span>
                  <span
                    v-if="row.override_flag === 2"
                    class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 font-bold"
                  >
                    Override
                  </span>
                </div>

                <div v-if="canEditPoll || canDeletePoll" class="flex items-center gap-1.5">
                  <button
                    v-if="canEditPoll"
                    @click="openOverrideFromRow(row)"
                    title="Override Vote"
                    class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 transition cursor-pointer"
                  >
                    <Pencil class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="canDeletePoll"
                    @click="openDeleteModal(row)"
                    title="Delete Entry"
                    class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer"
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
                  <th class="py-3.5 px-4 text-left">Date</th>
                  <th class="py-3.5 px-4 text-left">Member</th>
                  <th class="py-3.5 px-4 text-center">Meal</th>
                  <th class="py-3.5 px-4 text-center">Status</th>
                  <th class="py-3.5 px-4 text-center">Lock</th>
                  <th class="py-3.5 px-4 text-left">Notes</th>
                  <th v-if="canEditPoll || canDeletePoll" class="py-3.5 px-4 text-center w-28">Actions</th>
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
                    {{ formatDate(row.poll_date) }}
                  </td>
                  <td class="py-3.5 px-4 font-bold text-slate-900 whitespace-nowrap">
                    {{ row.member_name }}
                    <span
                      v-if="row.override_flag === 2"
                      class="ml-1.5 px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[10px] font-bold"
                    >
                      Override
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-center whitespace-nowrap">
                    <span class="px-2.5 py-0.5 rounded-full bg-sky-50 text-sky-700 text-[11px] font-bold">
                      {{ row.meal_type_label }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-center whitespace-nowrap">
                    <span
                      class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                      :class="statusChipClass(row.meal_status)"
                    >
                      {{ row.meal_status_label }}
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
                  <td class="py-3.5 px-4 text-slate-500 max-w-[220px] truncate">
                    {{ row.notes || '-' }}
                  </td>
                  <td v-if="canEditPoll || canDeletePoll" class="py-3.5 px-4">
                    <div class="flex items-center justify-center gap-1.5">
                      <button
                        v-if="canEditPoll"
                        @click="openOverrideFromRow(row)"
                        title="Override Vote"
                        class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 transition cursor-pointer"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canDeletePoll"
                        @click="openDeleteModal(row)"
                        title="Delete Entry"
                        class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer"
                      >
                        <Trash2 class="w-3.5 h-3.5" />
                      </button>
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
              @click="fetchMealPolls(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="pageNum in visiblePages"
              :key="pageNum"
              @click="fetchMealPolls(pageNum)"
              class="min-w-[32px] h-8 px-2 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="pageNum === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-100'"
            >
              {{ pageNum }}
            </button>

            <button
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchMealPolls(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <div
        v-if="showOverrideModal"
        @click.self="closeOverrideModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-extrabold text-slate-900">Admin Meal Override</h3>
            <button
              @click="closeOverrideModal"
              class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <form @submit.prevent="submitOverride" class="space-y-4">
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

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Poll Date <span class="text-rose-600">*</span>
                </label>
                <input
                  v-model="overrideForm.poll_date"
                  @input="overrideErrors.poll_date = ''"
                  type="date"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="overrideErrors.poll_date" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ overrideErrors.poll_date }}
                </p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Meal Slot <span class="text-rose-600">*</span>
                </label>
                <select
                  v-model="overrideForm.meal_type"
                  @change="overrideErrors.meal_type = ''"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="1">Lunch</option>
                  <option value="2">Dinner</option>
                </select>
                <p v-if="overrideErrors.meal_type" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ overrideErrors.meal_type }}
                </p>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Meal Status <span class="text-rose-600">*</span>
              </label>
              <select
                v-model="overrideForm.meal_status"
                @change="overrideErrors.meal_status = ''"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="1">Eating</option>
                <option value="2">Out / Skipping</option>
                <option value="3">Fasting</option>
              </select>
              <p v-if="overrideErrors.meal_status" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ overrideErrors.meal_status }}
              </p>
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
                {{ savingOverride ? 'Please wait...' : 'Save Override' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <div
        v-if="showLockModal"
        @click.self="closeLockModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[26px] w-full max-w-sm p-6 shadow-2xl fk-animate-up">
          <div class="flex items-center justify-between mb-3">
            <h3 class="text-base font-extrabold text-slate-900">Lock {{ pctiveSlot.meal_type_label }} Poll</h3>
            <button
              @click="closeLockModal"
              class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
            >
              <X class="w-4 h-4" />
            </button>
          </div>
          <p class="text-xs text-slate-600 leading-relaxed">
            Locking <strong>{{ pctiveSlot.meal_type_label }}</strong> for <strong>{{ formatDate(board.poll_date) }}</strong> prevents members from editing their votes. Only admins can override afterward.
          </p>
          <div class="flex items-center justify-end gap-2 mt-5">
            <button
              @click="closeLockModal"
              class="px-4 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              Cancel
            </button>
            <button
              :disabled="lockingSlot"
              @click="confirmLockSlot"
              class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60"
            >
              {{ lockingSlot ? 'Please wait...' : 'Confirm Lock' }}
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
            <h3 class="text-base font-extrabold text-slate-900">Delete Poll Entry</h3>
            <button
              @click="closeDeleteModal"
              class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-500 cursor-pointer"
            >
              <X class="w-4 h-4" />
            </button>
          </div>
          <p class="text-xs text-slate-600 leading-relaxed">
            Remove <strong>{{ deleteTarget?.member_name || '-' }}</strong>'s <strong>{{ deleteTarget?.meal_type_label || '-' }}</strong> vote for <strong>{{ formatDate(deleteTarget?.poll_date) }}</strong>?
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
      </template>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { useRoute } from 'vue-router';
import AppLayout from '@/components/layout/AppLayout.vue';
import TiffinPlannerSection from '@/views/meal-poll/TiffinPlannerSection.vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { formatDate } from '@/utils/format';
import {
  Briefcase,
  CalendarDays,
  CheckCircle2,
  XCircle,
  Salad,
  Sun,
  Moon,
  Clock,
  Lock,
  LockOpen,
  ShieldCheck,
  Share2,
  Search,
  Pencil,
  Trash2,
  X,
  UtensilsCrossed,
} from 'lucide-vue-next';

const route = useRoute();
const authStore = useAuthStore();
const toastStore = useToastStore();

const activeTab = ref('lunch');
const tiffinQueryDate = ref('');

const cpnVote = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll add'));
const canEditPoll = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll edit'));
const canDeletePoll = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('meal-poll delete'));

const getIstTodpy = () => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());

  const year = parts.find((part) => part.type === 'year')?.value;
  const month = parts.find((part) => part.type === 'month')?.value;
  const day = parts.find((part) => part.type === 'day')?.value;

  return `${year}-${month}-${day}`;
};

const emptySlot = (mealType, label, cutoff) => ({
  meal_type: mealType,
  meal_type_label: label,
  cutoff_label: cutoff,
  cutoff_at_iso: null,
  lock_status: 1,
  lock_status_label: 'Open',
  locked_by_name: '-',
  counts: { total_members: 0, eating: 0, out: 0, fasting: 0, pending: 0 },
  members: { eating: [], out: [], fasting: [], pending: [] },
  my_vote: null,
});

const selectedDate = ref(getIstTodpy());
const activeMealType = ref(1);
const loading = ref(false);
const voteLoading = ref(false);
const pendingVoteValue = ref(null);
const lockingSlot = ref(false);
const sharingSummary = ref(false);
const savingOverride = ref(false);
const deleting = ref(false);

const board = ref({
  poll_date: selectedDate.value,
  slots: {
    lunch: emptySlot(1, 'Lunch', '10:00 AM'),
    dinner: emptySlot(2, 'Dinner', '06:00 PM'),
  },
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

const mealTypeFilter = ref('0');
const mealStatusFilter = ref('0');
const lockStatusFilter = ref('0');
const memberFilter = ref('0');
const searchQuery = ref('');

const showOverrideModal = ref(false);
const showLockModal = ref(false);
const showDeleteModal = ref(false);
const deleteTarget = ref(null);

const defaultOverrideForm = () => ({
  user_id: '',
  poll_date: selectedDate.value,
  meal_type: String(activeMealType.value),
  meal_status: '1',
  notes: '',
});

const overrideForm = ref(defaultOverrideForm());
const overrideErrors = ref({
  user_id: '',
  poll_date: '',
  meal_type: '',
  meal_status: '',
});

const nowTick = ref(Date.now());
let countdownTimer = null;
let searchDebounceTimer = null;

const mealOptions = [
  {
    value: 1,
    label: 'Eating',
    icon: CheckCircle2,
    activeClass: 'bg-[#DCFCE7] border-emerald-400 text-[#065F46] shadow-xs',
  },
  {
    value: 2,
    label: 'Out / Skip',
    icon: XCircle,
    activeClass: 'bg-rose-50 border-rose-300 text-rose-700 shadow-xs',
  },
  {
    value: 3,
    label: 'Fasting',
    icon: Salad,
    activeClass: 'bg-amber-50 border-amber-300 text-amber-800 shadow-xs',
  },
];

const rosterGroups = [
  {
    key: 'eating',
    title: 'Eating',
    labelClass: 'text-[#047857]',
    chipClass: 'bg-[#DCFCE7] text-[#065F46]',
  },
  {
    key: 'out',
    title: 'Out / Skipping',
    labelClass: 'text-rose-600',
    chipClass: 'bg-rose-50 text-rose-700',
  },
  {
    key: 'fasting',
    title: 'Fasting',
    labelClass: 'text-amber-600',
    chipClass: 'bg-amber-50 text-amber-800',
  },
  {
    key: 'pending',
    title: 'Pending Response',
    labelClass: 'text-slate-500',
    chipClass: 'bg-slate-100 text-slate-700',
  },
];

const pctiveSlot = computed(() => (
  activeMealType.value === 1 ? board.value.slots.lunch : board.value.slots.dinner
));

const isActiveSlotLocked = computed(() => Number(pctiveSlot.value?.lock_status) === 2);

const countdownLabel = computed(() => {
  const cutoffIso = pctiveSlot.value?.cutoff_at_iso;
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

const statusChipClass = (mealStatus) => {
  if (Number(mealStatus) === 1) return 'bg-[#DCFCE7] text-[#15803D]';
  if (Number(mealStatus) === 2) return 'bg-rose-50 text-rose-600';
  if (Number(mealStatus) === 3) return 'bg-amber-50 text-amber-700';
  return 'bg-slate-100 text-slate-600';
};

const fetchMealPolls = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/meal-polls', {
        poll_date: selectedDate.value,
        page,
        per_page: 10,
        meal_type: mealTypeFilter.value,
        meal_status: mealStatusFilter.value,
        lock_status: lockStatusFilter.value,
        user_id: memberFilter.value,
        search: searchQuery.value.trim(),
      });

    if (response.data?.status === 'success') {
      board.value = response.data.data.board;
      history.value = response.data.data.history;
      members.value = response.data.data.members;
      pagination.value = response.data.data.pagination;
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to load meal poll data.');
  } finally {
    loading.value = false;
  }
};

const debouncedFetch = () => {
  clearTimeout(searchDebounceTimer);
  searchDebounceTimer = setTimeout(() => {
    fetchMealPolls(1);
  }, 350);
};

const submitMyVote = async (mealStatus) => {
  voteLoading.value = true;
  pendingVoteValue.value = mealStatus;
  try {
    const response = await apiClient.post('/meal-polls/vote', {
      poll_date: selectedDate.value,
      meal_type: activeMealType.value,
      meal_status: mealStatus,
    });
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Meal preference saved.');
      await fetchMealPolls(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Could not save meal preference.');
  } finally {
    voteLoading.value = false;
    pendingVoteValue.value = null;
  }
};

const shareCookSummary = async () => {
  sharingSummary.value = true;
  try {
    const response = await apiClient.post('/meal-polls/cook-summary', {
        poll_date: selectedDate.value,
        meal_type: activeMealType.value,
      });
    if (response.data?.status === 'success' && response.data.data?.whatsapp_url) {
      window.open(response.data.data.whatsapp_url, '_blank', 'noopener,noreferrer');
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Could not generate WhatsApp summary.');
  } finally {
    sharingSummary.value = false;
  }
};

const resetOverrideState = () => {
  overrideForm.value = defaultOverrideForm();
  overrideErrors.value = {
    user_id: '',
    poll_date: '',
    meal_type: '',
    meal_status: '',
  };
};

const openOverrideModal = (member = null) => {
  resetOverrideState();
  if (member) {
    overrideForm.value.user_id = String(member.user_id);
    overrideForm.value.meal_status = member.meal_status ? String(member.meal_status) : '1';
    overrideForm.value.notes = member.notes || '';
  }
  showOverrideModal.value = true;
};

const openOverrideFromRow = (row) => {
  resetOverrideState();
  overrideForm.value.user_id = String(row.user_id);
  overrideForm.value.poll_date = row.poll_date;
  overrideForm.value.meal_type = String(row.meal_type);
  overrideForm.value.meal_status = String(row.meal_status);
  overrideForm.value.notes = row.notes || '';
  showOverrideModal.value = true;
};

const closeOverrideModal = () => {
  showOverrideModal.value = false;
  resetOverrideState();
};

const submitOverride = async () => {
  overrideErrors.value = {
    user_id: '',
    poll_date: '',
    meal_type: '',
    meal_status: '',
  };

  let hasError = false;
  if (!overrideForm.value.user_id) {
    overrideErrors.value.user_id = 'Please select a flat member.';
    hasError = true;
  }
  if (!overrideForm.value.poll_date) {
    overrideErrors.value.poll_date = 'Please select a poll date.';
    hasError = true;
  }
  if (!overrideForm.value.meal_type) {
    overrideErrors.value.meal_type = 'Please select a meal slot.';
    hasError = true;
  }
  if (!overrideForm.value.meal_status) {
    overrideErrors.value.meal_status = 'Please select a meal status.';
    hasError = true;
  }
  if (hasError) return;

  savingOverride.value = true;
  try {
    const response = await apiClient.post('/meal-polls/override', {
      user_id: Number(overrideForm.value.user_id),
      poll_date: overrideForm.value.poll_date,
      meal_type: Number(overrideForm.value.meal_type),
      meal_status: Number(overrideForm.value.meal_status),
      notes: overrideForm.value.notes.trim(),
    });

    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Meal status updated.');
      closeOverrideModal();
      await fetchMealPolls(pagination.value.current_page);
    }
  } catch (err) {
    const apiErrors = err.response?.data?.errors;
    if (apiErrors) {
      if (apiErrors.user_id) overrideErrors.value.user_id = apiErrors.user_id[0];
      if (apiErrors.poll_date) overrideErrors.value.poll_date = apiErrors.poll_date[0];
      if (apiErrors.meal_type) overrideErrors.value.meal_type = apiErrors.meal_type[0];
      if (apiErrors.meal_status) overrideErrors.value.meal_status = apiErrors.meal_status[0];
    }
    toastStore.error(err.response?.data?.message || 'Unable to override meal vote.');
  } finally {
    savingOverride.value = false;
  }
};

const openLockModal = () => {
  showLockModal.value = true;
};

const closeLockModal = () => {
  showLockModal.value = false;
};

const confirmLockSlot = async () => {
  lockingSlot.value = true;
  try {
    const response = await apiClient.post('/meal-polls/lock', {
      poll_date: selectedDate.value,
      meal_type: activeMealType.value,
    });
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Poll locked successfully.');
      closeLockModal();
      await fetchMealPolls(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to lock poll.');
  } finally {
    lockingSlot.value = false;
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
    const response = await apiClient.post(`/meal-polls/delete/${deleteTarget.value.id}`);
    if (response.data?.status === 'success') {
      toastStore.success(response.data.message || 'Meal poll entry deleted.');
      closeDeleteModal();
      await fetchMealPolls(pagination.value.current_page);
    }
  } catch (err) {
    toastStore.error(err.response?.data?.message || 'Unable to delete entry.');
  } finally {
    deleting.value = false;
  }
};

const switchTab = (tab) => {
  activeTab.value = tab;
  if (tab === 'lunch') activeMealType.value = 1;
  if (tab === 'dinner') activeMealType.value = 2;
};

const pickDefaultMealSlot = () => {
  if (route.query.tab === 'tiffin') {
    activeTab.value = 'tiffin';
    tiffinQueryDate.value = typeof route.query.date === 'string' ? route.query.date : '';
    return;
  }

  const istHour = Number(
    new Intl.DateTimeFormat('en-GB', {
      timeZone: 'Asia/Kolkata',
      hour: '2-digit',
      hour12: false,
    }).format(new Date())
  );
  activeMealType.value = istHour >= 10 && istHour < 22 ? 2 : 1;
  activeTab.value = activeMealType.value === 1 ? 'lunch' : 'dinner';
};

watch(() => [route.query.tab, route.query.date], ([tab, date]) => {
  if (tab === 'tiffin') {
    activeTab.value = 'tiffin';
    if (typeof date === 'string' && date) {
      tiffinQueryDate.value = date;
    }
  }
});

onMounted(() => {
  pickDefaultMealSlot();
  fetchMealPolls(1);
  countdownTimer = setInterval(() => {
    nowTick.value = Date.now();
  }, 1000);
});

onUnmounted(() => {
  clearInterval(countdownTimer);
  clearTimeout(searchDebounceTimer);
});
</script>
