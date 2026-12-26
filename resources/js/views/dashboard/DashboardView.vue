<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">
            Welcome, {{ authStore.userName }}
          </p>
          <h1 class="text-[30px] sm:text-[34px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Dashboard
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            <span class="font-semibold text-slate-700">
              {{ activePool ? `${activePool.month_name} ${activePool.target_year}` : currentMonthYear }}
            </span>
            <span v-if="activePool" class="text-sky-600 font-semibold"> ({{ activePool.pool_code }})</span>
          </p>
        </div>

        <button
          @click="shareOnWhatsApp"
          class="self-start sm:self-auto px-3.5 py-2.5 rounded-2xl bg-[#DCFCE7] hover:bg-[#BBF7D0] border border-emerald-200/80 text-[#065F46] text-xs font-bold flex items-center gap-1.5 transition cursor-pointer"
        >
          <Share2 class="w-3.5 h-3.5" />
          <span>Share Monthly Summary</span>
        </button>
      </div>

      <div v-if="loading" class="py-16 flex flex-col items-center justify-center text-slate-500 fk-card">
        <Loader2 class="w-8 h-8 animate-spin text-sky-500 mb-2.5" />
        <span class="text-xs font-semibold">Please wait...</span>
      </div>

      <template v-else>
        <div
          v-if="hasAlerts"
          class="fk-card p-3.5 sm:p-4 border-amber-200/80 bg-amber-50/70 space-y-2.5"
        >
          <div class="flex flex-wrap items-center gap-2">
            <router-link
              v-if="alertsStrip.grocery.shopping_list_count > 0"
              to="/grocery"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-amber-200 text-amber-800 text-xs font-bold hover:border-amber-300 transition"
            >
              <ShoppingBasket class="w-3.5 h-3.5 text-amber-600" />
              <span>{{ alertsStrip.grocery.shopping_list_count }} Grocery item(s) low/out</span>
              <span v-if="alertsStrip.grocery.out_of_stock_count > 0" class="text-rose-600">
                ({{ alertsStrip.grocery.out_of_stock_count }} out)
              </span>
            </router-link>

            <router-link
              v-if="alertsStrip.fixed_bills.pending_count > 0"
              to="/fixed-bills"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-rose-200 text-rose-700 text-xs font-bold hover:border-rose-300 transition"
            >
              <Receipt class="w-3.5 h-3.5 text-rose-600" />
              <span>{{ alertsStrip.fixed_bills.pending_count }} Fixed bill(s) due • {{ formatRupee(alertsStrip.fixed_bills.total_due) }}</span>
            </router-link>

            <router-link
              v-if="alertsStrip.pending_leaves_count > 0"
              to="/leave"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-sky-200 text-sky-700 text-xs font-bold hover:border-sky-300 transition"
            >
              <CalendarOff class="w-3.5 h-3.5 text-sky-600" />
              <span>{{ alertsStrip.pending_leaves_count }} Leave request(s) pending</span>
            </router-link>

            <router-link
              v-if="alertsStrip.pending_room_rules_count > 0"
              to="/room-rules"
              class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white border border-emerald-200 text-emerald-700 text-xs font-bold hover:border-emerald-300 transition"
            >
              <ScrollText class="w-3.5 h-3.5 text-emerald-600" />
              <span>{{ alertsStrip.pending_room_rules_count }} Rule suggestion(s) pending</span>
            </router-link>
          </div>

          <div
            v-if="alertsStrip.grocery.items.length > 0"
            class="flex flex-wrap items-center gap-1.5"
          >
            <span
              v-for="item in alertsStrip.grocery.items"
              :key="item.id"
              class="px-2 py-0.5 rounded-full text-[11px] font-semibold"
              :class="item.stock_status === 3 ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800'"
            >
              {{ item.item_name }}
            </span>
          </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
          <div class="fk-card fk-card-hover p-4 sm:p-5">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <WalletCards class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
              <span class="truncate">Available Pool</span>
            </div>
            <div class="mt-2.5">
              <span
                class="text-[22px] sm:text-[26px] font-extrabold tabular-nums tracking-tight block leading-tight"
                :class="activePool && activePool.available_balance < 0 ? 'text-rose-600' : 'text-slate-900'"
              >
                {{ activePool ? formatRupee(activePool.available_balance) : '-' }}
              </span>
              <div v-if="activePool" class="mt-2 space-y-1">
                <div class="w-full h-1.5 rounded-full bg-[#ECF1F4] overflow-hidden">
                  <div
                    class="h-full rounded-full transition-all duration-500"
                    :class="activePool.burn_rate_percentage >= 85 ? 'bg-rose-500' : (activePool.burn_rate_percentage >= 60 ? 'bg-amber-500' : 'bg-gradient-to-r from-[#4ADE80] to-[#16A34A]')"
                    :style="{ width: activePool.burn_rate_percentage + '%' }"
                  ></div>
                </div>
                <span class="block text-[11px] font-medium text-slate-500 truncate">
                  {{ activePool.burn_rate_percentage }}% burned of {{ formatRupee(activePool.total_inflow) }}
                </span>
              </div>
              <span v-else class="block text-[11px] font-medium text-slate-400 mt-1.5">-</span>
            </div>
          </div>

          <router-link to="/pool" class="fk-card fk-card-hover p-4 sm:p-5 block">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <PieChart class="w-3.5 h-3.5 text-sky-500 shrink-0" />
              <span class="truncate">My Pool Status</span>
            </div>
            <div class="mt-2.5">
              <template v-if="myContribution">
                <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                  {{ myContribution.pending_amount > 0 ? formatRupee(myContribution.pending_amount) : 'Paid' }}
                </span>
                <span
                  class="block text-[11px] font-semibold mt-1.5 truncate"
                  :class="myContribution.payment_status === 1 ? 'text-emerald-600' : (myContribution.payment_status === 3 ? 'text-amber-600' : 'text-rose-600')"
                >
                  {{ myContribution.status_label }} • {{ formatRupee(myContribution.paid_amount) }} / {{ formatRupee(myContribution.expected_amount) }}
                </span>
              </template>
              <template v-else>
                <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 block leading-tight">-</span>
                <span class="block text-[11px] font-medium text-slate-400 mt-1.5 truncate">-</span>
              </template>
            </div>
          </router-link>

          <router-link to="/expenses" class="fk-card fk-card-hover p-4 sm:p-5 block">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <IndianRupee class="w-3.5 h-3.5 text-rose-500 shrink-0" />
              <span class="truncate">Month Expenses</span>
            </div>
            <div class="mt-2.5">
              <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                {{ formatRupee(monthExpenses.total_amount) }}
              </span>
              <span class="block text-[11px] font-medium text-slate-500 mt-1.5 truncate">
                {{ monthExpenses.expense_count }} bill(s) • {{ formatRupee(monthExpenses.personal_spend) }} personal
              </span>
            </div>
          </router-link>

          <router-link to="/leave" class="fk-card fk-card-hover p-4 sm:p-5 block">
            <div class="flex items-center gap-1.5 text-slate-500 text-xs font-semibold">
              <Users class="w-3.5 h-3.5 text-sky-600 shrink-0" />
              <span class="truncate">Occupancy Today</span>
            </div>
            <div class="mt-2.5 flex items-end justify-between gap-2">
              <div class="min-w-0">
                <span class="text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
                  {{ occupancy.present_today }} / {{ occupancy.total_members }}
                </span>
                <span class="block text-[11px] font-medium mt-1.5 truncate" :class="occupancy.away_today > 0 ? 'text-amber-600' : 'text-emerald-600'">
                  <template v-if="occupancy.away_today > 0">
                    {{ occupancy.away_today }} away ({{ awayNamesSummary }})
                  </template>
                  <template v-else>
                    All present
                  </template>
                </span>
              </div>
              <div v-if="membersPreview.length" class="hidden sm:flex -space-x-2 shrink-0">
                <img
                  v-for="member in membersPreview.slice(0, 3)"
                  :key="member.id"
                  :src="member.avatar_url"
                  :alt="member.name"
                  :title="member.name"
                  class="w-7 h-7 rounded-full border-2 border-white object-cover shadow-xs"
                />
              </div>
            </div>
          </router-link>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-5">
          <div class="fk-card p-5 space-y-4">
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="flex items-center gap-2">
                  <UtensilsCrossed class="w-4 h-4 text-sky-500" />
                  <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight">Live Meal Poll</h2>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                  Lock at {{ activeMealSlot.cutoff_label }} IST •
                  <span :class="activeMealSlot.lock_status === 2 ? 'text-rose-600 font-semibold' : 'text-emerald-600 font-semibold'">
                    {{ activeMealSlot.lock_status_label }}
                  </span>
                </p>
              </div>

              <select
                v-model.number="selectedMealType"
                aria-label="Select meal slot"
                class="w-28 px-3 py-1.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition shrink-0"
              >
                <option :value="1">Lunch</option>
                <option :value="2">Dinner</option>
              </select>
            </div>

            <div class="grid grid-cols-3 gap-2">
              <div class="p-3 rounded-2xl bg-[#DCFCE7]/75 border border-emerald-200/80 text-center">
                <span class="block text-xl font-extrabold text-[#065F46] tabular-nums">{{ activeMealSlot.counts.eating }}</span>
                <span class="text-[11px] font-semibold text-[#15803D]">Eating</span>
              </div>
              <div class="p-3 rounded-2xl bg-slate-50 border border-slate-200/80 text-center">
                <span class="block text-xl font-extrabold text-slate-700 tabular-nums">{{ activeMealSlot.counts.out }}</span>
                <span class="text-[11px] font-semibold text-slate-500">Out</span>
              </div>
              <div class="p-3 rounded-2xl bg-amber-50 border border-amber-200/80 text-center">
                <span class="block text-xl font-extrabold text-amber-700 tabular-nums">{{ activeMealSlot.counts.fasting }}</span>
                <span class="text-[11px] font-semibold text-amber-600">Fasting</span>
              </div>
            </div>

            <p v-if="activeMealSlot.eating_names.length > 0" class="text-xs text-slate-600 leading-relaxed">
              <span class="font-semibold text-slate-800">Eating:</span>
              {{ activeMealSlot.eating_names.join(', ') }}
            </p>

            <div v-if="myStatus.permissions.can_vote_meal" class="space-y-2">
              <div v-if="myStatus.is_away_today" class="px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
                You are on Leave Mode today (auto-excluded from meals).
              </div>
              <div v-else class="grid grid-cols-3 gap-2">
                <button
                  v-for="option in mealOptions"
                  :key="option.value"
                  :disabled="votingMeal || activeMealSlot.lock_status === 2"
                  @click="submitQuickMealVote(option.value)"
                  class="py-2.5 px-2 rounded-xl text-xs font-bold border transition flex items-center justify-center gap-1 cursor-pointer disabled:opacity-55 disabled:cursor-not-allowed"
                  :class="activeMealSlot.my_vote?.meal_status === option.value
                    ? option.activeClass
                    : 'bg-white border-slate-200 text-slate-700 hover:border-sky-300'"
                >
                  <Loader2 v-if="votingMeal && votingMealStatus === option.value" class="w-3.5 h-3.5 animate-spin" />
                  <span>{{ votingMeal && votingMealStatus === option.value ? 'Please wait...' : option.label }}</span>
                </button>
              </div>
            </div>

            <router-link
              to="/meal-poll"
              class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs hover:text-sky-600 transition"
            >
              <span class="text-slate-600 truncate">
                <strong class="text-slate-800">Tomorrow's Tiffin:</strong>
                <template v-if="tiffin.has_plan">
                  {{ tiffin.menu_name }} ({{ tiffin.needed_count }} needed)
                  <span v-if="tiffin.soak_required && tiffin.soak_status === 2" class="text-amber-600 font-semibold">
                    • Soak pending: {{ tiffin.soak_item_name || '-' }}
                  </span>
                </template>
                <template v-else>
                  -
                </template>
              </span>
              <span class="font-bold text-sky-600 shrink-0">Open →</span>
            </router-link>
          </div>

          <div class="fk-card p-5 space-y-4 flex flex-col">
            <div class="flex items-start justify-between gap-3">
              <div>
                <div class="flex items-center gap-2">
                  <ClipboardCheck class="w-4 h-4 text-emerald-600" />
                  <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight">My Duty Today</h2>
                </div>
                <p class="text-xs text-slate-500 mt-0.5">
                  {{ choreCountdownLabel }}
                </p>
              </div>

              <router-link
                v-if="choresToday.open_swaps_count > 0"
                to="/chores"
                class="px-2.5 py-1 rounded-full bg-sky-100 text-sky-700 text-[11px] font-bold shrink-0"
              >
                {{ choresToday.open_swaps_count }} Swap(s)
              </router-link>
            </div>

            <div v-if="choresToday.my_duties.length > 0" class="space-y-2.5 flex-1">
              <div
                v-for="duty in choresToday.my_duties"
                :key="duty.id"
                class="p-3.5 rounded-2xl border border-[#E6ECF0] bg-[#F8FAFC] flex items-center justify-between gap-3"
              >
                <div class="min-w-0">
                  <p class="text-sm font-bold text-slate-900 truncate">
                    {{ duty.chore_icon }} {{ duty.chore_name }}
                  </p>
                  <span
                    class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full mt-1"
                    :class="dutyStatusBadgeClass(duty.duty_status)"
                  >
                    {{ duty.duty_status_label }}
                  </span>
                </div>

                <button
                  v-if="duty.duty_status === 1 && myStatus.permissions.can_complete_chore"
                  @click="openDoneModal(duty)"
                  class="shrink-0 px-3 py-2 rounded-xl fk-btn-blue text-xs font-bold cursor-pointer"
                >
                  Mark Done
                </button>
              </div>
            </div>

            <div v-else class="flex-1 flex flex-col justify-center p-4 rounded-2xl bg-[#F8FAFC] border border-dashed border-slate-200 text-center">
              <p class="text-sm font-bold text-slate-800">
                {{ choresToday.today_logs_count > 0 ? 'No duty assigned to you today' : '-' }}
              </p>
              <p class="text-xs text-slate-500 mt-1">
                Today: {{ choresToday.completed_today }} Done • {{ choresToday.pending_today }} Pending
                <template v-if="choresToday.fined_today > 0"> • {{ choresToday.fined_today }} Fined</template>
              </p>
            </div>

            <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
              <span class="text-slate-600">
                My unpaid fines:
                <strong :class="myStatus.unpaid_fines_amount > 0 ? 'text-rose-600' : 'text-emerald-600'">
                  {{ formatRupee(myStatus.unpaid_fines_amount) }}
                </strong>
              </span>
              <router-link to="/chores" class="font-bold text-sky-600 hover:text-sky-700 shrink-0">
                View Board →
              </router-link>
            </div>
          </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
          <div class="lg:col-span-2">
            <div class="fk-card overflow-hidden">
              <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                  <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight mr-1">Recent Activity</h2>

                  <select
                    v-model="activityTypeFilter"
                    @change="fetchDashboard(true, 1)"
                    aria-label="Filter by activity type"
                    class="w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                  >
                    <option value="all">All Types</option>
                    <option value="expense">Expenses</option>
                    <option value="pool_payment">Pool Payments</option>
                  </select>

                  <select
                    v-model.number="activityPerPage"
                    @change="fetchDashboard(true, 1)"
                    aria-label="Rows per page"
                    class="w-24 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                  >
                    <option :value="6">6 / page</option>
                    <option :value="10">10 / page</option>
                    <option :value="20">20 / page</option>
                  </select>
                </div>

                <div class="relative w-full sm:w-56 sm:ml-auto">
                  <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                  <input
                    v-model="activitySearchQuery"
                    @input="handleActivitySearch"
                    type="text"
                    placeholder="Search..."
                    class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                  />
                </div>
              </div>

              <div v-if="activityLoading" class="py-10 px-4 text-center text-xs font-semibold text-slate-500 flex items-center justify-center gap-2">
                <Loader2 class="w-4 h-4 animate-spin text-sky-600" />
                <span>Please wait...</span>
              </div>

              <div v-else-if="recentActivity.length === 0" class="p-10 text-center">
                <p class="text-sm font-bold text-slate-800">No activity found</p>
                <p class="text-xs text-slate-500 mt-1">-</p>
              </div>

              <div v-else class="divide-y divide-[#EEF2F5]">
                <router-link
                  v-for="entry in recentActivity"
                  :key="entry.key"
                  :to="entry.route"
                  class="p-3.5 sm:px-5 sm:py-3.5 flex items-center justify-between gap-3 hover:bg-[#F8FAFC] transition"
                >
                  <div class="flex items-center gap-3 min-w-0">
                    <div
                      class="w-10 h-10 rounded-[14px] flex items-center justify-center shrink-0"
                      :class="entry.type === 'expense' ? 'bg-rose-50 text-rose-600' : 'bg-[#DCFCE7] text-[#15803D]'"
                    >
                      <IndianRupee v-if="entry.type === 'expense'" class="w-4 h-4" />
                      <WalletCards v-else class="w-4 h-4" />
                    </div>
                    <div class="min-w-0">
                      <h3 class="text-[14px] font-bold text-slate-900 truncate leading-snug">
                        {{ entry.title }}
                      </h3>
                      <p class="text-[11px] text-slate-500 truncate mt-0.5">
                        {{ entry.subtitle }} • {{ formatDate(entry.date) }}
                      </p>
                    </div>
                  </div>

                  <div class="text-right shrink-0">
                    <span class="text-[15px] font-extrabold text-slate-900 tabular-nums block leading-tight">
                      {{ formatRupee(entry.amount) }}
                    </span>
                    <span
                      class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full mt-1"
                      :class="entry.badge_tone === 'ok'
                        ? 'bg-[#DCFCE7] text-[#15803D]'
                        : (entry.badge_tone === 'warn' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')"
                    >
                      {{ entry.badge_label }}
                    </span>
                  </div>
                </router-link>
              </div>

              <div
                v-if="!activityLoading && activityPagination.total > 0"
                class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] bg-[#F8FAFC] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs"
              >
                <p class="text-slate-500 font-medium">
                  Showing <span class="font-bold text-slate-800">{{ activityPagination.from }}</span> to
                  <span class="font-bold text-slate-800">{{ activityPagination.to }}</span> of
                  <span class="font-bold text-slate-800">{{ activityPagination.total }}</span> results
                </p>

                <div class="flex items-center gap-1.5">
                  <button
                    type="button"
                    :disabled="activityPagination.current_page <= 1"
                    @click="fetchDashboard(true, activityPagination.current_page - 1)"
                    class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 font-bold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                  >
                    Prev
                  </button>

                  <button
                    v-for="pageNumber in visibleActivityPages"
                    :key="pageNumber"
                    type="button"
                    @click="fetchDashboard(true, pageNumber)"
                    class="w-8 h-8 rounded-xl font-bold text-xs transition cursor-pointer"
                    :class="pageNumber === activityPagination.current_page
                      ? 'fk-btn-blue'
                      : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50'"
                  >
                    {{ pageNumber }}
                  </button>

                  <button
                    type="button"
                    :disabled="activityPagination.current_page >= activityPagination.last_page"
                    @click="fetchDashboard(true, activityPagination.current_page + 1)"
                    class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 font-bold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                  >
                    Next
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="space-y-4">
            <div class="fk-card p-5 space-y-4">
              <div class="flex items-start justify-between gap-2">
                <div>
                  <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight">Pool Collection</h2>
                  <p class="text-xs text-slate-500 mt-0.5">Member deposits & cash drawer</p>
                </div>
                <span
                  v-if="activePool"
                  class="px-2.5 py-1 rounded-full bg-[#DCFCE7] text-[#15803D] text-[11px] font-extrabold tabular-nums"
                >
                  {{ activePool.percentage }}%
                </span>
              </div>

              <div v-if="activePool" class="space-y-3.5">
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
                  <div class="p-2.5 rounded-2xl bg-[#DCFCE7]/75 border border-emerald-200/80 text-center">
                    <span class="block text-lg font-extrabold text-[#065F46] tabular-nums">{{ activePool.paid_count }}</span>
                    <span class="text-[11px] font-semibold text-[#15803D]">Paid</span>
                  </div>
                  <div class="p-2.5 rounded-2xl bg-amber-50 border border-amber-200/80 text-center">
                    <span class="block text-lg font-extrabold text-amber-700 tabular-nums">{{ activePool.partial_count }}</span>
                    <span class="text-[11px] font-semibold text-amber-600">Partial</span>
                  </div>
                  <div class="p-2.5 rounded-2xl bg-rose-50 border border-rose-200/80 text-center">
                    <span class="block text-lg font-extrabold text-rose-700 tabular-nums">{{ activePool.pending_count }}</span>
                    <span class="text-[11px] font-semibold text-rose-600">Pending</span>
                  </div>
                </div>

                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                  <span class="text-slate-600">Cash drawer open</span>
                  <span class="font-bold text-slate-900 tabular-nums">
                    {{ formatRupee(cashDrawer.pending_with_members) }}
                    <span class="text-slate-400 font-medium">({{ cashDrawer.open_advances_count }})</span>
                  </span>
                </div>
              </div>
              <div v-else class="text-xs text-slate-500 py-4 text-center">
                No active monthly pool cycle.
              </div>
            </div>

            <div class="fk-card p-5 space-y-3">
              <h2 class="text-[14px] font-extrabold text-slate-900 tracking-tight">Quick Actions</h2>
              <div class="grid grid-cols-2 gap-2">
                <router-link
                  to="/expenses"
                  class="px-3 py-2.5 rounded-xl bg-[#F8FAFC] hover:bg-sky-50 border border-[#E6ECF0] hover:border-sky-200 text-xs font-bold text-slate-700 text-center transition"
                >
                  Daily Kharch
                </router-link>
                <router-link
                  to="/cash-advance"
                  class="px-3 py-2.5 rounded-xl bg-[#F8FAFC] hover:bg-sky-50 border border-[#E6ECF0] hover:border-sky-200 text-xs font-bold text-slate-700 text-center transition"
                >
                  Cash Drawer
                </router-link>
                <router-link
                  to="/fixed-bills"
                  class="px-3 py-2.5 rounded-xl bg-[#F8FAFC] hover:bg-sky-50 border border-[#E6ECF0] hover:border-sky-200 text-xs font-bold text-slate-700 text-center transition"
                >
                  Fixed Bills
                </router-link>
                <router-link
                  to="/room-rules"
                  class="px-3 py-2.5 rounded-xl bg-[#F8FAFC] hover:bg-sky-50 border border-[#E6ECF0] hover:border-sky-200 text-xs font-bold text-slate-700 text-center transition"
                >
                  Room Rules
                </router-link>
              </div>
            </div>
          </div>
        </div>
      </template>
    </div>

    <div
      v-if="doneModal.open"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-center justify-center p-4"
      @click.self="closeDoneModal"
    >
      <div class="w-full max-w-md bg-white rounded-3xl shadow-2xl border border-[#E6ECF0] p-6 space-y-4">
        <div class="flex items-start justify-between gap-3">
          <div>
            <h3 class="text-lg font-extrabold text-slate-900">Complete Duty</h3>
            <p class="text-xs text-slate-500 mt-0.5">
              {{ doneModal.duty?.chore_icon }} {{ doneModal.duty?.chore_name }}
            </p>
          </div>
          <button
            type="button"
            @click="closeDoneModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitMarkDone" class="space-y-3.5">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Proof Photo / File</label>
            <input
              ref="proofInputRef"
              type="file"
              accept=".jpg,.jpeg,.png,.gif,.pdf"
              @change="onProofFileChange"
              class="w-full fk-input px-3 py-2 text-xs"
            />
            <p class="text-[11px] text-slate-400 mt-1">Allowed: JPG, PNG, GIF, PDF (max 5 MB).</p>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes</label>
            <textarea
              v-model="doneModal.notes"
              rows="2"
              maxlength="255"
              class="w-full fk-input px-3 py-2 text-xs resize-none"
            ></textarea>
          </div>

          <p v-if="doneModal.error" class="text-xs font-semibold text-rose-600">
            {{ doneModal.error }}
          </p>

          <div class="flex items-center justify-end gap-2 pt-1">
            <button
              type="button"
              @click="closeDoneModal"
              class="px-4 py-2 rounded-xl bg-[#F5F7F8] hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="doneModal.submitting"
              class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="doneModal.submitting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ doneModal.submitting ? 'Please wait...' : 'Submit Done' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import apiClient from '@/api/axios';
import { formatRupee, formatDate } from '@/utils/format';
import {
  Users,
  WalletCards,
  PieChart,
  Loader2,
  Share2,
  X,
  IndianRupee,
  UtensilsCrossed,
  ClipboardCheck,
  ShoppingBasket,
  Receipt,
  CalendarOff,
  ScrollText,
  Search,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const loading = ref(true);
const activityLoading = ref(false);
const activePool = ref(null);
const membersPreview = ref([]);
const recentActivity = ref([]);
const whatsappSummaryText = ref('');

const activityTypeFilter = ref('all');
const activitySearchQuery = ref('');
const activityPerPage = ref(6);
const activityPagination = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 6,
  total: 0,
  from: 0,
  to: 0,
});
let searchDebounceTimer = null;

const monthExpenses = ref({
  target_month: 1,
  target_year: new Date().getFullYear(),
  expense_count: 0,
  total_amount: 0,
  pool_spend: 0,
  personal_spend: 0,
  advance_spend: 0,
});

const cashDrawer = ref({
  open_advances_count: 0,
  pending_with_members: 0,
  total_reimbursement_due: 0,
});

const myStatus = ref({
  pool_contribution: null,
  pending_advance_return: 0,
  reimbursement_due: 0,
  unpaid_fines_count: 0,
  unpaid_fines_amount: 0,
  is_away_today: false,
  permissions: {
    can_vote_meal: false,
    can_complete_chore: false,
    can_add_expense: false,
    can_view_grocery: false,
  },
});

const emptySlot = (mealType, label) => ({
  meal_type: mealType,
  meal_type_label: label,
  cutoff_label: mealType === 1 ? '10:00 AM' : '06:00 PM',
  cutoff_at_iso: '',
  lock_status: 1,
  lock_status_label: 'Open',
  counts: { total_members: 0, eating: 0, out: 0, fasting: 0, pending: 0 },
  my_vote: null,
  eating_names: [],
});

const mealAndTiffin = ref({
  active_meal_type: 1,
  lunch: emptySlot(1, 'Lunch'),
  dinner: emptySlot(2, 'Dinner'),
  tiffin: {
    plan_date: '',
    has_plan: false,
    menu_name: '-',
    ready_by_time: '-',
    needed_count: 0,
    skip_count: 0,
    soak_required: false,
    soak_item_name: '-',
    soak_status: 1,
    soak_status_label: '-',
  },
});

const choresToday = ref({
  duty_date: '',
  cutoff_iso: '',
  is_past_cutoff: false,
  today_logs_count: 0,
  pending_today: 0,
  completed_today: 0,
  fined_today: 0,
  open_swaps_count: 0,
  my_duties: [],
});

const occupancy = ref({
  total_members: 0,
  present_today: 0,
  away_today: 0,
  upcoming_count: 0,
  away_members: [],
});

const alertsStrip = ref({
  grocery: {
    running_low_count: 0,
    out_of_stock_count: 0,
    shopping_list_count: 0,
    urgent_count: 0,
    estimated_shopping_cost: 0,
    items: [],
  },
  fixed_bills: {
    total_bills: 0,
    total_due: 0,
    pending_count: 0,
    draft_count: 0,
  },
  pending_leaves_count: 0,
  pending_room_rules_count: 0,
  accepted_room_rules: 0,
});

const todayDate = ref('');
const selectedMealType = ref(1);
const votingMeal = ref(false);
const votingMealStatus = ref(0);
const proofInputRef = ref(null);
const nowTick = ref(Date.now());
let tickTimer = null;

const doneModal = reactive({
  open: false,
  duty: null,
  file: null,
  notes: '',
  error: '',
  submitting: false,
});

const currentMonthYear = new Date().toLocaleString('en-US', { month: 'long', year: 'numeric' });

const mealOptions = [
  { value: 1, label: 'Eating', activeClass: 'bg-[#DCFCE7] border-emerald-400 text-[#065F46]' },
  { value: 2, label: 'Out', activeClass: 'bg-slate-200 border-slate-400 text-slate-900' },
  { value: 3, label: 'Fasting', activeClass: 'bg-amber-100 border-amber-400 text-amber-800' },
];

const myContribution = computed(() => myStatus.value.pool_contribution);
const tiffin = computed(() => mealAndTiffin.value.tiffin);
const activeMealSlot = computed(() => (
  selectedMealType.value === 1 ? mealAndTiffin.value.lunch : mealAndTiffin.value.dinner
));

const hasAlerts = computed(() => (
  alertsStrip.value.grocery.shopping_list_count > 0 ||
  alertsStrip.value.fixed_bills.pending_count > 0 ||
  alertsStrip.value.pending_leaves_count > 0 ||
  alertsStrip.value.pending_room_rules_count > 0
));

const awayNamesSummary = computed(() => (
  occupancy.value.away_members.map((member) => member.name).join(', ') || '-'
));

const choreCountdownLabel = computed(() => {
  if (!choresToday.value.cutoff_iso) return 'Daily cutoff 11:00 PM IST';
  const differenceMs = new Date(choresToday.value.cutoff_iso).getTime() - nowTick.value;
  if (differenceMs <= 0) return 'Past 11:00 PM IST cutoff';
  const hours = Math.floor(differenceMs / 3600000);
  const minutes = Math.floor((differenceMs % 3600000) / 60000);
  return `${hours}h ${minutes}m left before 11:00 PM IST`;
});

const visibleActivityPages = computed(() => {
  const totalPages = activityPagination.last_page;
  const current = activityPagination.current_page;
  const start = Math.max(1, current - 2);
  const end = Math.min(totalPages, start + 4);
  const pages = [];
  for (let pageNumber = start; pageNumber <= end; pageNumber++) {
    pages.push(pageNumber);
  }
  return pages;
});

const dutyStatusBadgeClass = (status) => {
  if (status === 2) return 'bg-[#DCFCE7] text-[#15803D]';
  if (status === 3) return 'bg-sky-100 text-sky-700';
  if (status === 4) return 'bg-rose-100 text-rose-700';
  return 'bg-amber-100 text-amber-700';
};

const fetchDashboard = async (silent = false, targetPage = activityPagination.current_page) => {
  if (!silent) {
    loading.value = true;
  } else {
    activityLoading.value = true;
  }

  try {
    const response = await apiClient.post('/dashboard', {
      activity_type: activityTypeFilter.value,
      search: activitySearchQuery.value.trim(),
      page: targetPage,
      per_page: activityPerPage.value,
    });

    if (response.data?.status === 'success') {
      const data = response.data.data;
      todayDate.value = data.today_date || '';
      activePool.value = data.active_pool;
      membersPreview.value = data.members_preview || [];
      monthExpenses.value = data.month_expenses || monthExpenses.value;
      cashDrawer.value = data.cash_drawer || cashDrawer.value;
      myStatus.value = data.my_status || myStatus.value;
      mealAndTiffin.value = data.meal_and_tiffin || mealAndTiffin.value;
      choresToday.value = data.chores_today || choresToday.value;
      occupancy.value = data.occupancy || occupancy.value;
      alertsStrip.value = data.alerts_strip || alertsStrip.value;
      recentActivity.value = data.recent_activity || [];
      Object.assign(activityPagination, data.activity_pagination || {});
      whatsappSummaryText.value = data.whatsapp_summary_text || '';
      if (!silent) {
        selectedMealType.value = mealAndTiffin.value.active_meal_type || 1;
      }
    }
  } catch (error) {
    toast.error(error.response?.data?.message || 'Failed to load dashboard.');
  } finally {
    loading.value = false;
    activityLoading.value = false;
  }
};

const handleActivitySearch = () => {
  if (searchDebounceTimer) window.clearTimeout(searchDebounceTimer);
  searchDebounceTimer = window.setTimeout(() => {
    fetchDashboard(true, 1);
  }, 300);
};

const submitQuickMealVote = async (mealStatus) => {
  if (votingMeal.value) return;
  votingMeal.value = true;
  votingMealStatus.value = mealStatus;
  try {
    const response = await apiClient.post('/meal-polls/vote', {
      poll_date: todayDate.value || undefined,
      meal_type: selectedMealType.value,
      meal_status: mealStatus,
    });
    toast.success(response.data?.message || 'Meal preference saved.');
    await fetchDashboard(true, activityPagination.current_page);
  } catch (error) {
    toast.error(error.response?.data?.message || 'Failed to save meal preference.');
  } finally {
    votingMeal.value = false;
    votingMealStatus.value = 0;
  }
};

const openDoneModal = (duty) => {
  doneModal.duty = duty;
  doneModal.file = null;
  doneModal.notes = '';
  doneModal.error = '';
  doneModal.open = true;
};

const closeDoneModal = () => {
  doneModal.open = false;
  doneModal.duty = null;
  doneModal.file = null;
  doneModal.notes = '';
  doneModal.error = '';
  doneModal.submitting = false;
  if (proofInputRef.value) proofInputRef.value.value = '';
};

const onProofFileChange = (event) => {
  const file = event.target.files?.[0];
  doneModal.error = '';
  if (!file) {
    doneModal.file = null;
    return;
  }
  const extension = file.name.split('.').pop()?.toLowerCase() || '';
  if (extension === 'webp' || !['jpg', 'jpeg', 'png', 'gif', 'pdf'].includes(extension)) {
    doneModal.error = 'Allowed file types: jpg, jpeg, png, gif, pdf.';
    event.target.value = '';
    doneModal.file = null;
    return;
  }
  doneModal.file = file;
};

const submitMarkDone = async () => {
  if (!doneModal.duty) return;
  doneModal.submitting = true;
  doneModal.error = '';
  try {
    const formData = new FormData();
    if (doneModal.file) formData.append('proof_image', doneModal.file);
    if (doneModal.notes.trim()) formData.append('notes', doneModal.notes.trim());

    const response = await apiClient.post(`/chores/logs/${doneModal.duty.id}/done`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    toast.success(response.data?.message || 'Duty marked as done.');
    closeDoneModal();
    await fetchDashboard(true, activityPagination.current_page);
  } catch (error) {
    doneModal.error = error.response?.data?.message || 'Failed to complete duty.';
  } finally {
    doneModal.submitting = false;
  }
};

const shareOnWhatsApp = () => {
  if (!whatsappSummaryText.value) return;
  window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(whatsappSummaryText.value)}`, '_blank');
};

onMounted(() => {
  fetchDashboard();
  tickTimer = window.setInterval(() => {
    nowTick.value = Date.now();
  }, 30000);
});

onUnmounted(() => {
  if (tickTimer) window.clearInterval(tickTimer);
  if (searchDebounceTimer) window.clearTimeout(searchDebounceTimer);
});
</script>
