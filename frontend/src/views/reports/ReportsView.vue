<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Financial Statements &amp; Ledger</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Reports
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Monthly financial summary, member balances, and PDF statement
          </p>
        </div>

        <div v-if="canViewReports" class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <button
            type="button"
            @click="copyWhatsappSummary"
            :disabled="!whatsappText"
            class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center gap-1.5 cursor-pointer shadow-xs disabled:opacity-50"
          >
            <Share2 class="w-4 h-4 text-emerald-600" />
            <span>{{ copiedSummary ? 'Copied' : 'Copy Summary' }}</span>
          </button>

          <button
            v-if="canExportPdf"
            type="button"
            @click="exportPdfStatement"
            :disabled="exportingPdf || loading"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="exportingPdf" class="w-4 h-4 animate-spin" />
            <FileDown v-else class="w-4 h-4" />
            <span>{{ exportingPdf ? 'Please wait...' : 'Export PDF' }}</span>
          </button>
        </div>
      </div>

      <div
        v-if="feedback.message"
        class="px-4 py-3 rounded-2xl border text-xs font-bold flex items-center justify-between gap-3"
        :class="feedback.type === 'error'
          ? 'bg-rose-50 border-rose-200 text-rose-700'
          : 'bg-emerald-50 border-emerald-200 text-emerald-700'"
      >
        <span>{{ feedback.message }}</span>
        <button
          type="button"
          @click="feedback.message = ''"
          class="text-current opacity-70 hover:opacity-100 cursor-pointer"
          aria-label="Close message"
        >
          <X class="w-4 h-4" />
        </button>
      </div>

      <div
        v-if="!canViewReports"
        class="fk-card p-8 text-center text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200"
      >
        You do not have permission to view financial reports.
      </div>

      <template v-else>
      <div class="fk-card p-4 sm:p-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
          <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Pool Cycle</label>
            <select
              v-model="filters.monthly_pool_id"
              @change="onPoolChange"
              class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="">Select by Month / Year</option>
              <option v-for="pool in filterOptions.pools" :key="pool.id" :value="String(pool.id)">
                {{ pool.label }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Month</label>
            <select
              v-model="filters.month"
              @change="onMonthYearChange"
              class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option v-for="monthOption in filterOptions.months" :key="monthOption.value" :value="String(monthOption.value)">
                {{ monthOption.label }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Year</label>
            <select
              v-model="filters.year"
              @change="onMonthYearChange"
              class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option v-for="yearOption in filterOptions.years" :key="yearOption" :value="String(yearOption)">
                {{ yearOption }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Category</label>
            <select
              v-model="filters.category_id"
              @change="fetchReports(1)"
              class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="">All Categories</option>
              <option v-for="category in filterOptions.categories" :key="category.id" :value="String(category.id)">
                {{ category.name }}
              </option>
            </select>
          </div>

          <div>
            <label class="block text-[11px] font-bold text-slate-500 mb-1">Member</label>
            <select
              v-model="filters.paid_by"
              @change="fetchReports(1)"
              class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="">All Members</option>
              <option v-for="member in filterOptions.members" :key="member.id" :value="String(member.id)">
                {{ member.name }}
              </option>
            </select>
          </div>
        </div>
      </div>

      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Closing Balance</span>
            <WalletCards class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
            {{ formatRupeeDecimals(summary.closing_balance) }}
          </span>
          <span class="block text-[11px] font-semibold text-[#047857] mt-1">
            Burn Rate: {{ summary.burn_rate_percentage }}%
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-500">
            <span class="truncate">Pool Inflow</span>
            <TrendingUp class="w-4 h-4 text-emerald-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums block leading-tight">
            {{ formatRupeeDecimals(summary.total_inflow) }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            Opening {{ formatRupee(summary.opening_balance) }} + Collected {{ formatRupee(summary.total_collected) }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-500">
            <span class="truncate">Net Pool Outflow</span>
            <TrendingDown class="w-4 h-4 text-sky-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[20px] sm:text-[24px] font-extrabold text-sky-700 tabular-nums block leading-tight">
            {{ formatRupeeDecimals(summary.total_pool_outflow) }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            Direct {{ formatRupee(summary.direct_pool_spend) }} + Advance {{ formatRupee(summary.net_advance_outflow) }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-xs font-semibold text-slate-500">
            <span class="truncate">Month Expenses</span>
            <Receipt class="w-4 h-4 text-rose-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums block leading-tight">
            {{ formatRupeeDecimals(summary.total_expenses) }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            {{ summary.expense_count }} entries • Personal {{ formatRupee(summary.expense_personal_spend) }}
          </span>
        </div>
      </div>

      <div class="fk-card overflow-hidden">
        <div class="px-4 sm:px-5 pt-4 border-b border-[#E6ECF0] flex flex-wrap items-center gap-2">
          <button
            v-for="tab in reportTabs"
            :key="tab.key"
            type="button"
            @click="activeTab = tab.key"
            class="px-3.5 py-2 rounded-t-xl text-xs font-bold transition cursor-pointer border-b-2 -mb-[1px]"
            :class="activeTab === tab.key
              ? 'border-sky-600 text-sky-700 bg-sky-50/70'
              : 'border-transparent text-slate-500 hover:text-slate-800 hover:bg-slate-50'"
          >
            {{ tab.label }}
          </button>
        </div>

        <div v-if="loading" class="p-10 text-center text-xs font-semibold text-slate-500 flex items-center justify-center gap-2">
          <Loader2 class="w-4 h-4 animate-spin text-sky-600" />
          <span>Please wait... Loading financial report</span>
        </div>

        <template v-else>
          <div v-if="activeTab === 'ledger'">
            <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
              <div class="flex flex-wrap items-center gap-2">
                <select
                  v-model="filters.entry_type"
                  @change="fetchReports(1)"
                  aria-label="Filter by entry type"
                  class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                >
                  <option value="all">All Entry Types</option>
                  <option value="expense">Expenses</option>
                  <option value="pool_payment">Pool Payments</option>
                  <option value="cash_advance">Cash Advances</option>
                  <option value="penalty">Penalties</option>
                </select>

                <select
                  v-model="filters.payment_source"
                  @change="fetchReports(1)"
                  aria-label="Filter by payment source"
                  class="w-full sm:w-44 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                >
                  <option value="">All Payment Sources</option>
                  <option value="1">Monthly Pool</option>
                  <option value="2">Personal Out-of-Pocket</option>
                  <option value="3">Cash Advance</option>
                </select>

                <select
                  v-model="filters.per_page"
                  @change="fetchReports(1)"
                  aria-label="Rows per page"
                  class="w-full sm:w-28 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                >
                  <option :value="10">10 / page</option>
                  <option :value="25">25 / page</option>
                  <option :value="50">50 / page</option>
                </select>
              </div>

              <div class="relative w-full sm:w-64 lg:ml-auto">
                <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input
                  v-model="filters.search"
                  @input="handleSearchInput"
                  type="text"
                  placeholder="Search..."
                  class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
                />
              </div>
            </div>

            <div v-if="ledger.length === 0" class="p-10 text-center text-xs font-medium text-slate-500">
              No ledger entries matched the selected filters.
            </div>

            <template v-else>
              <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left border-collapse">
                  <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th class="px-4 py-3 text-center w-14">#</th>
                      <th class="px-4 py-3">Date</th>
                      <th class="px-4 py-3">Code</th>
                      <th class="px-4 py-3 text-center">Type</th>
                      <th class="px-4 py-3">Title &amp; Category</th>
                      <th class="px-4 py-3">Member</th>
                      <th class="px-4 py-3">Source / Mode</th>
                      <th class="px-4 py-3 text-right">Amount</th>
                      <th class="px-4 py-3 text-center">Receipt</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[#E6ECF0] text-xs">
                    <tr v-for="(entry, index) in ledger" :key="entry.key" class="hover:bg-slate-50/70 transition">
                      <td class="px-4 py-3 text-center font-bold text-slate-500 tabular-nums">
                        {{ rowNumber(index) }}
                      </td>
                      <td class="px-4 py-3 font-medium text-slate-700 whitespace-nowrap">
                        {{ entry.date || '-' }}
                      </td>
                      <td class="px-4 py-3 font-bold text-slate-600 whitespace-nowrap">
                        {{ entry.code || '-' }}
                      </td>
                      <td class="px-4 py-3 text-center whitespace-nowrap">
                        <span class="px-2.5 py-1 rounded-full text-[10px] font-bold" :class="badgeClasses(entry.entry_type)">
                          {{ entry.entry_type_label }}
                        </span>
                      </td>
                      <td class="px-4 py-3">
                        <p class="font-bold text-slate-900">{{ entry.title || '-' }}</p>
                        <p class="text-[11px] text-slate-500">{{ entry.category_name || '-' }}</p>
                      </td>
                      <td class="px-4 py-3 font-semibold text-slate-700">
                        {{ entry.member_name || '-' }}
                      </td>
                      <td class="px-4 py-3">
                        <p class="font-medium text-slate-700">{{ entry.payment_source_label || '-' }}</p>
                        <p class="text-[11px] text-slate-500">{{ entry.payment_mode_label || '-' }}</p>
                      </td>
                      <td class="px-4 py-3 text-right font-extrabold text-slate-900 tabular-nums whitespace-nowrap">
                        {{ formatRupeeDecimals(entry.amount) }}
                      </td>
                      <td class="px-4 py-3 text-center whitespace-nowrap">
                        <a
                          v-if="entry.receipt_url"
                          :href="entry.receipt_url"
                          target="_blank"
                          rel="noopener"
                          class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 font-bold text-[11px] transition"
                        >
                          <ExternalLink class="w-3 h-3" />
                          <span>View</span>
                        </a>
                        <span v-else class="text-slate-400 font-bold">-</span>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div class="md:hidden divide-y divide-[#E6ECF0]">
                <div v-for="(entry, index) in ledger" :key="entry.key" class="p-4 space-y-2">
                  <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                      <span class="text-[10px] font-bold text-slate-400">#{{ rowNumber(index) }} • {{ entry.code || '-' }}</span>
                      <p class="text-sm font-bold text-slate-900 truncate">{{ entry.title || '-' }}</p>
                      <p class="text-[11px] text-slate-500">{{ entry.category_name || '-' }} • {{ entry.member_name || '-' }}</p>
                    </div>
                    <div class="text-right shrink-0">
                      <p class="text-sm font-extrabold text-slate-900 tabular-nums">{{ formatRupeeDecimals(entry.amount) }}</p>
                      <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold" :class="badgeClasses(entry.entry_type)">
                        {{ entry.entry_type_label }}
                      </span>
                    </div>
                  </div>
                  <div class="flex items-center justify-between text-[11px] text-slate-500">
                    <span>{{ entry.date || '-' }} • {{ entry.payment_source_label || '-' }}</span>
                    <a
                      v-if="entry.receipt_url"
                      :href="entry.receipt_url"
                      target="_blank"
                      rel="noopener"
                      class="font-bold text-sky-600"
                    >
                      View Receipt
                    </a>
                    <span v-else>-</span>
                  </div>
                </div>
              </div>

              <div class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] bg-[#F8FAFC] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs">
                <p class="font-medium text-slate-600">
                  Showing <strong class="text-slate-900">{{ pagination.from }}</strong> to
                  <strong class="text-slate-900">{{ pagination.to }}</strong> of
                  <strong class="text-slate-900">{{ pagination.total }}</strong> results
                </p>

                <div class="flex items-center gap-1.5 flex-wrap">
                  <button
                    type="button"
                    :disabled="pagination.current_page <= 1"
                    @click="fetchReports(pagination.current_page - 1)"
                    class="px-3 py-1.5 rounded-lg bg-white border border-[#E6ECF0] font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
                  >
                    Prev
                  </button>

                  <button
                    v-for="pageNumber in visiblePages"
                    :key="pageNumber"
                    type="button"
                    @click="fetchReports(pageNumber)"
                    class="min-w-[32px] px-2.5 py-1.5 rounded-lg border font-bold cursor-pointer"
                    :class="pageNumber === pagination.current_page
                      ? 'bg-sky-600 border-sky-600 text-white'
                      : 'bg-white border-[#E6ECF0] text-slate-700 hover:bg-slate-100'"
                  >
                    {{ pageNumber }}
                  </button>

                  <button
                    type="button"
                    :disabled="pagination.current_page >= pagination.last_page"
                    @click="fetchReports(pagination.current_page + 1)"
                    class="px-3 py-1.5 rounded-lg bg-white border border-[#E6ECF0] font-semibold text-slate-700 hover:bg-slate-100 disabled:opacity-40 cursor-pointer"
                  >
                    Next
                  </button>
                </div>
              </div>
            </template>
          </div>

          <div v-else-if="activeTab === 'categories'" class="p-4 sm:p-5 space-y-6">
            <div v-if="categories.length === 0" class="py-8 text-center text-xs font-medium text-slate-500">
              No categorized expenses recorded for this period.
            </div>

            <div v-else class="space-y-3">
              <div
                v-for="(category, index) in categories"
                :key="category.category_id"
                class="p-3.5 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0]"
              >
                <div class="flex items-center justify-between gap-2 text-xs">
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="text-[11px] font-bold text-slate-400 w-5 text-center">{{ index + 1 }}</span>
                    <span class="font-bold text-slate-900 truncate">{{ category.category_name }}</span>
                    <span class="hidden sm:inline-block px-2 py-0.5 rounded-full bg-white border border-[#E6ECF0] text-[10px] font-semibold text-slate-500">
                      {{ category.category_type_label }}
                    </span>
                  </div>
                  <div class="text-right shrink-0 tabular-nums">
                    <span class="font-extrabold text-slate-900">{{ formatRupeeDecimals(category.total_amount) }}</span>
                    <span class="ml-2 text-[11px] font-bold text-sky-700">{{ category.percentage }}%</span>
                  </div>
                </div>

                <div class="mt-2 h-2 rounded-full bg-slate-200 overflow-hidden">
                  <div
                    class="h-full rounded-full transition-all duration-300"
                    :style="{ width: `${Math.min(100, Math.max(0, Number(category.percentage || 0)))}%`, backgroundColor: category.color_code || '#0284C7' }"
                  ></div>
                </div>

                <p class="mt-1.5 text-[11px] text-slate-500">{{ category.entry_count }} expense(s)</p>
              </div>
            </div>

            <div class="grid grid-cols-1 gap-3 pt-2 border-t border-[#E6ECF0]">
              <div class="p-4 rounded-2xl bg-white border border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                  <p class="text-[11px] font-bold text-slate-500 uppercase">Common Fund Net</p>
                  <p class="text-[11px] text-slate-500 mt-0.5">Inflow {{ formatRupee(summary.common_fund_inflow) }} • Spend {{ formatRupee(summary.common_fund_spend) }}</p>
                </div>
                <p class="text-lg font-extrabold text-emerald-600 tabular-nums">{{ formatRupeeDecimals(summary.common_fund_net) }}</p>
              </div>
            </div>
          </div>

          <div v-else-if="activeTab === 'members'">
            <div v-if="memberSummary.length === 0" class="p-10 text-center text-xs font-medium text-slate-500">
              No member statement data available for this period.
            </div>

            <template v-else>
              <div class="hidden md:block overflow-x-auto">
                <table class="w-full text-left border-collapse">
                  <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                      <th class="px-4 py-3 text-center w-12">#</th>
                      <th class="px-4 py-3">Member</th>
                      <th class="px-4 py-3 text-center">Pool Status</th>
                      <th class="px-4 py-3 text-right">Pool Paid</th>
                      <th class="px-4 py-3 text-right">Pool Pending</th>
                      <th class="px-4 py-3 text-right">Personal Paid</th>
                      <th class="px-4 py-3 text-right">Expense Share</th>
                      <th class="px-4 py-3 text-right">Advance Reimbursement</th>
                      <th class="px-4 py-3 text-right">Unpaid Fines</th>
                      <th class="px-4 py-3 text-right">Net Position</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[#E6ECF0] text-xs">
                    <tr v-for="(member, index) in memberSummary" :key="member.user_id" class="hover:bg-slate-50/70 transition">
                      <td class="px-4 py-3 text-center font-bold text-slate-500 tabular-nums">{{ index + 1 }}</td>
                      <td class="px-4 py-3">
                        <p class="font-bold text-slate-900">{{ member.member_name }}</p>
                        <p class="text-[11px] text-slate-500">{{ member.role_label }}</p>
                      </td>
                      <td class="px-4 py-3 text-center">
                        <span
                          class="px-2.5 py-1 rounded-full text-[10px] font-bold"
                          :class="member.pool_status_label === 'Paid'
                            ? 'bg-emerald-100 text-emerald-700'
                            : (member.pool_status_label === 'Partial'
                              ? 'bg-amber-100 text-amber-700'
                              : (member.pool_status_label === 'Pending' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-500'))"
                        >
                          {{ member.pool_status_label }}
                        </span>
                      </td>
                      <td class="px-4 py-3 text-right font-semibold text-emerald-700 tabular-nums">{{ formatRupeeDecimals(member.pool_paid) }}</td>
                      <td class="px-4 py-3 text-right font-semibold tabular-nums" :class="member.pool_pending > 0 ? 'text-rose-600' : 'text-slate-400'">
                        {{ formatRupeeDecimals(member.pool_pending) }}
                      </td>
                      <td class="px-4 py-3 text-right font-semibold text-slate-800 tabular-nums">{{ formatRupeeDecimals(member.personal_paid) }}</td>
                      <td class="px-4 py-3 text-right font-semibold text-slate-700 tabular-nums">{{ formatRupeeDecimals(member.expense_share) }}</td>
                      <td class="px-4 py-3 text-right font-semibold text-sky-700 tabular-nums">{{ formatRupeeDecimals(member.reimbursement_due) }}</td>
                      <td class="px-4 py-3 text-right font-semibold tabular-nums" :class="member.fines_unpaid > 0 ? 'text-amber-600' : 'text-slate-400'">
                        {{ formatRupeeDecimals(member.fines_unpaid) }}
                      </td>
                      <td
                        class="px-4 py-3 text-right font-extrabold tabular-nums"
                        :class="member.net_position > 0 ? 'text-emerald-700' : (member.net_position < 0 ? 'text-rose-600' : 'text-slate-500')"
                      >
                        {{ formatRupeeDecimals(member.net_position) }}
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>

              <div class="md:hidden divide-y divide-[#E6ECF0]">
                <div v-for="(member, index) in memberSummary" :key="member.user_id" class="p-4 space-y-2 text-xs">
                  <div class="flex items-center justify-between gap-2">
                    <div>
                      <p class="font-bold text-slate-900">{{ index + 1 }}. {{ member.member_name }}</p>
                      <p class="text-[11px] text-slate-500">{{ member.role_label }} • Pool: {{ member.pool_status_label }}</p>
                    </div>
                    <span
                      class="font-extrabold tabular-nums"
                      :class="member.net_position > 0 ? 'text-emerald-700' : (member.net_position < 0 ? 'text-rose-600' : 'text-slate-500')"
                    >
                      {{ formatRupeeDecimals(member.net_position) }}
                    </span>
                  </div>
                  <div class="grid grid-cols-2 gap-1.5 text-[11px] text-slate-600">
                    <span>Pool Paid: <strong>{{ formatRupee(member.pool_paid) }}</strong></span>
                    <span>Pool Pending: <strong>{{ formatRupee(member.pool_pending) }}</strong></span>
                    <span>Personal Paid: <strong>{{ formatRupee(member.personal_paid) }}</strong></span>
                    <span>Expense Share: <strong>{{ formatRupee(member.expense_share) }}</strong></span>
                    <span>Advance Reimbursement: <strong>{{ formatRupee(member.reimbursement_due) }}</strong></span>
                    <span>Unpaid Fines: <strong>{{ formatRupee(member.fines_unpaid) }}</strong></span>
                  </div>
                </div>
              </div>

              <div class="px-4 sm:px-5 py-3 border-t border-[#E6ECF0] bg-[#F8FAFC] text-[11px] text-slate-500">
                Net Position = (Personal Paid + Advance Reimbursement Due) - (Pool Pending + Unpaid Fines).
              </div>
            </template>
          </div>

          <div v-else-if="activeTab === 'bills'" class="p-4 sm:p-5 space-y-6">
            <div>
              <h3 class="text-sm font-extrabold text-slate-900 mb-3">Fixed Bills &amp; Rent</h3>
              <div v-if="fixedBills.length === 0" class="p-6 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-center text-xs text-slate-500">
                No fixed bills found for this period.
              </div>
              <div v-else class="overflow-x-auto border border-[#E6ECF0] rounded-2xl">
                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase text-slate-500">
                      <th class="px-4 py-2.5 text-center w-12">#</th>
                      <th class="px-4 py-2.5">Code</th>
                      <th class="px-4 py-2.5">Bill Name</th>
                      <th class="px-4 py-2.5">Source</th>
                      <th class="px-4 py-2.5 text-center">Due Date</th>
                      <th class="px-4 py-2.5 text-center">Status</th>
                      <th class="px-4 py-2.5 text-right">Amount</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[#E6ECF0]">
                    <tr v-for="(bill, index) in fixedBills" :key="bill.id">
                      <td class="px-4 py-2.5 text-center font-bold text-slate-500">{{ index + 1 }}</td>
                      <td class="px-4 py-2.5 font-semibold text-slate-600">{{ bill.bill_code }}</td>
                      <td class="px-4 py-2.5">
                        <span class="font-bold text-slate-900">{{ bill.bill_name }}</span>
                        <span v-if="bill.units_consumed !== null" class="block text-[11px] text-slate-500">
                          {{ bill.units_consumed }} units
                        </span>
                      </td>
                      <td class="px-4 py-2.5 text-slate-700">{{ bill.payment_source_label }}</td>
                      <td class="px-4 py-2.5 text-center text-slate-700 whitespace-nowrap">{{ bill.due_date }}</td>
                      <td class="px-4 py-2.5 text-center">
                        <span
                          class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                          :class="Number(bill.bill_status) === 4
                            ? 'bg-emerald-100 text-emerald-700'
                            : (Number(bill.bill_status) === 3 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')"
                        >
                          {{ bill.bill_status_label }}
                        </span>
                      </td>
                      <td class="px-4 py-2.5 text-right font-extrabold text-slate-900 tabular-nums">{{ formatRupeeDecimals(bill.total_amount) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div>
              <h3 class="text-sm font-extrabold text-slate-900 mb-3">Chore Penalties &amp; Fines</h3>
              <div v-if="penalties.length === 0" class="p-6 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-center text-xs text-slate-500">
                No penalties recorded for this period.
              </div>
              <div v-else class="overflow-x-auto border border-[#E6ECF0] rounded-2xl">
                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase text-slate-500">
                      <th class="px-4 py-2.5 text-center w-12">#</th>
                      <th class="px-4 py-2.5 text-center">Date</th>
                      <th class="px-4 py-2.5">Member</th>
                      <th class="px-4 py-2.5">Chore / Reason</th>
                      <th class="px-4 py-2.5 text-center">Status</th>
                      <th class="px-4 py-2.5 text-right">Amount</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[#E6ECF0]">
                    <tr v-for="(penalty, index) in penalties" :key="penalty.id">
                      <td class="px-4 py-2.5 text-center font-bold text-slate-500">{{ index + 1 }}</td>
                      <td class="px-4 py-2.5 text-center text-slate-700 whitespace-nowrap">{{ penalty.fine_date }}</td>
                      <td class="px-4 py-2.5 font-bold text-slate-900">{{ penalty.member_name }}</td>
                      <td class="px-4 py-2.5 text-slate-700">
                        {{ penalty.chore_name !== '-' ? `${penalty.chore_name} - ` : '' }}{{ penalty.reason }}
                      </td>
                      <td class="px-4 py-2.5 text-center">
                        <span
                          class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                          :class="Number(penalty.penalty_status) === 2 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
                        >
                          {{ penalty.penalty_status_label }}
                        </span>
                      </td>
                      <td class="px-4 py-2.5 text-right font-extrabold text-slate-900 tabular-nums">{{ formatRupeeDecimals(penalty.amount) }}</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>
        </template>
      </div>
      </template>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { useAuthStore } from '@/stores/auth';
import apiClient from '@/api/axios';
import AppLayout from '@/components/layout/AppLayout.vue';
import { formatRupee, formatRupeeDecimals } from '@/utils/format';
import {
  FileDown,
  Share2,
  Loader2,
  X,
  Search,
  WalletCards,
  TrendingUp,
  TrendingDown,
  Receipt,
  ExternalLink,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const loading = ref(false);
const exportingPdf = ref(false);
const copiedSummary = ref(false);
const activeTab = ref('ledger');
const feedback = reactive({ type: 'success', message: '' });
let searchDebounceTimer = null;

const reportTabs = [
  { key: 'ledger', label: 'Itemized Ledger' },
  { key: 'categories', label: 'Categories & Totals' },
  { key: 'members', label: 'Member Statement' },
  { key: 'bills', label: 'Fixed Bills & Fines' },
];

const filters = reactive({
  monthly_pool_id: '',
  month: String(new Date().getMonth() + 1),
  year: String(new Date().getFullYear()),
  category_id: '',
  payment_source: '',
  paid_by: '',
  entry_type: 'all',
  search: '',
  per_page: 10,
});

const period = ref({
  monthly_pool_id: null,
  pool_code: '-',
  period_label: '-',
  target_month: new Date().getMonth() + 1,
  target_year: new Date().getFullYear(),
});

const summary = ref({
  opening_balance: 0,
  total_collected: 0,
  total_inflow: 0,
  direct_pool_spend: 0,
  net_advance_outflow: 0,
  total_pool_outflow: 0,
  closing_balance: 0,
  burn_rate_percentage: 0,
  expense_count: 0,
  total_expenses: 0,
  expense_personal_spend: 0,
  fixed_bills_total: 0,
  fixed_bills_paid: 0,
  fixed_bills_due: 0,
  fines_total: 0,
  fines_unpaid: 0,
  fines_settled: 0,
  common_fund_inflow: 0,
  common_fund_spend: 0,
  common_fund_net: 0,
});

const categories = ref([]);
const memberSummary = ref([]);
const fixedBills = ref([]);
const penalties = ref([]);
const ledger = ref([]);
const whatsappText = ref('');

const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const filterOptions = ref({
  pools: [],
  categories: [],
  members: [],
  months: [],
  years: [new Date().getFullYear()],
});

const canViewReports = computed(() => {
  const permissions = authStore.user?.permissions || [];
  return authStore.isAdmin || permissions.includes('report list');
});

const canExportPdf = computed(() => {
  const permissions = authStore.user?.permissions || [];
  return authStore.isAdmin || permissions.includes('report export');
});

const visiblePages = computed(() => {
  const last = pagination.value.last_page;
  const current = pagination.value.current_page;
  const pages = [];
  const start = Math.max(1, current - 2);
  const end = Math.min(last, current + 2);
  for (let pageNumber = start; pageNumber <= end; pageNumber += 1) {
    pages.push(pageNumber);
  }
  return pages;
});

const rowNumber = (index) => (pagination.value.current_page - 1) * pagination.value.per_page + index + 1;

const badgeClasses = (entryType) => {
  if (entryType === 'pool_payment') return 'bg-emerald-100 text-emerald-700';
  if (entryType === 'cash_advance' || entryType === 'penalty') return 'bg-amber-100 text-amber-700';
  return 'bg-rose-100 text-rose-700';
};

const showFeedback = (message, type = 'success') => {
  feedback.type = type;
  feedback.message = message;
};

const buildRequestPayload = (page = 1, includePagination = true) => {
  const payload = {
    entry_type: filters.entry_type,
    search: filters.search.trim(),
  };

  if (filters.monthly_pool_id) {
    payload.monthly_pool_id = Number(filters.monthly_pool_id);
  } else {
    payload.month = Number(filters.month);
    payload.year = Number(filters.year);
  }

  if (filters.category_id) payload.category_id = Number(filters.category_id);
  if (filters.payment_source) payload.payment_source = Number(filters.payment_source);
  if (filters.paid_by) payload.paid_by = Number(filters.paid_by);

  if (includePagination) {
    payload.page = page;
    payload.per_page = Number(filters.per_page);
  }

  return payload;
};

const fetchReports = async (page = 1, initialLoad = false) => {
  loading.value = true;
  try {
    const payload = initialLoad ? { per_page: Number(filters.per_page), page: 1 } : buildRequestPayload(page, true);
    const response = await apiClient.post('/reports', payload);
    if (response.data?.status === 'success') {
      const data = response.data.data;
      period.value = data.period;
      summary.value = data.summary;
      categories.value = data.categories || [];
      memberSummary.value = data.member_summary || [];
      fixedBills.value = data.fixed_bills || [];
      penalties.value = data.penalties || [];
      ledger.value = data.ledger || [];
      pagination.value = data.pagination;
      filterOptions.value = data.filter_options || filterOptions.value;
      whatsappText.value = data.whatsapp_text || '';

      if (initialLoad) {
        filters.month = String(data.period.target_month);
        filters.year = String(data.period.target_year);
        filters.monthly_pool_id = data.period.monthly_pool_id ? String(data.period.monthly_pool_id) : '';
      }
    }
  } catch (error) {
    showFeedback(error.response?.data?.message || 'Unable to load financial reports.', 'error');
  } finally {
    loading.value = false;
  }
};

const onPoolChange = () => {
  if (filters.monthly_pool_id) {
    const selectedPool = filterOptions.value.pools.find((pool) => String(pool.id) === filters.monthly_pool_id);
    if (selectedPool) {
      filters.month = String(selectedPool.target_month);
      filters.year = String(selectedPool.target_year);
    }
  }
  fetchReports(1);
};

const onMonthYearChange = () => {
  filters.monthly_pool_id = '';
  fetchReports(1);
};

const handleSearchInput = () => {
  clearTimeout(searchDebounceTimer);
  searchDebounceTimer = setTimeout(() => fetchReports(1), 350);
};

const exportPdfStatement = async () => {
  exportingPdf.value = true;
  feedback.message = '';
  try {
    const response = await apiClient.post('/reports/export-pdf', buildRequestPayload(1, false), {
      responseType: 'blob',
    });

    const contentType = response.headers['content-type'] || '';
    if (!contentType.includes('pdf')) {
      const errorText = await response.data.text();
      let errorMessage = 'Unable to export PDF statement.';
      try {
        const parsed = JSON.parse(errorText);
        if (parsed.message) errorMessage = parsed.message;
      } catch (parseError) {
      }
      showFeedback(errorMessage, 'error');
      return;
    }

    const paddedMonth = String(period.value.target_month || 1).padStart(2, '0');
    const fileName = `Flat-Kharch-Statement-${period.value.target_year}-${paddedMonth}.pdf`;
    const blobUrl = window.URL.createObjectURL(new Blob([response.data], { type: 'application/pdf' }));
    const link = document.createElement('a');
    link.href = blobUrl;
    link.setAttribute('download', fileName);
    document.body.appendChild(link);
    link.click();
    link.remove();
    window.URL.revokeObjectURL(blobUrl);

    showFeedback(`Downloaded ${fileName}.`);
  } catch (error) {
    let errorMessage = 'Unable to export PDF statement.';
    if (error.response?.data instanceof Blob) {
      try {
        const parsed = JSON.parse(await error.response.data.text());
        if (parsed.message) errorMessage = parsed.message;
      } catch (parseError) {
      }
    } else if (error.response?.data?.message) {
      errorMessage = error.response.data.message;
    }
    showFeedback(errorMessage, 'error');
  } finally {
    exportingPdf.value = false;
  }
};

const copyWhatsappSummary = async () => {
  if (!whatsappText.value) return;
  try {
    await navigator.clipboard.writeText(whatsappText.value);
    copiedSummary.value = true;
    setTimeout(() => {
      copiedSummary.value = false;
    }, 2000);
    showFeedback('Statement summary copied for WhatsApp.');
  } catch (error) {
    showFeedback('Unable to copy summary text.', 'error');
  }
};

onMounted(() => {
  if (canViewReports.value) {
    fetchReports(1, true);
  }
});
</script>
