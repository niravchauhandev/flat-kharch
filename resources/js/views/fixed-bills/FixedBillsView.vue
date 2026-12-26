<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Recurring Overheads &amp; Rent</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Fixed Bills
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Manage rent, cook, electricity meter readings &amp; pool deductions
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <button
            v-if="canManageTemplates"
            type="button"
            @click="openTemplatesModal"
            class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center gap-1.5 cursor-pointer shadow-xs"
          >
            <CalendarClock class="w-4 h-4 text-sky-600" />
            <span>Templates</span>
          </button>

          <button
            v-if="canAddBill"
            type="button"
            :disabled="generatingMonthly"
            @click="handleGenerateMonthly"
            class="px-3.5 py-2.5 rounded-2xl bg-emerald-50 border border-emerald-200/80 hover:bg-emerald-100 text-xs font-bold text-emerald-700 flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="generatingMonthly" class="w-4 h-4 animate-spin" />
            <RefreshCw v-else class="w-4 h-4" />
            <span>{{ generatingMonthly ? 'Please wait...' : 'Generate Month' }}</span>
          </button>

          <button
            v-if="canAddBill"
            type="button"
            @click="openCreateBillModal"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
          >
            <Plus class="w-4 h-4 stroke-[2.5]" />
            <span>Add Bill</span>
          </button>
        </div>
      </div>

      <!-- KPI Summary -->
      <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Total Billed</span>
            <FileSpreadsheet class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
            {{ formatRupee(summary.total_billed) }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Paid / Covered</span>
            <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-emerald-700 tabular-nums tracking-tight block leading-tight">
            {{ formatRupee(summary.total_paid) }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Pending Due</span>
            <Clock class="w-4 h-4 text-amber-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-amber-700 tabular-nums tracking-tight block leading-tight">
            {{ formatRupee(summary.total_due) }}
          </span>
        </div>

        <div class="bg-white border border-[#E6ECF0] rounded-[20px] p-4 sm:p-5 shadow-xs">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Meter / Draft Bills</span>
            <Zap class="w-4 h-4 text-sky-600 shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
            {{ summary.draft_count }}
          </span>
        </div>
      </div>

      <!-- Live Pool Coverage Banner -->
      <div
        v-if="summary.pool_coverage"
        class="rounded-[20px] border p-4 sm:p-5 flex flex-col md:flex-row md:items-center md:justify-between gap-3"
        :class="summary.pool_coverage.is_covered
          ? 'bg-emerald-50/70 border-emerald-200/80'
          : 'bg-amber-50/80 border-amber-200/80'"
      >
        <div class="flex items-start gap-3 min-w-0">
          <div
            class="w-10 h-10 rounded-2xl flex items-center justify-center shrink-0"
            :class="summary.pool_coverage.is_covered ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'"
          >
            <WalletCards class="w-5 h-5" />
          </div>
          <div class="min-w-0">
            <p class="text-sm font-extrabold text-slate-900">
              Pool Coverage — {{ summary.pool_coverage.pool_code }}
              ({{ summary.pool_coverage.paid_members_count }}/{{ summary.pool_coverage.total_members_count }} members paid)
            </p>
            <p class="text-xs text-slate-700 mt-0.5 leading-relaxed">
              Available in Pool: <strong>{{ formatRupee(summary.pool_coverage.available_balance) }}</strong>
              • Scheduled Pool Bills: <strong>{{ formatRupee(summary.pool_coverage.scheduled_pool_bills_total) }}</strong>
            </p>
          </div>
        </div>

        <span
          class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold shrink-0 self-start md:self-center"
          :class="summary.pool_coverage.is_covered
            ? 'bg-[#DCFCE7] text-[#15803D]'
            : 'bg-amber-200/70 text-amber-900'"
        >
          <span
            class="w-2 h-2 rounded-full"
            :class="summary.pool_coverage.is_covered ? 'bg-emerald-600' : 'bg-amber-600'"
          ></span>
          {{ summary.pool_coverage.is_covered
            ? 'Pool covers upcoming bills'
            : `Short by ${formatRupee(summary.pool_coverage.shortfall_amount)}` }}
        </span>
      </div>

      <!-- Listing Card -->
      <div class="bg-white border border-[#E6ECF0] rounded-[22px] shadow-[0_2px_12px_rgba(15,23,42,0.04)] overflow-hidden">
        <!-- Toolbar -->
        <div class="p-4 border-b border-[#EEF2F5] flex flex-wrap items-center gap-2.5">
          <select
            v-model="filters.target_month"
            @change="applyFilters"
            class="px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300"
          >
            <option v-for="(label, num) in months" :key="num" :value="Number(num)">
              {{ label }}
            </option>
          </select>

          <select
            v-model="filters.target_year"
            @change="applyFilters"
            class="min-w-[92px] max-w-[120px] px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300"
          >
            <option v-for="yearOption in yearOptions" :key="yearOption" :value="yearOption">
              {{ yearOption }}
            </option>
          </select>

          <select
            v-model="filters.bill_status"
            @change="applyFilters"
            class="min-w-[130px] max-w-[180px] px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300"
          >
            <option value="">All Statuses</option>
            <option :value="1">Draft</option>
            <option :value="2">Scheduled</option>
            <option :value="3">Partially Collected</option>
            <option :value="4">Paid</option>
          </select>

          <select
            v-model="filters.payment_source"
            @change="applyFilters"
            class="min-w-[135px] max-w-[200px] px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300"
          >
            <option value="">All Sources</option>
            <option :value="1">Monthly Pool</option>
            <option :value="2">Personal Out-of-Pocket</option>
            <option :value="3">Direct Member Shares</option>
          </select>

          <div class="relative w-full sm:w-64 ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="filters.search"
              type="text"
              placeholder="Search..."
              @input="debouncedSearch"
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300"
            />
          </div>
        </div>

        <!-- Loading -->
        <div v-if="loading" class="py-16 text-center text-xs font-semibold text-slate-500 flex items-center justify-center gap-2">
          <Loader2 class="w-4 h-4 animate-spin text-sky-600" />
          <span>Loading fixed bills...</span>
        </div>

        <!-- Empty -->
        <div v-else-if="bills.length === 0" class="py-16 px-6 text-center space-y-3">
          <div class="w-12 h-12 rounded-2xl bg-sky-50 text-sky-600 flex items-center justify-center mx-auto">
            <FileSpreadsheet class="w-6 h-6" />
          </div>
          <p class="text-sm font-bold text-slate-800">No fixed bills for this month</p>
          <p class="text-xs text-slate-500 max-w-sm mx-auto">
            Set up recurring templates (Rent, Cook, Electricity, WiFi) and click Generate Month, or add a bill directly.
          </p>
        </div>

        <!-- Desktop Table -->
        <div v-else class="hidden md:block overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-[#F8FAFC] border-b border-[#EEF2F5] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th class="py-3 px-4 text-center w-12">#</th>
                <th class="py-3 px-4">Bill</th>
                <th class="py-3 px-4">Source / Expense</th>
                <th class="py-3 px-4">Amount / Per Head</th>
                <th class="py-3 px-4">Due Date</th>
                <th class="py-3 px-4 text-center">Status</th>
                <th class="py-3 px-4 text-center">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#EEF2F5] text-xs">
              <tr v-for="(bill, index) in bills" :key="bill.id" class="hover:bg-[#F8FAFC]/80 transition-colors">
                <td class="py-3.5 px-4 text-center font-bold text-slate-500 tabular-nums">
                  {{ (pagination.from || 1) + index }}
                </td>

                <td class="py-3.5 px-4">
                  <div class="flex items-start gap-2.5">
                    <span class="text-lg leading-none mt-0.5">{{ bill.template_icon || '🧾' }}</span>
                    <div class="min-w-0">
                      <p class="font-bold text-slate-900">
                        {{ bill.bill_name }}
                      </p>
                      <p class="text-[11px] text-slate-500 mt-0.5">
                        {{ bill.bill_code }}
                        <span v-if="bill.bill_type === 2 && bill.meter_previous_reading !== null">
                          • {{ bill.meter_previous_reading }} → {{ bill.meter_current_reading ?? '-' }}
                          <span v-if="bill.units_consumed !== null">({{ bill.units_consumed }} u × {{ bill.per_unit_rate !== null ? formatRupee(bill.per_unit_rate) : '-' }})</span>
                        </span>
                      </p>
                    </div>
                  </div>
                </td>

                <td class="py-3.5 px-4">
                  <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                    {{ bill.payment_source_label }}
                  </span>
                  <p class="text-[11px] text-slate-500 mt-1">
                    <template v-if="bill.expense_code && bill.expense_code !== '-'">
                      Linked: {{ bill.expense_code }}
                    </template>
                    <template v-else-if="bill.payment_source === 3">
                      {{ formatRupee(bill.collected_amount) }} collected
                    </template>
                    <template v-else>
                      -
                    </template>
                  </p>
                </td>

                <td class="py-3.5 px-4">
                  <p class="font-extrabold text-slate-900 tabular-nums">{{ formatRupee(bill.total_amount) }}</p>
                  <p class="text-[11px] text-slate-500 tabular-nums mt-0.5">
                    {{ bill.total_amount > 0 ? `${formatRupee(bill.per_head_share)} / head (${bill.member_count})` : '-' }}
                  </p>
                </td>

                <td class="py-3.5 px-4 whitespace-nowrap">
                  <p class="font-semibold" :class="bill.is_overdue ? 'text-rose-600' : 'text-slate-700'">
                    {{ bill.due_date !== '-' ? formatDate(bill.due_date) : '-' }}
                  </p>
                  <p v-if="bill.is_overdue" class="text-[10px] font-bold text-rose-600 mt-0.5">Overdue</p>
                  <p v-else-if="bill.bill_status === 4 && bill.payer_name !== '-'" class="text-[10px] text-slate-500 mt-0.5">
                    By {{ bill.payer_name }}
                  </p>
                </td>

                <td class="py-3.5 px-4 text-center">
                  <span
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                    :class="billStatusBadgeClass(bill.bill_status)"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="billStatusDotClass(bill.bill_status)"></span>
                    {{ bill.bill_status_label }}
                  </span>
                </td>

                <td class="py-3.5 px-4">
                  <div class="flex items-center justify-center gap-1.5">
                    <button
                      v-if="bill.bill_image_url"
                      type="button"
                      title="View Receipt"
                      @click="openReceiptModal(bill)"
                      class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center cursor-pointer"
                    >
                      <Paperclip class="w-3.5 h-3.5" />
                    </button>

                    <button
                      v-if="bill.shares && bill.shares.length > 0"
                      type="button"
                      title="View Member Shares"
                      @click="openSharesModal(bill)"
                      class="w-8 h-8 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 flex items-center justify-center cursor-pointer"
                    >
                      <Users class="w-3.5 h-3.5" />
                    </button>

                    <button
                      v-if="canEditBill && bill.bill_status !== 4 && bill.payment_source !== 3 && bill.total_amount > 0"
                      type="button"
                      title="Mark Paid"
                      @click="openPayModal(bill)"
                      class="px-2.5 h-8 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold flex items-center gap-1 cursor-pointer"
                    >
                      <WalletCards class="w-3.5 h-3.5" />
                      <span>Pay</span>
                    </button>

                    <button
                      v-if="canEditBill && !(bill.bill_status === 4 && bill.expense_id)"
                      type="button"
                      title="Edit Bill"
                      @click="openEditBillModal(bill)"
                      class="w-8 h-8 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 flex items-center justify-center cursor-pointer"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>

                    <button
                      v-if="canDeleteBill"
                      type="button"
                      title="Delete Bill"
                      @click="openDeleteModal(bill)"
                      class="w-8 h-8 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 flex items-center justify-center cursor-pointer"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Card List -->
        <div v-if="!loading && bills.length > 0" class="md:hidden divide-y divide-[#EEF2F5]">
          <div v-for="(bill, index) in bills" :key="bill.id" class="p-4 space-y-3">
            <div class="flex items-start justify-between gap-2">
              <div class="flex items-start gap-2.5 min-w-0">
                <span class="text-lg leading-none mt-0.5">{{ bill.template_icon || '🧾' }}</span>
                <div class="min-w-0">
                  <p class="text-sm font-extrabold text-slate-900 truncate">
                    {{ (pagination.from || 1) + index }}. {{ bill.bill_name }}
                  </p>
                  <p class="text-[11px] text-slate-500 mt-0.5">
                    {{ bill.bill_code }} • {{ bill.payment_source_label }}
                  </p>
                </div>
              </div>
              <span
                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold shrink-0"
                :class="billStatusBadgeClass(bill.bill_status)"
              >
                <span class="w-1.5 h-1.5 rounded-full" :class="billStatusDotClass(bill.bill_status)"></span>
                {{ bill.bill_status_label }}
              </span>
            </div>

            <div class="flex items-center justify-between text-xs bg-[#F8FAFC] rounded-2xl p-3 border border-[#EEF2F5]">
              <div>
                <p class="text-[10px] uppercase font-bold text-slate-400">Amount</p>
                <p class="font-extrabold text-slate-900 tabular-nums mt-0.5">{{ formatRupee(bill.total_amount) }}</p>
              </div>
              <div>
                <p class="text-[10px] uppercase font-bold text-slate-400">Per Head</p>
                <p class="font-bold text-slate-700 tabular-nums mt-0.5">
                  {{ bill.total_amount > 0 ? formatRupee(bill.per_head_share) : '-' }}
                </p>
              </div>
              <div class="text-right">
                <p class="text-[10px] uppercase font-bold text-slate-400">Due</p>
                <p class="font-bold mt-0.5" :class="bill.is_overdue ? 'text-rose-600' : 'text-slate-700'">
                  {{ bill.due_date !== '-' ? formatDate(bill.due_date) : '-' }}
                </p>
              </div>
            </div>

            <p v-if="bill.bill_type === 2 && bill.meter_previous_reading !== null" class="text-[11px] text-slate-600">
              Meter: {{ bill.meter_previous_reading }} → {{ bill.meter_current_reading ?? '-' }}
              <span v-if="bill.units_consumed !== null">({{ bill.units_consumed }} u × {{ bill.per_unit_rate !== null ? formatRupee(bill.per_unit_rate) : '-' }})</span>
            </p>

            <div class="flex flex-wrap items-center gap-2">
              <button
                v-if="canEditBill && bill.bill_status !== 4 && bill.payment_source !== 3 && bill.total_amount > 0"
                type="button"
                @click="openPayModal(bill)"
                class="flex-1 py-2 px-3 rounded-xl bg-emerald-600 text-white text-xs font-bold flex items-center justify-center gap-1 cursor-pointer"
              >
                <WalletCards class="w-3.5 h-3.5" />
                <span>Mark Paid</span>
              </button>
              <button
                v-if="bill.shares && bill.shares.length > 0"
                type="button"
                @click="openSharesModal(bill)"
                class="py-2 px-3 rounded-xl bg-sky-50 text-sky-700 text-xs font-bold flex items-center gap-1 cursor-pointer"
              >
                <Users class="w-3.5 h-3.5" />
                <span>Shares</span>
              </button>
              <button
                v-if="bill.bill_image_url"
                type="button"
                @click="openReceiptModal(bill)"
                class="py-2 px-3 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold cursor-pointer"
              >
                <Paperclip class="w-3.5 h-3.5" />
              </button>
              <button
                v-if="canEditBill && !(bill.bill_status === 4 && bill.expense_id)"
                type="button"
                @click="openEditBillModal(bill)"
                class="py-2 px-3 rounded-xl bg-amber-50 text-amber-700 text-xs font-bold cursor-pointer"
              >
                <Pencil class="w-3.5 h-3.5" />
              </button>
              <button
                v-if="canDeleteBill"
                type="button"
                @click="openDeleteModal(bill)"
                class="py-2 px-3 rounded-xl bg-rose-50 text-rose-600 text-xs font-bold cursor-pointer"
              >
                <Trash2 class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        </div>

        <!-- Pagination Footer -->
        <div
          v-if="!loading && pagination.total > 0"
          class="px-4 py-3.5 border-t border-[#EEF2F5] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-[#F8FAFC]/60"
        >
          <p class="text-xs font-medium text-slate-600">
            Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} results
          </p>

          <div class="flex items-center gap-1.5 flex-wrap">
            <button
              type="button"
              :disabled="pagination.current_page <= 1"
              @click="goToPage(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="pageNum in visiblePages"
              :key="pageNum"
              type="button"
              @click="goToPage(pageNum)"
              class="w-8 h-8 rounded-xl text-xs font-bold cursor-pointer transition"
              :class="pageNum === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50'"
            >
              {{ pageNum }}
            </button>

            <button
              type="button"
              :disabled="pagination.current_page >= pagination.last_page"
              @click="goToPage(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 disabled:opacity-40 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Add / Edit Fixed Bill Modal -->
      <div
        v-if="showBillModal"
        @click.self="closeBillModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-xl p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between gap-2 mb-4">
            <h2 class="text-base font-extrabold text-slate-900">
              {{ billForm.id ? 'Edit Fixed Bill' : 'Add Fixed Bill' }}
            </h2>
            <button
              type="button"
              @click="closeBillModal"
              class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
              aria-label="Close modal"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <form @submit.prevent="submitBillForm" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Bill Name <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="billForm.bill_name"
                  type="text"
                  @input="clearError(billErrors, 'bill_name')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                />
                <p v-if="billErrors.bill_name" class="text-[11px] font-semibold text-rose-600 mt-1">{{ billErrors.bill_name }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Bill Type <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="billForm.bill_type"
                  @change="clearError(billErrors, 'total_amount'); clearError(billErrors, 'meter_current_reading')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option :value="1">Fixed Amount</option>
                  <option :value="2">Metered Electricity</option>
                  <option :value="3">Variable Amount</option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Payment Flow <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="billForm.payment_source"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option :value="1">Monthly Pool (Auto-Deduct)</option>
                  <option :value="2">Personal Out-of-Pocket</option>
                  <option :value="3">Direct Member Shares</option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Month <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="billForm.target_month"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option v-for="(label, num) in months" :key="num" :value="Number(num)">
                    {{ label }}
                  </option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Year <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="billForm.target_year"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option v-for="yearOption in yearOptions" :key="yearOption" :value="yearOption">
                    {{ yearOption }}
                  </option>
                </select>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Due Date <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="billForm.due_date"
                  type="date"
                  @input="clearError(billErrors, 'due_date')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                />
                <p v-if="billErrors.due_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ billErrors.due_date }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Expense Category</label>
                <select
                  v-model="billForm.expense_category_id"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option value="">Auto (Fixed Bills)</option>
                  <option v-for="cat in categories" :key="cat.id" :value="cat.id">
                    {{ cat.name }}
                  </option>
                </select>
              </div>
            </div>

            <!-- Meter Reading Calculator -->
            <div
              v-if="billForm.bill_type === 2"
              class="rounded-2xl bg-sky-50/70 border border-sky-200/80 p-4 space-y-3"
            >
              <p class="text-xs font-extrabold text-sky-900 flex items-center gap-1.5">
                <Zap class="w-4 h-4 text-sky-600" />
                Electricity Meter Calculator
              </p>
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                  <label class="block text-[11px] font-bold text-slate-700 mb-1">Previous Reading</label>
                  <input
                    v-model="billForm.meter_previous_reading"
                    type="number"
                    step="0.01"
                    min="0"
                    @input="clearError(billErrors, 'meter_current_reading'); clearError(billErrors, 'meter_previous_reading')"
                    class="w-full px-3 py-2 rounded-xl bg-white border border-sky-200 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                  />
                </div>
                <div>
                  <label class="block text-[11px] font-bold text-slate-700 mb-1">Current Reading</label>
                  <input
                    v-model="billForm.meter_current_reading"
                    type="number"
                    step="0.01"
                    min="0"
                    @input="clearError(billErrors, 'meter_current_reading')"
                    class="w-full px-3 py-2 rounded-xl bg-white border border-sky-200 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                  />
                </div>
                <div>
                  <label class="block text-[11px] font-bold text-slate-700 mb-1">Rate per Unit (₹)</label>
                  <input
                    v-model="billForm.per_unit_rate"
                    type="number"
                    step="0.01"
                    min="0"
                    class="w-full px-3 py-2 rounded-xl bg-white border border-sky-200 text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                  />
                </div>
              </div>
              <p v-if="billErrors.meter_current_reading" class="text-[11px] font-semibold text-rose-600">
                {{ billErrors.meter_current_reading }}
              </p>
              <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-sky-900 pt-1 border-t border-sky-200/70">
                <span>Units Consumed: <strong>{{ computedUnits }}</strong></span>
                <span>Estimated Bill: <strong>{{ formatRupee(computedBillTotal) }}</strong></span>
              </div>
            </div>

            <!-- Total Amount -->
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">
                Total Amount (₹)
                <span v-if="billForm.bill_type === 1" class="text-rose-500">*</span>
              </label>
              <input
                v-model="billForm.total_amount"
                type="number"
                step="0.01"
                min="0"
                @input="clearError(billErrors, 'total_amount')"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              />
              <p v-if="billErrors.total_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ billErrors.total_amount }}</p>
              <p class="text-[11px] text-slate-500 mt-1">
                Per-head preview ({{ members.length || 1 }} members):
                <strong class="text-slate-800">{{ formatRupee(perHeadPreview) }}</strong>
              </p>
            </div>

            <!-- Receipt Upload -->
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">
                Bill / Receipt File (JPG, PNG, GIF, PDF)
              </label>
              <input
                ref="billFileInput"
                type="file"
                accept=".jpg,.jpeg,.png,.gif,.pdf"
                @change="onBillFileSelected($event, 'bill')"
                class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-700"
              />
              <p v-if="billErrors.bill_image" class="text-[11px] font-semibold text-rose-600 mt-1">{{ billErrors.bill_image }}</p>
              <div v-if="billForm.existing_bill_url && !billForm.remove_bill" class="flex items-center justify-between gap-2 mt-2 text-xs">
                <a :href="billForm.existing_bill_url" target="_blank" rel="noopener" class="font-bold text-sky-600 hover:underline">
                  View current attachment
                </a>
                <button
                  type="button"
                  @click="billForm.remove_bill = true"
                  class="text-rose-600 font-bold cursor-pointer"
                >
                  Remove
                </button>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Notes</label>
              <textarea
                v-model="billForm.notes"
                rows="2"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
              <button
                type="button"
                @click="closeBillModal"
                class="px-4 py-2.5 rounded-xl bg-[#F5F7F8] hover:bg-slate-200/70 text-xs font-bold text-slate-700 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="billSubmitting"
                class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
              >
                <Loader2 v-if="billSubmitting" class="w-3.5 h-3.5 animate-spin" />
                <span>{{ billSubmitting ? 'Please wait...' : (billForm.id ? 'Update Bill' : 'Save Bill') }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Pay Bill Modal (Monthly Pool / Personal) -->
      <div
        v-if="showPayModal && payTarget"
        @click.self="closePayModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-md p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between gap-2 mb-4">
            <div>
              <h2 class="text-base font-extrabold text-slate-900">Mark Bill Paid</h2>
              <p class="text-xs text-slate-500 mt-0.5">
                {{ payTarget.bill_name }} • {{ formatRupee(payTarget.total_amount) }}
              </p>
            </div>
            <button
              type="button"
              @click="closePayModal"
              class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
              aria-label="Close modal"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <form @submit.prevent="submitPayBill" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">
                Paid From <span class="text-rose-500">*</span>
              </label>
              <select
                v-model.number="payForm.payment_source"
                @change="clearError(payErrors, 'payment_source'); clearError(payErrors, 'monthly_pool_id')"
                class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              >
                <option :value="1">Monthly Pool (Auto-deduct &amp; create Expense)</option>
                <option :value="2">Personal Out-of-Pocket (Create Expense)</option>
              </select>
              <p v-if="payErrors.payment_source" class="text-[11px] font-semibold text-rose-600 mt-1">{{ payErrors.payment_source }}</p>
            </div>

            <div v-if="payForm.payment_source === 1">
              <label class="block text-xs font-bold text-slate-700 mb-1">
                Monthly Pool <span class="text-rose-500">*</span>
              </label>
              <select
                v-model="payForm.monthly_pool_id"
                @change="clearError(payErrors, 'monthly_pool_id')"
                class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              >
                <option v-for="pool in pools" :key="pool.id" :value="pool.id">
                  {{ pool.pool_code }} — {{ pool.month_name }} {{ pool.target_year }}
                </option>
              </select>
              <p v-if="payErrors.monthly_pool_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ payErrors.monthly_pool_id }}</p>
              <p
                v-if="summary.pool_coverage && payTarget.total_amount > summary.pool_coverage.available_balance"
                class="text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mt-2"
              >
                Pool currently has {{ formatRupee(summary.pool_coverage.available_balance) }}. Paying now leaves a temporary shortfall of {{ formatRupee(payTarget.total_amount - summary.pool_coverage.available_balance) }} until remaining members pay.
              </p>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Paid By <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="payForm.paid_by"
                  @change="clearError(payErrors, 'paid_by')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option v-for="member in members" :key="member.id" :value="member.id">
                    {{ member.name }}
                  </option>
                </select>
                <p v-if="payErrors.paid_by" class="text-[11px] font-semibold text-rose-600 mt-1">{{ payErrors.paid_by }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">
                  Payment Mode <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="payForm.payment_mode"
                  @change="clearError(payErrors, 'payment_mode')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option :value="1">Cash</option>
                  <option :value="2">UPI</option>
                  <option :value="3">Card</option>
                  <option :value="4">Bank Transfer</option>
                </select>
                <p v-if="payErrors.payment_mode" class="text-[11px] font-semibold text-rose-600 mt-1">{{ payErrors.payment_mode }}</p>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Payment Date</label>
              <input
                v-model="payForm.paid_at"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Payment Proof (JPG, PNG, GIF, PDF)</label>
              <input
                ref="payFileInput"
                type="file"
                accept=".jpg,.jpeg,.png,.gif,.pdf"
                @change="onBillFileSelected($event, 'pay')"
                class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-700"
              />
              <p v-if="payErrors.bill_image" class="text-[11px] font-semibold text-rose-600 mt-1">{{ payErrors.bill_image }}</p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1">Notes</label>
              <textarea
                v-model="payForm.notes"
                rows="2"
                class="w-full px-3.5 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300"
              ></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
              <button
                type="button"
                @click="closePayModal"
                class="px-4 py-2.5 rounded-xl bg-[#F5F7F8] text-xs font-bold text-slate-700 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="paySubmitting"
                class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
              >
                <Loader2 v-if="paySubmitting" class="w-3.5 h-3.5 animate-spin" />
                <span>{{ paySubmitting ? 'Please wait...' : 'Confirm Paid' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Member Shares Modal -->
      <div
        v-if="showSharesModal && selectedBill"
        @click.self="closeSharesModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-lg p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between gap-2 mb-4">
            <div>
              <h2 class="text-base font-extrabold text-slate-900">{{ selectedBill.bill_name }}</h2>
              <p class="text-xs text-slate-500 mt-0.5">
                {{ selectedBill.payment_source_label }} • Total {{ formatRupee(selectedBill.total_amount) }}
              </p>
            </div>
            <button
              type="button"
              @click="closeSharesModal"
              class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
              aria-label="Close modal"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <div
            v-if="selectedBill.payment_source !== 3"
            class="mb-3 rounded-2xl bg-sky-50 border border-sky-200/80 px-3.5 py-2.5 text-[11px] font-medium text-sky-900"
          >
            Transparency breakdown only — this bill is covered via <strong>{{ selectedBill.payment_source_label }}</strong>, so members are not billed separately.
          </div>

          <div class="divide-y divide-[#EEF2F5] rounded-2xl border border-[#E6ECF0] overflow-hidden">
            <div
              v-for="share in selectedBill.shares"
              :key="share.id"
              class="px-4 py-3 flex items-center justify-between gap-2 text-xs bg-white"
            >
              <div class="min-w-0">
                <p class="font-bold text-slate-900 truncate">{{ share.member_name }}</p>
                <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
                  <span
                    class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold"
                    :class="shareBadgeClass(share.payment_status)"
                  >
                    {{ share.payment_status_label }}
                  </span>
                  <span v-if="share.payment_status === 3" class="text-[10px] text-slate-500">
                    Paid {{ formatRupee(share.paid_amount) }}
                  </span>
                </div>
              </div>

              <div class="flex items-center gap-2 shrink-0">
                <span class="font-extrabold text-slate-900 tabular-nums">{{ formatRupee(share.expected_amount) }}</span>

                <template v-if="selectedBill.payment_source === 3">
                  <button
                    v-if="share.payment_status !== 1"
                    type="button"
                    title="WhatsApp Reminder"
                    :disabled="loadingWhatsAppShareId === share.id"
                    @click="openWhatsAppReminder(share.id)"
                    class="w-7 h-7 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 flex items-center justify-center cursor-pointer disabled:opacity-60"
                  >
                    <Loader2 v-if="loadingWhatsAppShareId === share.id" class="w-3.5 h-3.5 animate-spin" />
                    <MessageCircle v-else class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="canEditBill"
                    type="button"
                    @click="openSharePaymentModal(share)"
                    class="px-2.5 py-1 rounded-lg fk-btn-blue text-[11px] font-bold cursor-pointer"
                  >
                    Pay
                  </button>
                </template>
              </div>
            </div>
          </div>

          <!-- Inline Direct Share Payment Form -->
          <form
            v-if="sharePayTarget"
            @submit.prevent="submitSharePayment"
            class="mt-4 p-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] space-y-3"
          >
            <div class="flex items-center justify-between">
              <p class="text-xs font-extrabold text-slate-900">Record Payment — {{ sharePayTarget.member_name }}</p>
              <button type="button" @click="closeSharePaymentForm" class="text-xs font-bold text-slate-500 cursor-pointer">Close</button>
            </div>
            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Paid Amount (₹) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="sharePayForm.paid_amount"
                  type="number"
                  step="0.01"
                  min="0"
                  @input="clearError(sharePayErrors, 'paid_amount')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                />
                <p v-if="sharePayErrors.paid_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ sharePayErrors.paid_amount }}</p>
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Mode</label>
                <select
                  v-model.number="sharePayForm.payment_mode"
                  @change="clearError(sharePayErrors, 'payment_mode')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                >
                  <option :value="1">Cash</option>
                  <option :value="2">UPI</option>
                  <option :value="3">Card</option>
                  <option :value="4">Bank Transfer</option>
                </select>
                <p v-if="sharePayErrors.payment_mode" class="text-[11px] font-semibold text-rose-600 mt-1">{{ sharePayErrors.payment_mode }}</p>
              </div>
              <div class="col-span-2">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Transaction Reference</label>
                <input
                  v-model="sharePayForm.transaction_reference"
                  type="text"
                  @input="clearError(sharePayErrors, 'transaction_reference')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-medium text-slate-900"
                />
                <p v-if="sharePayErrors.transaction_reference" class="text-[11px] font-semibold text-rose-600 mt-1">{{ sharePayErrors.transaction_reference }}</p>
              </div>
            </div>
            <div class="flex justify-end">
              <button
                type="submit"
                :disabled="sharePaySubmitting"
                class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
              >
                <Loader2 v-if="sharePaySubmitting" class="w-3.5 h-3.5 animate-spin" />
                <span>{{ sharePaySubmitting ? 'Please wait...' : 'Save Payment' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Recurring Templates Manager Modal -->
      <div
        v-if="showTemplatesModal"
        @click.self="closeTemplatesModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-2xl p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between gap-2 mb-4">
            <h2 class="text-base font-extrabold text-slate-900">Recurring Bill Templates</h2>
            <div class="flex items-center gap-2">
              <button
                v-if="canAddBill"
                type="button"
                :disabled="seedingTemplates"
                @click="handleSeedTemplates"
                class="px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-700 flex items-center gap-1 cursor-pointer disabled:opacity-60"
              >
                <Loader2 v-if="seedingTemplates" class="w-3 h-3 animate-spin" />
                <span>{{ seedingTemplates ? 'Please wait...' : 'Load Starter Templates' }}</span>
              </button>
              <button
                type="button"
                @click="closeTemplatesModal"
                class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
                aria-label="Close modal"
              >
                <X class="w-4 h-4" />
              </button>
            </div>
          </div>

          <form
            v-if="canAddBill || (templateForm.id && canEditBill)"
            @submit.prevent="submitTemplateForm"
            class="rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] p-4 mb-4 space-y-3"
          >
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Bill Name <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="templateForm.bill_name"
                  type="text"
                  @input="clearError(templateErrors, 'bill_name')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-medium text-slate-900"
                />
                <p v-if="templateErrors.bill_name" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.bill_name }}</p>
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Due Day (1–28) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model.number="templateForm.due_day"
                  type="number"
                  min="1"
                  max="28"
                  @input="clearError(templateErrors, 'due_day')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                />
                <p v-if="templateErrors.due_day" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.due_day }}</p>
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Bill Type <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="templateForm.bill_type"
                  @change="clearError(templateErrors, 'bill_type')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                >
                  <option :value="1">Fixed Amount</option>
                  <option :value="2">Metered Electricity</option>
                  <option :value="3">Variable Amount</option>
                </select>
                <p v-if="templateErrors.bill_type" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.bill_type }}</p>
              </div>

              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Default Payment Flow <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model.number="templateForm.default_payment_source"
                  @change="clearError(templateErrors, 'default_payment_source')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                >
                  <option :value="1">Monthly Pool</option>
                  <option :value="2">Personal Out-of-Pocket</option>
                  <option :value="3">Direct Member Shares</option>
                </select>
                <p v-if="templateErrors.default_payment_source" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.default_payment_source }}</p>
              </div>

              <div v-if="templateForm.bill_type === 2">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Default Rate / Unit (₹)</label>
                <input
                  v-model="templateForm.default_per_unit_rate"
                  type="number"
                  step="0.01"
                  min="0"
                  @input="clearError(templateErrors, 'default_per_unit_rate')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                />
                <p v-if="templateErrors.default_per_unit_rate" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.default_per_unit_rate }}</p>
              </div>
              <div v-else>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Default Amount (₹)</label>
                <input
                  v-model="templateForm.default_amount"
                  type="number"
                  step="0.01"
                  min="0"
                  @input="clearError(templateErrors, 'default_amount')"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-semibold text-slate-900"
                />
                <p v-if="templateErrors.default_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ templateErrors.default_amount }}</p>
              </div>
            </div>

            <div class="flex items-center justify-end gap-2">
              <button
                v-if="templateForm.id"
                type="button"
                @click="resetTemplateForm"
                class="px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-600 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="templateSubmitting"
                class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
              >
                <Loader2 v-if="templateSubmitting" class="w-3.5 h-3.5 animate-spin" />
                <span>{{ templateSubmitting ? 'Please wait...' : (templateForm.id ? 'Update Template' : 'Add Template') }}</span>
              </button>
            </div>
          </form>

          <div v-if="templates.length === 0" class="py-8 text-center text-xs text-slate-500">
            No recurring templates yet. Click Load Starter Templates to get started.
          </div>

          <div v-else class="divide-y divide-[#EEF2F5] rounded-2xl border border-[#E6ECF0] overflow-hidden">
            <div
              v-for="template in templates"
              :key="template.id"
              class="px-4 py-3 flex items-center justify-between gap-2 text-xs bg-white"
            >
              <div class="min-w-0">
                <p class="font-bold text-slate-900 truncate">
                  <span v-if="template.icon" class="mr-1.5">{{ template.icon }}</span>{{ template.bill_name }}
                </p>
                <p class="text-[11px] text-slate-500 mt-0.5">
                  {{ template.bill_type_label }} • Due day {{ template.due_day }} • {{ template.default_payment_source_label }}
                  <span v-if="template.default_amount !== null && template.default_amount > 0">
                    • {{ formatRupee(template.default_amount) }}
                  </span>
                  <span v-else-if="template.bill_type === 2 && template.default_per_unit_rate">
                    • {{ formatRupee(template.default_per_unit_rate) }}/unit
                  </span>
                </p>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <button
                  v-if="canEditBill"
                  type="button"
                  @click="editTemplate(template)"
                  class="w-7 h-7 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-700 flex items-center justify-center cursor-pointer"
                >
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canDeleteBill"
                  type="button"
                  :disabled="deletingTemplateId === template.id"
                  @click="deleteTemplate(template.id)"
                  class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-600 flex items-center justify-center cursor-pointer disabled:opacity-60"
                >
                  <Loader2 v-if="deletingTemplateId === template.id" class="w-3.5 h-3.5 animate-spin" />
                  <Trash2 v-else class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Receipt Preview Modal -->
      <div
        v-if="showReceiptModal && selectedBill"
        @click.self="closeReceiptModal"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-lg p-5 shadow-2xl fk-animate-up">
          <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-extrabold text-slate-900 truncate">{{ selectedBill.bill_name }} — Receipt</h2>
            <button
              type="button"
              @click="closeReceiptModal"
              class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
              aria-label="Close modal"
            >
              <X class="w-4 h-4" />
            </button>
          </div>
          <div v-if="selectedBill.is_bill_pdf" class="p-6 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-center space-y-3">
            <p class="text-xs font-semibold text-slate-700">PDF attachment ready</p>
            <a
              :href="selectedBill.bill_image_url"
              target="_blank"
              rel="noopener"
              class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold"
            >
              Open PDF Receipt
            </a>
          </div>
          <div v-else class="rounded-2xl overflow-hidden border border-[#E6ECF0] bg-[#F8FAFC]">
            <img :src="selectedBill.bill_image_url" alt="Fixed bill receipt" class="w-full max-h-[65vh] object-contain" />
          </div>
        </div>
      </div>

      <!-- Delete Confirmation Modal -->
      <div
        v-if="showDeleteModal && deleteTarget"
        @click.self="closeDeleteModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-sm p-6 shadow-2xl fk-animate-up">
          <h2 class="text-base font-extrabold text-slate-900">Delete Fixed Bill?</h2>
          <p class="text-xs text-slate-600 mt-2">
            Remove <strong>{{ deleteTarget.bill_code }}</strong> ({{ deleteTarget.bill_name }} — {{ formatRupee(deleteTarget.total_amount) }})?
            <span v-if="deleteTarget.expense_code && deleteTarget.expense_code !== '-'" class="block mt-1 text-amber-700 font-semibold">
              Linked expense {{ deleteTarget.expense_code }} will also be removed so the pool balance restores cleanly.
            </span>
          </p>
          <div class="flex items-center justify-end gap-2 mt-5">
            <button
              type="button"
              @click="closeDeleteModal"
              class="px-4 py-2 rounded-xl bg-[#F5F7F8] text-xs font-bold text-slate-700 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="button"
              :disabled="deleteSubmitting"
              @click="confirmDeleteBill"
              class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
            >
              <Loader2 v-if="deleteSubmitting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ deleteSubmitting ? 'Please wait...' : 'Delete' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { formatRupee, formatDate } from '@/utils/format';
import {
  Plus,
  Search,
  Loader2,
  X,
  FileSpreadsheet,
  CheckCircle2,
  Clock,
  Zap,
  WalletCards,
  CalendarClock,
  RefreshCw,
  Paperclip,
  Users,
  Pencil,
  Trash2,
  MessageCircle,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const canAddBill = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('fixed-bill add'));
const canEditBill = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('fixed-bill edit'));
const canDeleteBill = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('fixed-bill delete'));
const canManageTemplates = computed(() => canAddBill.value || canEditBill.value || canDeleteBill.value);

const now = new Date();
const currentYear = now.getFullYear();
const yearOptions = [currentYear - 1, currentYear, currentYear + 1];

const loading = ref(false);
const bills = ref([]);
const templates = ref([]);
const members = ref([]);
const pools = ref([]);
const categories = ref([]);
const months = ref({});
const summary = ref({
  total_bills: 0,
  total_billed: 0,
  total_paid: 0,
  total_due: 0,
  draft_count: 0,
  paid_count: 0,
  pending_count: 0,
  pool_coverage: null,
});

const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const filters = reactive({
  target_month: now.getMonth() + 1,
  target_year: currentYear,
  bill_status: '',
  payment_source: '',
  search: '',
});

let searchTimer = null;

const generatingMonthly = ref(false);
const seedingTemplates = ref(false);
const deletingTemplateId = ref(null);
const loadingWhatsAppShareId = ref(null);

const showBillModal = ref(false);
const billSubmitting = ref(false);
const billFileInput = ref(null);
const billSelectedFile = ref(null);
const billErrors = reactive({});
const billForm = reactive({
  id: null,
  bill_name: '',
  bill_type: 1,
  payment_source: 1,
  target_month: now.getMonth() + 1,
  target_year: currentYear,
  due_date: '',
  expense_category_id: '',
  total_amount: '',
  meter_previous_reading: '',
  meter_current_reading: '',
  per_unit_rate: '',
  notes: '',
  existing_bill_url: '',
  remove_bill: false,
});

const showPayModal = ref(false);
const paySubmitting = ref(false);
const payTarget = ref(null);
const payFileInput = ref(null);
const paySelectedFile = ref(null);
const payErrors = reactive({});
const payForm = reactive({
  payment_source: 1,
  payment_mode: 2,
  monthly_pool_id: '',
  paid_by: '',
  paid_at: '',
  notes: '',
});

const showSharesModal = ref(false);
const selectedBill = ref(null);
const sharePayTarget = ref(null);
const sharePaySubmitting = ref(false);
const sharePayErrors = reactive({});
const sharePayForm = reactive({
  paid_amount: '',
  payment_mode: 2,
  transaction_reference: '',
});

const showTemplatesModal = ref(false);
const templateSubmitting = ref(false);
const templateErrors = reactive({});
const templateForm = reactive({
  id: null,
  bill_name: '',
  bill_type: 1,
  default_payment_source: 1,
  default_amount: '',
  default_per_unit_rate: '',
  due_day: 1,
});

const showReceiptModal = ref(false);
const showDeleteModal = ref(false);
const deleteTarget = ref(null);
const deleteSubmitting = ref(false);

const computedUnits = computed(() => {
  const prev = Number(billForm.meter_previous_reading);
  const curr = Number(billForm.meter_current_reading);
  if (billForm.meter_previous_reading === '' || billForm.meter_current_reading === '' || Number.isNaN(prev) || Number.isNaN(curr)) {
    return 0;
  }
  return Math.max(0, Number((curr - prev).toFixed(2)));
});

const computedBillTotal = computed(() => {
  const rate = Number(billForm.per_unit_rate);
  if (billForm.bill_type === 2 && computedUnits.value > 0 && rate > 0) {
    return Number((computedUnits.value * rate).toFixed(2));
  }
  const manual = Number(billForm.total_amount);
  return Number.isNaN(manual) ? 0 : Math.max(0, manual);
});

const perHeadPreview = computed(() => {
  const count = Math.max(1, members.value.length);
  const amount = billForm.bill_type === 2 ? computedBillTotal.value : (Number(billForm.total_amount) || 0);
  return amount > 0 ? Number((amount / count).toFixed(2)) : 0;
});

const visiblePages = computed(() => {
  const total = pagination.value.last_page;
  const current = pagination.value.current_page;
  const pages = [];
  const start = Math.max(1, current - 2);
  const end = Math.min(total, start + 4);
  for (let i = start; i <= end; i++) {
    pages.push(i);
  }
  return pages;
});

const clearError = (errorBag, key) => {
  delete errorBag[key];
};

const clearAllErrors = (errorBag) => {
  Object.keys(errorBag).forEach((key) => delete errorBag[key]);
};

const fetchBills = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/fixed-bills', {
        page,
        per_page: 10,
        target_month: filters.target_month,
        target_year: filters.target_year,
        bill_status: filters.bill_status,
        payment_source: filters.payment_source,
        search: filters.search,
      });

    if (response.data?.status === 'success') {
      const payload = response.data.data;
      bills.value = payload.bills || [];
      templates.value = payload.templates || [];
      summary.value = payload.summary || summary.value;
      members.value = payload.members || [];
      pools.value = payload.pools || [];
      categories.value = payload.categories || [];
      months.value = payload.months || {};
      pagination.value = payload.pagination || pagination.value;
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to load fixed bills.');
  } finally {
    loading.value = false;
  }
};

const applyFilters = () => {
  fetchBills(1);
};

const debouncedSearch = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => fetchBills(1), 300);
};

const goToPage = (page) => {
  if (page < 1 || page > pagination.value.last_page) return;
  fetchBills(page);
};

const todayIso = () =>
  new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).format(new Date());

const defaultDueDate = (year, month) => {
  const padded = String(month).padStart(2, '0');
  return `${year}-${padded}-03`;
};

const resetBillForm = () => {
  billForm.id = null;
  billForm.bill_name = '';
  billForm.bill_type = 1;
  billForm.payment_source = 1;
  billForm.target_month = filters.target_month;
  billForm.target_year = filters.target_year;
  billForm.due_date = defaultDueDate(filters.target_year, filters.target_month);
  billForm.expense_category_id = '';
  billForm.total_amount = '';
  billForm.meter_previous_reading = '';
  billForm.meter_current_reading = '';
  billForm.per_unit_rate = '';
  billForm.notes = '';
  billForm.existing_bill_url = '';
  billForm.remove_bill = false;
  billSelectedFile.value = null;
  if (billFileInput.value) billFileInput.value.value = '';
  clearAllErrors(billErrors);
};

const openCreateBillModal = () => {
  resetBillForm();
  showBillModal.value = true;
};

const openEditBillModal = (bill) => {
  resetBillForm();
  billForm.id = bill.id;
  billForm.bill_name = bill.bill_name === '-' ? '' : bill.bill_name;
  billForm.bill_type = Number(bill.bill_type);
  billForm.payment_source = Number(bill.payment_source);
  billForm.target_month = Number(bill.target_month);
  billForm.target_year = Number(bill.target_year);
  billForm.due_date = bill.due_date === '-' ? defaultDueDate(bill.target_year, bill.target_month) : bill.due_date;
  billForm.expense_category_id = bill.expense_category_id || '';
  billForm.total_amount = bill.total_amount > 0 ? String(bill.total_amount) : '';
  billForm.meter_previous_reading = bill.meter_previous_reading !== null ? String(bill.meter_previous_reading) : '';
  billForm.meter_current_reading = bill.meter_current_reading !== null ? String(bill.meter_current_reading) : '';
  billForm.per_unit_rate = bill.per_unit_rate !== null ? String(bill.per_unit_rate) : '';
  billForm.notes = bill.notes || '';
  billForm.existing_bill_url = bill.bill_image_url || '';
  showBillModal.value = true;
};

const closeBillModal = () => {
  showBillModal.value = false;
  resetBillForm();
};

const onBillFileSelected = (event, target) => {
  const file = event.target.files?.[0] || null;
  const errorBag = target === 'pay' ? payErrors : billErrors;
  clearError(errorBag, 'bill_image');

  if (!file) {
    if (target === 'pay') paySelectedFile.value = null;
    else billSelectedFile.value = null;
    return;
  }

  const ext = file.name.split('.').pop()?.toLowerCase() || '';
  const allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];
  if (!allowed.includes(ext)) {
    errorBag.bill_image = 'Allowed file types: jpg, jpeg, png, gif, pdf.';
    event.target.value = '';
    if (target === 'pay') paySelectedFile.value = null;
    else billSelectedFile.value = null;
    return;
  }

  if (target === 'pay') paySelectedFile.value = file;
  else billSelectedFile.value = file;
};

const submitBillForm = async () => {
  clearAllErrors(billErrors);

  if (!billForm.bill_name.trim()) {
    billErrors.bill_name = 'Bill name is required.';
    return;
  }
  if (!billForm.due_date) {
    billErrors.due_date = 'Due date is required.';
    return;
  }
  if (billForm.bill_type === 1 && (!billForm.total_amount || Number(billForm.total_amount) <= 0)) {
    billErrors.total_amount = 'Enter a valid amount greater than zero.';
    return;
  }
  if (billForm.bill_type === 2 && billForm.meter_previous_reading !== '' && billForm.meter_current_reading !== '') {
    if (Number(billForm.meter_current_reading) < Number(billForm.meter_previous_reading)) {
      billErrors.meter_current_reading = 'Current reading cannot be less than previous reading.';
      return;
    }
  }

  const formData = new FormData();
  formData.append('bill_name', billForm.bill_name.trim());
  formData.append('bill_type', String(billForm.bill_type));
  formData.append('payment_source', String(billForm.payment_source));
  formData.append('target_month', String(billForm.target_month));
  formData.append('target_year', String(billForm.target_year));
  formData.append('due_date', billForm.due_date);
  if (billForm.expense_category_id) formData.append('expense_category_id', String(billForm.expense_category_id));
  if (billForm.total_amount !== '') formData.append('total_amount', String(billForm.total_amount));
  if (billForm.bill_type === 2) {
    if (billForm.meter_previous_reading !== '') formData.append('meter_previous_reading', String(billForm.meter_previous_reading));
    if (billForm.meter_current_reading !== '') formData.append('meter_current_reading', String(billForm.meter_current_reading));
    if (billForm.per_unit_rate !== '') formData.append('per_unit_rate', String(billForm.per_unit_rate));
  }
  if (billForm.notes) formData.append('notes', billForm.notes);
  if (billForm.remove_bill) formData.append('remove_bill', '1');
  if (billSelectedFile.value) formData.append('bill_image', billSelectedFile.value);

  billSubmitting.value = true;
  try {
    const url = billForm.id ? `/fixed-bills/update/${billForm.id}` : '/fixed-bills/store';
    const response = await apiClient.post(url, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Fixed bill saved.');
      closeBillModal();
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    const validationErrors = err.response?.data?.errors;
    if (validationErrors) {
      Object.entries(validationErrors).forEach(([key, msgs]) => {
        billErrors[key] = Array.isArray(msgs) ? msgs[0] : String(msgs);
      });
    } else {
      toast.error(err.response?.data?.message || 'Could not save bill.');
    }
  } finally {
    billSubmitting.value = false;
  }
};

const handleGenerateMonthly = async () => {
  generatingMonthly.value = true;
  try {
    const response = await apiClient.post('/fixed-bills/generate-monthly', {
      target_month: filters.target_month,
      target_year: filters.target_year,
    });
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Monthly bills generated.');
      window.dispatchEvent(new Event('flat-kharch:notifications-updated'));
      await fetchBills(1);
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to generate monthly bills.');
  } finally {
    generatingMonthly.value = false;
  }
};

const openPayModal = (bill) => {
  clearAllErrors(payErrors);
  payTarget.value = bill;
  payForm.payment_source = bill.payment_source === 2 ? 2 : 1;
  payForm.payment_mode = 2;
  payForm.monthly_pool_id = bill.monthly_pool_id || summary.value.pool_coverage?.pool_id || (pools.value[0]?.id || '');
  payForm.paid_by = authStore.user?.id || (members.value[0]?.id || '');
  payForm.paid_at = todayIso();
  payForm.notes = '';
  paySelectedFile.value = null;
  if (payFileInput.value) payFileInput.value.value = '';
  showPayModal.value = true;
};

const closePayModal = () => {
  showPayModal.value = false;
  payTarget.value = null;
  paySelectedFile.value = null;
  if (payFileInput.value) payFileInput.value.value = '';
  clearAllErrors(payErrors);
};

const submitPayBill = async () => {
  if (!payTarget.value) return;
  clearAllErrors(payErrors);

  if (payForm.payment_source === 1 && !payForm.monthly_pool_id) {
    payErrors.monthly_pool_id = 'Select a monthly pool.';
    return;
  }
  if (!payForm.paid_by) {
    payErrors.paid_by = 'Select the member who paid.';
    return;
  }

  const formData = new FormData();
  formData.append('payment_source', String(payForm.payment_source));
  formData.append('payment_mode', String(payForm.payment_mode));
  if (payForm.payment_source === 1 && payForm.monthly_pool_id) {
    formData.append('monthly_pool_id', String(payForm.monthly_pool_id));
  }
  if (payForm.paid_by) formData.append('paid_by', String(payForm.paid_by));
  if (payForm.paid_at) formData.append('paid_at', payForm.paid_at);
  if (payForm.notes) formData.append('notes', payForm.notes);
  if (paySelectedFile.value) formData.append('bill_image', paySelectedFile.value);

  paySubmitting.value = true;
  try {
    const response = await apiClient.post(`/fixed-bills/${payTarget.value.id}/pay`, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    if (response.data?.status === 'success') {
      if (response.data.data?.pool_shortfall_warning) {
        toast.warning(response.data.data.pool_shortfall_warning);
      } else {
        toast.success(response.data.message || 'Bill marked as paid.');
      }
      closePayModal();
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    const validationErrors = err.response?.data?.errors;
    if (validationErrors) {
      Object.entries(validationErrors).forEach(([key, msgs]) => {
        payErrors[key] = Array.isArray(msgs) ? msgs[0] : String(msgs);
      });
    } else {
      toast.error(err.response?.data?.message || 'Could not record payment.');
    }
  } finally {
    paySubmitting.value = false;
  }
};

const closeSharePaymentForm = () => {
  sharePayTarget.value = null;
  clearAllErrors(sharePayErrors);
};

const openSharesModal = (bill) => {
  selectedBill.value = bill;
  closeSharePaymentForm();
  showSharesModal.value = true;
};

const closeSharesModal = () => {
  showSharesModal.value = false;
  selectedBill.value = null;
  closeSharePaymentForm();
};

const openSharePaymentModal = (share) => {
  clearAllErrors(sharePayErrors);
  sharePayTarget.value = share;
  sharePayForm.paid_amount = String(share.expected_amount);
  sharePayForm.payment_mode = share.payment_mode || 2;
  sharePayForm.transaction_reference = share.transaction_reference === '-' ? '' : (share.transaction_reference || '');
};

const submitSharePayment = async () => {
  if (!sharePayTarget.value) return;
  clearAllErrors(sharePayErrors);
  if (sharePayForm.paid_amount === '' || Number(sharePayForm.paid_amount) < 0) {
    sharePayErrors.paid_amount = 'Enter a valid paid amount.';
    return;
  }

  sharePaySubmitting.value = true;
  try {
    const response = await apiClient.post(`/fixed-bills/shares/${sharePayTarget.value.id}/payment`, {
      paid_amount: sharePayForm.paid_amount,
      payment_mode: sharePayForm.payment_mode,
      transaction_reference: sharePayForm.transaction_reference,
    });
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Share payment saved.');
      const billId = selectedBill.value?.id;
      closeSharePaymentForm();
      await fetchBills(pagination.value.current_page);
      if (billId) {
        selectedBill.value = bills.value.find((item) => item.id === billId) || null;
      }
    }
  } catch (err) {
    const validationErrors = err.response?.data?.errors;
    if (validationErrors) {
      Object.entries(validationErrors).forEach(([key, msgs]) => {
        sharePayErrors[key] = Array.isArray(msgs) ? msgs[0] : String(msgs);
      });
    } else {
      toast.error(err.response?.data?.message || 'Could not save share payment.');
    }
  } finally {
    sharePaySubmitting.value = false;
  }
};

const openWhatsAppReminder = async (shareId) => {
  loadingWhatsAppShareId.value = shareId;
  try {
    const response = await apiClient.post(`/fixed-bills/shares/${shareId}/whatsapp-reminder`);
    if (response.data?.status === 'success' && response.data.data?.url) {
      window.open(response.data.data.url, '_blank', 'noopener');
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to generate WhatsApp reminder.');
  } finally {
    loadingWhatsAppShareId.value = null;
  }
};

const resetTemplateForm = () => {
  templateForm.id = null;
  templateForm.bill_name = '';
  templateForm.bill_type = 1;
  templateForm.default_payment_source = 1;
  templateForm.default_amount = '';
  templateForm.default_per_unit_rate = '';
  templateForm.due_day = 1;
  clearAllErrors(templateErrors);
};

const openTemplatesModal = () => {
  resetTemplateForm();
  showTemplatesModal.value = true;
};

const closeTemplatesModal = () => {
  showTemplatesModal.value = false;
  resetTemplateForm();
};

const editTemplate = (template) => {
  clearAllErrors(templateErrors);
  templateForm.id = template.id;
  templateForm.bill_name = template.bill_name;
  templateForm.bill_type = Number(template.bill_type);
  templateForm.default_payment_source = Number(template.default_payment_source);
  templateForm.default_amount = template.default_amount !== null ? String(template.default_amount) : '';
  templateForm.default_per_unit_rate = template.default_per_unit_rate !== null ? String(template.default_per_unit_rate) : '';
  templateForm.due_day = Number(template.due_day);
};

const submitTemplateForm = async () => {
  clearAllErrors(templateErrors);
  if (!templateForm.bill_name.trim()) {
    templateErrors.bill_name = 'Bill name is required.';
    return;
  }

  templateSubmitting.value = true;
  try {
    const payload = {
      bill_name: templateForm.bill_name.trim(),
      bill_type: templateForm.bill_type,
      default_payment_source: templateForm.default_payment_source,
      default_amount: templateForm.bill_type === 2 ? null : (templateForm.default_amount === '' ? null : Number(templateForm.default_amount)),
      default_per_unit_rate: templateForm.bill_type === 2 ? (templateForm.default_per_unit_rate === '' ? null : Number(templateForm.default_per_unit_rate)) : null,
      due_day: templateForm.due_day,
    };

    const response = templateForm.id
      ? await apiClient.post(`/fixed-bills/templates/update/${templateForm.id}`, payload)
      : await apiClient.post('/fixed-bills/templates/store', payload);

    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Template saved.');
      resetTemplateForm();
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    const validationErrors = err.response?.data?.errors;
    if (validationErrors) {
      Object.entries(validationErrors).forEach(([key, msgs]) => {
        templateErrors[key] = Array.isArray(msgs) ? msgs[0] : String(msgs);
      });
    } else {
      toast.error(err.response?.data?.message || 'Unable to save template.');
    }
  } finally {
    templateSubmitting.value = false;
  }
};

const handleSeedTemplates = async () => {
  seedingTemplates.value = true;
  try {
    const response = await apiClient.post('/fixed-bills/templates/seed-defaults');
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Starter templates added.');
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to add starter templates.');
  } finally {
    seedingTemplates.value = false;
  }
};

const deleteTemplate = async (templateId) => {
  deletingTemplateId.value = templateId;
  try {
    const response = await apiClient.post(`/fixed-bills/templates/delete/${templateId}`);
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Template deleted.');
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to delete template.');
  } finally {
    deletingTemplateId.value = null;
  }
};

const openReceiptModal = (bill) => {
  selectedBill.value = bill;
  showReceiptModal.value = true;
};

const closeReceiptModal = () => {
  showReceiptModal.value = false;
  selectedBill.value = null;
};

const openDeleteModal = (bill) => {
  deleteTarget.value = bill;
  showDeleteModal.value = true;
};

const closeDeleteModal = () => {
  showDeleteModal.value = false;
  deleteTarget.value = null;
};

const confirmDeleteBill = async () => {
  if (!deleteTarget.value) return;
  deleteSubmitting.value = true;
  try {
    const response = await apiClient.post(`/fixed-bills/delete/${deleteTarget.value.id}`);
    if (response.data?.status === 'success') {
      toast.success(response.data.message || 'Fixed bill deleted.');
      closeDeleteModal();
      await fetchBills(pagination.value.current_page);
    }
  } catch (err) {
    toast.error(err.response?.data?.message || 'Unable to delete fixed bill.');
  } finally {
    deleteSubmitting.value = false;
  }
};

const billStatusBadgeClass = (status) => {
  switch (Number(status)) {
    case 4:
      return 'bg-[#DCFCE7] text-[#15803D]';
    case 3:
      return 'bg-sky-100 text-sky-700';
    case 2:
      return 'bg-amber-100 text-amber-800';
    default:
      return 'bg-slate-100 text-slate-600';
  }
};

const billStatusDotClass = (status) => {
  switch (Number(status)) {
    case 4:
      return 'bg-emerald-600';
    case 3:
      return 'bg-sky-600';
    case 2:
      return 'bg-amber-600';
    default:
      return 'bg-slate-400';
  }
};

const shareBadgeClass = (status) => {
  switch (Number(status)) {
    case 1:
    case 4:
      return 'bg-[#DCFCE7] text-[#15803D]';
    case 3:
      return 'bg-sky-100 text-sky-700';
    default:
      return 'bg-amber-100 text-amber-800';
  }
};

onMounted(() => {
  fetchBills(1);
});
</script>
