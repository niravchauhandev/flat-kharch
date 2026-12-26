<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Shared Expense Ledger</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Daily Expenses
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Log flat bills, upload receipts &amp; split costs accurately
          </p>
        </div>

        <div class="flex items-center gap-2 self-start sm:self-auto">
          <button
            v-if="canManageCategories"
            @click="openCategoryModal"
            class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] hover:bg-slate-50 text-xs font-bold text-slate-700 flex items-center gap-1.5 cursor-pointer shadow-xs"
          >
            <Tags class="w-4 h-4 text-sky-600" />
            <span>Categories</span>
          </button>

          <button
            v-if="canAddExpense"
            @click="openCreateModal"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
          >
            <Plus class="w-4 h-4 stroke-[2.5]" />
            <span>Add Expense</span>
          </button>
        </div>
      </div>

      <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Total Spend</span>
            <Receipt class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
              {{ formatRupee(summary.total_amount) }}
            </span>
            <span class="block text-[11px] font-semibold text-[#047857] mt-1">
              Avg/head: {{ formatRupee(summary.average_per_member) }}
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Pool Spend</span>
            <WalletCards class="w-4 h-4 text-sky-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums leading-tight block">
              {{ formatRupee(summary.pool_spend) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              From monthly pool
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Out-of-Pocket</span>
            <UserCheck class="w-4 h-4 text-emerald-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-emerald-600 tabular-nums leading-tight block">
              {{ formatRupee(summary.personal_spend) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              Paid personally
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Cash Advance</span>
            <HandCoins class="w-4 h-4 text-amber-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-amber-600 tabular-nums leading-tight block">
              {{ formatRupee(summary.advance_spend) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              {{ summary.total_records }} entries
            </span>
          </div>
        </div>
      </div>

      <div
        v-if="pendingExpenses.length > 0"
        class="fk-card p-4 sm:p-5 border border-amber-200 bg-amber-50/60 space-y-3"
      >
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
          <div>
            <h2 class="text-sm font-extrabold text-amber-900">
              Pending Offline Sync ({{ pendingExpenses.length }})
            </h2>
            <p class="text-[11px] font-medium text-amber-800/80">
              Saved on this device until internet returns
            </p>
          </div>
          <button
            type="button"
            :disabled="!pwaStore.isOnline || pwaStore.isSyncing"
            @click="pwaStore.syncPendingExpenses(false)"
            class="px-3.5 py-2 rounded-xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 disabled:opacity-60 cursor-pointer self-start sm:self-auto"
          >
            <RefreshCw class="w-3.5 h-3.5" :class="pwaStore.isSyncing ? 'animate-spin' : ''" />
            <span>{{ pwaStore.isSyncing ? 'Please wait...' : 'Sync Now' }}</span>
          </button>
        </div>

        <div class="space-y-2">
          <div
            v-for="item in pendingExpenses"
            :key="item.queue_id"
            class="bg-white rounded-2xl border border-amber-200/80 px-3.5 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
          >
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-extrabold text-slate-900 truncate">{{ item.payload.title || '-' }}</span>
                <span
                  class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="item.sync_status === 'failed'
                    ? 'bg-rose-100 text-rose-700'
                    : item.sync_status === 'syncing'
                      ? 'bg-sky-100 text-sky-700'
                      : 'bg-amber-100 text-amber-800'"
                >
                  {{ item.sync_status === 'failed' ? 'Needs Review' : item.sync_status === 'syncing' ? 'Syncing' : 'Queued' }}
                </span>
              </div>
              <p class="text-[11px] text-slate-600 mt-1">
                {{ item.display?.category_name || '-' }} · {{ formatDate(item.payload.expense_date) }} · {{ item.display?.payer_name || '-' }}
                <span v-if="item.bill_name"> · Receipt: {{ item.bill_name }}</span>
              </p>
              <p v-if="item.last_error" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ item.last_error }}
              </p>
            </div>

            <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
              <span class="text-sm font-extrabold text-slate-900 tabular-nums">
                {{ formatRupee(item.payload.total_amount) }}
              </span>
              <button
                type="button"
                @click="removeQueuedExpense(item.queue_id)"
                aria-label="Remove queued expense"
                class="w-8 h-8 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 flex items-center justify-center cursor-pointer"
              >
                <Trash2 class="w-3.5 h-3.5" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <div class="fk-card overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <select
              v-model="categoryFilter"
              @change="fetchExpenses(1)"
              aria-label="Filter by category"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Categories</option>
              <option v-for="category in categories" :key="category.id" :value="String(category.id)">
                {{ category.name }}
              </option>
            </select>

            <select
              v-model="sourceFilter"
              @change="fetchExpenses(1)"
              aria-label="Filter by payment source"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Sources</option>
              <option value="1">Monthly Pool</option>
              <option value="2">Personal</option>
              <option value="3">Cash Advance</option>
            </select>

            <select
              v-model="payerFilter"
              @change="fetchExpenses(1)"
              aria-label="Filter by payer"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Payers</option>
              <option v-for="member in members" :key="member.id" :value="String(member.id)">
                {{ member.name }}
              </option>
            </select>

            <select
              v-model="poolFilter"
              @change="fetchExpenses(1)"
              aria-label="Filter by monthly pool"
              class="w-full sm:w-44 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Pools</option>
              <option v-for="pool in pools" :key="pool.id" :value="String(pool.id)">
                {{ pool.pool_code }}
              </option>
            </select>
          </div>

          <div class="relative w-full lg:w-60 lg:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              @input="debouncedFetchExpenses"
              type="text"
              placeholder="Search code, title, category, payer"
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            />
          </div>
        </div>

        <div v-if="loading" class="p-10 text-center text-slate-500 text-xs flex flex-col items-center gap-2">
          <Loader2 class="w-6 h-6 animate-spin text-sky-500" />
          <span>Loading expenses...</span>
        </div>

        <div v-else-if="expenses.length === 0" class="p-10 text-center">
          <div class="w-12 h-12 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0] flex items-center justify-center mx-auto text-slate-400 mb-3">
            <Receipt class="w-6 h-6" />
          </div>
          <p class="text-sm font-bold text-slate-800">No expenses logged yet</p>
          <p class="text-xs text-slate-500 mt-1">
            {{ categories.length === 0 ? 'Add an expense category first, then record your first bill.' : 'Add a daily expense to track shared flat costs.' }}
          </p>
        </div>

        <div v-else>
          <div class="md:hidden divide-y divide-[#EEF2F5]">
            <div v-for="(row, index) in expenses" :key="row.id" class="p-4 space-y-3">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5">
                    <span class="text-[10px] font-bold text-slate-400">#{{ rowIndex(index) }}</span>
                    <span class="text-[11px] font-bold text-slate-500">{{ row.expense_code }}</span>
                  </div>
                  <p class="text-sm font-extrabold text-slate-900 mt-0.5 truncate">{{ row.title }}</p>
                  <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                      {{ row.category_icon ? `${row.category_icon} ` : '' }}{{ row.category_name }}
                    </span>
                    <span
                      class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="sourceBadgeClass(row.payment_source)"
                    >
                      {{ row.payment_source_label }}
                    </span>
                  </div>
                </div>

                <div class="text-right shrink-0">
                  <span class="text-base font-extrabold text-slate-900 tabular-nums block">
                    {{ formatRupee(row.total_amount) }}
                  </span>
                  <span class="text-[10px] font-medium text-slate-400">{{ formatDate(row.expense_date) }}</span>
                </div>
              </div>

              <div class="flex items-center justify-between gap-2 text-[11px] text-slate-500 pt-1">
                <span>Paid by <strong class="text-slate-700">{{ row.payer_name }}</strong> • {{ row.payment_mode_label }}</span>
                <div class="flex items-center gap-1.5">
                  <button
                    @click="openSplitModal(row)"
                    class="px-2 py-1 rounded-lg bg-sky-50 text-sky-700 font-bold text-[10px] cursor-pointer"
                  >
                    {{ row.split_count }} split
                  </button>
                  <button
                    v-if="row.bill_image_url"
                    @click="openReceiptModal(row)"
                    aria-label="View Receipt"
                    class="p-1.5 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-700 cursor-pointer"
                  >
                    <Paperclip class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="canEditExpense"
                    @click="openEditModal(row)"
                    aria-label="Edit Expense"
                    class="p-1.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-700 cursor-pointer"
                  >
                    <Pencil class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="canDeleteExpense"
                    @click="openDeleteModal(row)"
                    aria-label="Delete Expense"
                    class="p-1.5 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-600 cursor-pointer"
                  >
                    <Trash2 class="w-3.5 h-3.5" />
                  </button>
                </div>
              </div>
            </div>
          </div>

          <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] uppercase tracking-wider text-slate-500 bg-[#F8FAFC]">
                  <th class="py-3.5 px-4 text-center w-12">#</th>
                  <th class="py-3.5 px-4">Code / Date</th>
                  <th class="py-3.5 px-4">Expense</th>
                  <th class="py-3.5 px-4">Category</th>
                  <th class="py-3.5 px-4">Paid By</th>
                  <th class="py-3.5 px-4 text-center">Source</th>
                  <th class="py-3.5 px-4 text-center">Split</th>
                  <th class="py-3.5 px-4 text-right">Amount</th>
                  <th class="py-3.5 px-4 text-center">Receipt</th>
                  <th class="py-3.5 px-4 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#EEF2F5] text-xs">
                <tr v-for="(row, index) in expenses" :key="row.id" class="hover:bg-[#F8FAFC] transition">
                  <td class="py-3.5 px-4 text-center text-slate-400 font-semibold">
                    {{ rowIndex(index) }}
                  </td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <div class="font-bold text-slate-900">{{ row.expense_code }}</div>
                    <div class="text-[11px] text-slate-400">{{ formatDate(row.expense_date) }}</div>
                  </td>
                  <td class="py-3.5 px-4 max-w-[200px]">
                    <div class="font-bold text-slate-800 truncate">{{ row.title }}</div>
                    <div class="text-[11px] text-slate-400">{{ row.payment_mode_label }}</div>
                  </td>
                  <td class="py-3.5 px-4 whitespace-nowrap">
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">
                      <span v-if="row.category_icon">{{ row.category_icon }}</span>
                      <span>{{ row.category_name }}</span>
                    </span>
                  </td>
                  <td class="py-3.5 px-4 font-semibold text-slate-800 whitespace-nowrap">
                    {{ row.payer_name }}
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <span
                      class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold whitespace-nowrap"
                      :class="sourceBadgeClass(row.payment_source)"
                    >
                      {{ row.payment_source_label }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <button
                      @click="openSplitModal(row)"
                      class="px-2.5 py-1 rounded-full bg-sky-50 hover:bg-sky-100 text-sky-700 text-[11px] font-bold cursor-pointer whitespace-nowrap"
                    >
                      {{ row.split_count }} • {{ shortSplitLabel(row.split_type) }}
                    </button>
                  </td>
                  <td class="py-3.5 px-4 text-right font-extrabold text-slate-900 tabular-nums whitespace-nowrap">
                    {{ formatRupee(row.total_amount) }}
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <button
                      v-if="row.bill_image_url"
                      @click="openReceiptModal(row)"
                      title="View Receipt"
                      class="inline-flex items-center justify-center p-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 cursor-pointer"
                    >
                      <Paperclip class="w-3.5 h-3.5" />
                    </button>
                    <span v-else class="text-slate-400">-</span>
                  </td>
                  <td class="py-3.5 px-4">
                    <div class="flex items-center justify-center gap-1.5">
                      <button
                        v-if="canEditExpense"
                        @click="openEditModal(row)"
                        title="Edit Expense"
                        class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 transition cursor-pointer"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canDeleteExpense"
                        @click="openDeleteModal(row)"
                        title="Delete Expense"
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
              @click="fetchExpenses(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="pageNum in visiblePages"
              :key="pageNum"
              @click="fetchExpenses(pageNum)"
              class="min-w-[32px] h-8 px-2 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="pageNum === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-100'"
            >
              {{ pageNum }}
            </button>

            <button
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchExpenses(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Add / Edit Expense Modal -->
      <div
        v-if="showFormModal"
        @click.self="closeFormModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-2xl p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[92vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-extrabold text-slate-900">
              {{ isEditing ? 'Edit Expense' : 'Add Daily Expense' }}
            </h2>
            <button @click="closeFormModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
            {{ modalError }}
          </div>

          <form @submit.prevent="submitExpenseForm" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Expense Title <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="expenseForm.title"
                @input="clearFieldError('title')"
                type="text"
                maxlength="255"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="fieldErrors.title" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.title }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <div class="flex items-center justify-between mb-1.5">
                  <label class="block text-xs font-bold text-slate-700">
                    Category <span class="text-rose-500">*</span>
                  </label>
                  <button
                    v-if="canManageCategories"
                    type="button"
                    @click="openCategoryModal"
                    class="text-[11px] font-bold text-sky-600 hover:text-sky-700 cursor-pointer"
                  >
                    + Manage
                  </button>
                </div>
                <select
                  v-model="expenseForm.category_id"
                  @change="clearFieldError('category_id')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="">-</option>
                  <option v-for="category in categories" :key="category.id" :value="String(category.id)">
                    {{ category.icon ? `${category.icon} ` : '' }}{{ category.name }}
                  </option>
                </select>
                <p v-if="fieldErrors.category_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.category_id }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Total Amount (₹) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="expenseForm.total_amount"
                  @input="clearFieldError('total_amount')"
                  type="number"
                  step="0.01"
                  min="0.01"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="fieldErrors.total_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.total_amount }}</p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Expense Date <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="expenseForm.expense_date"
                  @change="fetchAwayUsersForExpenseDate"
                  @input="clearFieldError('expense_date')"
                  type="date"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="fieldErrors.expense_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.expense_date }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Paid By <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model="expenseForm.paid_by"
                  @change="clearFieldError('paid_by')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="">-</option>
                  <option v-for="member in members" :key="member.id" :value="String(member.id)">
                    {{ member.name }}
                  </option>
                </select>
                <p v-if="fieldErrors.paid_by" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.paid_by }}</p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Payment Source <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model="expenseForm.payment_source"
                  @change="handleSourceChange"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="1">Monthly Pool</option>
                  <option value="2">Personal Out-of-Pocket</option>
                  <option value="3">Cash Advance</option>
                </select>
                <p v-if="fieldErrors.payment_source" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.payment_source }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Payment Mode <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model="expenseForm.payment_mode"
                  @change="clearFieldError('payment_mode')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="1">Cash</option>
                  <option value="2">UPI</option>
                  <option value="3">Card</option>
                  <option value="4">Bank Transfer</option>
                </select>
                <p v-if="fieldErrors.payment_mode" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.payment_mode }}</p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Monthly Pool Cycle</label>
                <select
                  v-model="expenseForm.monthly_pool_id"
                  @change="clearFieldError('monthly_pool_id')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="">-</option>
                  <option v-for="pool in pools" :key="pool.id" :value="String(pool.id)">
                    {{ pool.pool_code }} ({{ pool.month_name }} {{ pool.target_year }})
                  </option>
                </select>
                <p v-if="fieldErrors.monthly_pool_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.monthly_pool_id }}</p>
              </div>

              <div v-if="Number(expenseForm.payment_source) === 3">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Cash Advance <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model="expenseForm.cash_advance_id"
                  @change="clearFieldError('cash_advance_id')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="">-</option>
                  <option v-for="advance in advances" :key="advance.id" :value="String(advance.id)">
                    {{ advance.advance_code }} - {{ advance.member_name }} ({{ formatRupee(advance.advance_amount) }})
                  </option>
                </select>
                <p v-if="fieldErrors.cash_advance_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.cash_advance_id }}</p>
              </div>
            </div>

            <!-- Split Engine Section -->
            <div class="p-4 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] space-y-3">
              <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <label class="block text-xs font-extrabold text-slate-800">
                  Split Between Flatmates <span class="text-rose-500">*</span>
                </label>
                <select
                  v-model="expenseForm.split_type"
                  @change="clearFieldError('splits')"
                  aria-label="Split type"
                  class="w-full sm:w-48 px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option value="1">Equal (All Active)</option>
                  <option value="2">Selective Equal</option>
                  <option value="3">Custom Amounts</option>
                </select>
              </div>

              <div v-if="Number(expenseForm.split_type) === 1" class="space-y-1.5">
                <div class="text-xs text-slate-600 flex items-center justify-between bg-white px-3.5 py-2.5 rounded-xl border border-[#EEF2F5]">
                  <span>
                    Active flatmates: <strong>{{ equalEligibleMembersCount }}</strong>
                    <span v-if="awayExcludedCount > 0" class="text-amber-700 font-semibold">
                      ({{ awayExcludedCount }} away excluded)
                    </span>
                  </span>
                  <span class="font-extrabold text-emerald-700 tabular-nums">
                    {{ formatRupee(equalPreviewShare) }} / person
                  </span>
                </div>
              </div>

              <div v-else-if="Number(expenseForm.split_type) === 2" class="space-y-2">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  <label
                    v-for="member in members"
                    :key="member.id"
                    class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-white border cursor-pointer transition"
                    :class="expenseForm.split_member_ids.includes(member.id) ? 'border-sky-300 bg-sky-50/40' : 'border-[#E6ECF0]'"
                  >
                    <span class="flex items-center gap-2 text-xs font-semibold text-slate-800">
                      <input
                        type="checkbox"
                        :value="member.id"
                        v-model="expenseForm.split_member_ids"
                        @change="clearFieldError('splits')"
                        class="w-4 h-4 rounded accent-sky-600"
                      />
                      <span>{{ member.name }}</span>
                    </span>
                    <span
                      v-if="expenseForm.split_member_ids.includes(member.id)"
                      class="text-[11px] font-bold text-sky-700 tabular-nums"
                    >
                      {{ formatRupee(selectivePreviewShare) }}
                    </span>
                  </label>
                </div>
              </div>

              <div v-else class="space-y-2">
                <div
                  v-for="member in members"
                  :key="member.id"
                  class="flex items-center justify-between gap-3 bg-white px-3 py-2 rounded-xl border border-[#E6ECF0]"
                >
                  <span class="text-xs font-semibold text-slate-800 truncate">{{ member.name }}</span>
                  <input
                    v-model="expenseForm.custom_amounts[member.id]"
                    @input="clearFieldError('splits')"
                    type="number"
                    step="0.01"
                    min="0"
                    class="w-28 px-2.5 py-1.5 rounded-lg bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-bold text-right text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white tabular-nums"
                  />
                </div>
                <div class="flex items-center justify-between text-xs pt-1 px-1">
                  <span class="text-slate-500 font-semibold">Custom Total</span>
                  <span
                    class="font-extrabold tabular-nums"
                    :class="Math.abs(customDiff) < 0.01 ? 'text-emerald-600' : 'text-rose-600'"
                  >
                    {{ formatRupee(customTotal) }}
                    <template v-if="Math.abs(customDiff) >= 0.01">
                      ({{ customDiff > 0 ? 'Remaining ' : 'Over by ' }}{{ formatRupee(Math.abs(customDiff)) }})
                    </template>
                  </span>
                </div>
              </div>

              <p v-if="fieldErrors.splits" class="text-[11px] font-semibold text-rose-600">{{ fieldErrors.splits }}</p>
            </div>

            <!-- Receipt Upload -->
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Bill Receipt (JPG, PNG, GIF, PDF)
              </label>
              <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                <input
                  ref="billInputRef"
                  type="file"
                  accept=".jpg,.jpeg,.png,.gif,.pdf"
                  @change="handleFileChange"
                  class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3.5 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 cursor-pointer"
                />
                <button
                  v-if="billPreviewUrl || existingBillUrl"
                  type="button"
                  @click="clearReceipt"
                  class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-600 text-[11px] font-bold whitespace-nowrap cursor-pointer"
                >
                  Remove
                </button>
              </div>
              <p v-if="fieldErrors.bill_image" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.bill_image }}</p>
              <div v-if="billPreviewUrl && !billIsPdf" class="mt-2.5">
                <img :src="billPreviewUrl" alt="Receipt preview" class="h-24 rounded-xl border border-[#E6ECF0] object-cover" />
              </div>
              <div v-else-if="existingBillUrl && !expenseForm.remove_bill" class="mt-2 text-xs text-emerald-700 font-semibold">
                Current receipt attached:
                <a :href="existingBillUrl" target="_blank" rel="noopener" class="underline">Open</a>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes</label>
              <textarea
                v-model="expenseForm.notes"
                @input="clearFieldError('notes')"
                rows="2"
                maxlength="1000"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
              ></textarea>
              <p v-if="fieldErrors.notes" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.notes }}</p>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2">
              <button
                type="button"
                @click="closeFormModal"
                class="px-4 py-2.5 rounded-xl bg-[#F5F7F8] hover:bg-slate-200/70 text-xs font-bold text-slate-700 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
              >
                <Loader2 v-if="submitting" class="w-3.5 h-3.5 animate-spin" />
                <span>{{ submitting ? 'Please wait...' : (isEditing ? 'Update Expense' : 'Save Expense') }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Manage Categories Modal -->
      <div
        v-if="showCategoryModal"
        @click.self="closeCategoryModal"
        class="fixed inset-0 z-[60] bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[88vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-extrabold text-slate-900">Expense Categories</h2>
            <button @click="closeCategoryModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div v-if="categoryError" class="mb-3 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
            {{ categoryError }}
          </div>

          <form @submit.prevent="submitCategoryForm" class="p-3.5 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] space-y-3 mb-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
              <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">
                  Category Name <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="categoryForm.name"
                  @input="clearCategoryFieldError('name')"
                  type="text"
                  maxlength="100"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300"
                />
                <p v-if="categoryFieldErrors.name" class="text-[11px] font-semibold text-rose-600 mt-1">{{ categoryFieldErrors.name }}</p>
              </div>
              <div>
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Icon</label>
                <input
                  v-model="categoryForm.icon"
                  type="text"
                  maxlength="10"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 text-center"
                />
              </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-end gap-2.5">
              <div class="flex-1">
                <label class="block text-[11px] font-bold text-slate-700 mb-1">Type</label>
                <select
                  v-model="categoryForm.category_type"
                  class="w-full px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300"
                >
                  <option value="1">Variable / Perishable</option>
                  <option value="2">Fixed / Overhead</option>
                </select>
              </div>
              <div class="flex items-center gap-2">
                <button
                  v-if="categoryForm.id"
                  type="button"
                  @click="resetCategoryForm"
                  class="px-3 py-2 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-600 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  :disabled="categorySubmitting"
                  class="px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
                >
                  <Loader2 v-if="categorySubmitting" class="w-3.5 h-3.5 animate-spin" />
                  <span>{{ categorySubmitting ? 'Please wait...' : (categoryForm.id ? 'Update' : 'Add') }}</span>
                </button>
              </div>
            </div>
          </form>

          <div v-if="categories.length === 0" class="py-6 text-center text-xs text-slate-500">
            No categories created yet.
          </div>

          <div v-else class="divide-y divide-[#EEF2F5]">
            <div
              v-for="category in categories"
              :key="category.id"
              class="py-2.5 flex items-center justify-between gap-2"
            >
              <div class="min-w-0">
                <p class="text-xs font-bold text-slate-900 truncate">
                  <span v-if="category.icon" class="mr-1">{{ category.icon }}</span>{{ category.name }}
                </p>
                <p class="text-[11px] text-slate-500">{{ category.category_type_label }}</p>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <button
                  v-if="canEditExpense"
                  @click="editCategory(category)"
                  class="p-1.5 rounded-lg bg-amber-50 text-amber-700 cursor-pointer"
                  aria-label="Edit category"
                >
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canDeleteExpense"
                  @click="deleteCategory(category)"
                  class="p-1.5 rounded-lg bg-rose-50 text-rose-600 cursor-pointer"
                  aria-label="Delete category"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Split Breakdown Modal -->
      <div
        v-if="showSplitModal && selectedExpense"
        @click.self="closeSplitModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-md p-5 sm:p-6 shadow-2xl fk-animate-up">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <div>
              <h2 class="text-base font-extrabold text-slate-900">{{ selectedExpense.title }}</h2>
              <p class="text-xs text-slate-500 mt-0.5">
                {{ selectedExpense.split_type_label }} • Total {{ formatRupee(selectedExpense.total_amount) }}
              </p>
            </div>
            <button @click="closeSplitModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div class="divide-y divide-[#EEF2F5] rounded-2xl border border-[#E6ECF0] overflow-hidden">
            <div
              v-for="split in selectedExpense.splits"
              :key="split.id"
              class="px-4 py-3 flex items-center justify-between text-xs bg-white"
            >
              <div>
                <p class="font-bold text-slate-900">{{ split.member_name }}</p>
                <span
                  class="inline-block mt-0.5 px-2 py-0.5 rounded-full text-[10px] font-bold"
                  :class="split.settlement_status === 2 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-amber-100 text-amber-700'"
                >
                  {{ split.settlement_status_label }}
                </span>
              </div>
              <span class="font-extrabold text-slate-900 tabular-nums">{{ formatRupee(split.share_amount) }}</span>
            </div>
          </div>
        </div>
      </div>

      <!-- Receipt Preview Modal -->
      <div
        v-if="showReceiptModal && selectedExpense"
        @click.self="closeReceiptModal"
        class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-lg p-5 shadow-2xl fk-animate-up">
          <div class="flex items-center justify-between mb-3">
            <h2 class="text-sm font-extrabold text-slate-900 truncate">{{ selectedExpense.title }} — Receipt</h2>
            <button @click="closeReceiptModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>
          <div v-if="selectedExpense.is_bill_pdf" class="p-6 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] text-center space-y-3">
            <p class="text-xs font-semibold text-slate-700">PDF receipt attached</p>
            <a
              :href="selectedExpense.bill_image_url"
              target="_blank"
              rel="noopener"
              class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl fk-btn-blue text-xs font-bold"
            >
              Open PDF Receipt
            </a>
          </div>
          <div v-else class="rounded-2xl overflow-hidden border border-[#E6ECF0] bg-[#F8FAFC]">
            <img :src="selectedExpense.bill_image_url" alt="Expense receipt" class="w-full max-h-[65vh] object-contain" />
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
          <h2 class="text-base font-extrabold text-slate-900">Delete Expense?</h2>
          <p class="text-xs text-slate-600 mt-2">
            Remove <strong>{{ deleteTarget.expense_code }}</strong> ({{ deleteTarget.title }} — {{ formatRupee(deleteTarget.total_amount) }})?
          </p>
          <div class="flex items-center justify-end gap-2 mt-5">
            <button
              @click="closeDeleteModal"
              class="px-4 py-2 rounded-xl bg-[#F5F7F8] hover:bg-slate-200/70 text-xs font-bold text-slate-700 cursor-pointer"
            >
              Cancel
            </button>
            <button
              :disabled="submitting"
              @click="confirmDeleteExpense"
              class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 cursor-pointer"
            >
              <Loader2 v-if="submitting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ submitting ? 'Please wait...' : 'Delete' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { usePwaStore } from '@/stores/pwa';
import { formatRupee, formatDate } from '@/utils/format';
import {
  enqueueOfflineExpense,
  getOfflineExpenses,
  removeOfflineExpense,
  saveExpenseMetaCache,
  loadExpenseMetaCache,
} from '@/utils/offlineExpenseQueue';
import {
  Plus,
  Search,
  Loader2,
  X,
  Receipt,
  WalletCards,
  UserCheck,
  HandCoins,
  Tags,
  Paperclip,
  Pencil,
  Trash2,
  RefreshCw,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();
const pwaStore = usePwaStore();
const pendingExpenses = ref([]);

const canAddExpense = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('expense add'));
const canEditExpense = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('expense edit'));
const canDeleteExpense = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('expense delete'));
const canManageCategories = computed(() => canAddExpense.value || canEditExpense.value || canDeleteExpense.value);

const loading = ref(true);
const submitting = ref(false);
const categorySubmitting = ref(false);

const expenses = ref([]);
const categories = ref([]);
const members = ref([]);
const pools = ref([]);
const advances = ref([]);
const summary = ref({
  total_records: 0,
  total_amount: 0,
  pool_spend: 0,
  personal_spend: 0,
  advance_spend: 0,
  active_members: 0,
  average_per_member: 0,
});
const pagination = ref({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });

const searchQuery = ref('');
const categoryFilter = ref('0');
const sourceFilter = ref('0');
const payerFilter = ref('0');
const poolFilter = ref('0');

const modalError = ref('');
const fieldErrors = ref({});
const categoryError = ref('');
const categoryFieldErrors = ref({});

const showFormModal = ref(false);
const isEditing = ref(false);
const showCategoryModal = ref(false);
const showSplitModal = ref(false);
const showReceiptModal = ref(false);
const showDeleteModal = ref(false);

const selectedExpense = ref(null);
const deleteTarget = ref(null);

const billInputRef = ref(null);
const billFile = ref(null);
const billPreviewUrl = ref('');
const billIsPdf = ref(false);
const existingBillUrl = ref('');

const todayDate = () => new Date().toISOString().slice(0, 10);

const defaultExpenseForm = () => ({
  id: null,
  title: '',
  category_id: '',
  monthly_pool_id: '',
  cash_advance_id: '',
  total_amount: '',
  paid_by: '',
  expense_date: todayDate(),
  payment_source: '1',
  payment_mode: '2',
  split_type: '1',
  split_member_ids: [],
  custom_amounts: {},
  remove_bill: false,
  notes: '',
});

const defaultCategoryForm = () => ({
  id: null,
  name: '',
  icon: '',
  color_code: '#0EA5E9',
  category_type: '1',
});

const expenseForm = ref(defaultExpenseForm());
const categoryForm = ref(defaultCategoryForm());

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

const equalPreviewShare = computed(() => {
  const amount = Number(expenseForm.value.total_amount || 0);
  const count = equalEligibleMembersCount.value;
  if (amount <= 0 || count === 0) return 0;
  return Number((amount / count).toFixed(2));
});

const awayUserIdsForDate = ref([]);

const selectedExpenseCategoryType = computed(() => {
  const selected = categories.value.find((cat) => String(cat.id) === String(expenseForm.value.category_id));
  return selected ? Number(selected.category_type) : 1;
});

const awayExcludedCount = computed(() => {
  if (selectedExpenseCategoryType.value !== 1) return 0;
  return members.value.filter((member) => awayUserIdsForDate.value.includes(Number(member.id))).length;
});

const equalEligibleMembersCount = computed(() => {
  const eligible = members.value.length - awayExcludedCount.value;
  return eligible > 0 ? eligible : members.value.length;
});

const fetchAwayUsersForExpenseDate = async () => {
  if (!expenseForm.value.expense_date) {
    awayUserIdsForDate.value = [];
    return;
  }
  try {
    const response = await apiClient.post('/leaves/away-users', { date: expenseForm.value.expense_date });
    if (response.data?.status === 'success') {
      awayUserIdsForDate.value = (response.data.data?.away_user_ids || []).map((id) => Number(id));
    }
  } catch {
    awayUserIdsForDate.value = [];
  }
};

const selectivePreviewShare = computed(() => {
  const amount = Number(expenseForm.value.total_amount || 0);
  const count = expenseForm.value.split_member_ids.length;
  if (amount <= 0 || count === 0) return 0;
  return Number((amount / count).toFixed(2));
});

const customTotal = computed(() => {
  let sum = 0;
  Object.values(expenseForm.value.custom_amounts).forEach((rawAmount) => {
    const numericAmount = Number(rawAmount || 0);
    if (!Number.isNaN(numericAmount) && numericAmount > 0) sum += numericAmount;
  });
  return Number(sum.toFixed(2));
});

const customDiff = computed(() => {
  const target = Number(expenseForm.value.total_amount || 0);
  return Number((target - customTotal.value).toFixed(2));
});

const rowIndex = (index) => ((pagination.value.current_page - 1) * pagination.value.per_page) + index + 1;

const sourceBadgeClass = (source) => {
  if (source === 1) return 'bg-sky-100 text-sky-700';
  if (source === 2) return 'bg-[#DCFCE7] text-[#15803D]';
  return 'bg-amber-100 text-amber-700';
};

const shortSplitLabel = (splitType) => {
  if (splitType === 1) return 'Equal';
  if (splitType === 2) return 'Select';
  return 'Custom';
};

const showBanner = (message, type = 'success') => {
  if (type === 'error') {
    toast.error(message);
  } else {
    toast.success(message);
  }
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

let searchTimeout = null;
const debouncedFetchExpenses = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => fetchExpenses(1), 300);
};

const loadPendingQueue = async () => {
  pendingExpenses.value = await getOfflineExpenses(authStore.user?.id);
  await pwaStore.refreshPendingCount();
};

const removeQueuedExpense = async (queueId) => {
  await removeOfflineExpense(queueId);
  await loadPendingQueue();
  showBanner('Queued offline expense removed.');
};

const hydrateMetaFromCache = () => {
  const cached = loadExpenseMetaCache(authStore.user?.id);
  if (!cached) return;
  if (categories.value.length === 0) categories.value = cached.categories || [];
  if (members.value.length === 0) members.value = cached.members || [];
  if (pools.value.length === 0) pools.value = cached.pools || [];
  if (advances.value.length === 0) advances.value = cached.advances || [];
};

const fetchExpenses = async (page = 1) => {
  loading.value = true;
  if (!navigator.onLine) {
    hydrateMetaFromCache();
    await loadPendingQueue();
    loading.value = false;
    return;
  }

  try {
    const response = await apiClient.post('/expenses', {
        page,
        per_page: pagination.value.per_page,
        search: searchQuery.value,
        category_id: Number(categoryFilter.value) || undefined,
        payment_source: Number(sourceFilter.value) || undefined,
        paid_by: Number(payerFilter.value) || undefined,
        monthly_pool_id: Number(poolFilter.value) || undefined,
      });

    if (response.data?.status === 'success') {
      const payload = response.data.data;
      expenses.value = payload.expenses || [];
      summary.value = payload.summary || summary.value;
      categories.value = payload.categories || [];
      members.value = payload.members || [];
      pools.value = payload.pools || [];
      advances.value = payload.advances || [];
      pagination.value = payload.pagination;

      saveExpenseMetaCache(authStore.user?.id, {
        categories: categories.value,
        members: members.value,
        pools: pools.value,
        advances: advances.value,
      });
    }
  } catch (error) {
    if (!error.response) {
      hydrateMetaFromCache();
    } else {
      showBanner(error.response?.data?.message || 'Failed to load expenses.', 'error');
    }
  } finally {
    loading.value = false;
  }
};

const activePoolId = () => {
  const ongoing = pools.value.find((pool) => Number(pool.pool_status) === 1);
  return ongoing ? String(ongoing.id) : '';
};

const resetBillSelection = () => {
  if (billPreviewUrl.value) {
    URL.revokeObjectURL(billPreviewUrl.value);
  }
  billFile.value = null;
  billPreviewUrl.value = '';
  billIsPdf.value = false;
  existingBillUrl.value = '';
  if (billInputRef.value) {
    billInputRef.value.value = '';
  }
};

const openCreateModal = () => {
  resetErrors();
  resetBillSelection();
  isEditing.value = false;
  const customMap = {};
  members.value.forEach((member) => {
    customMap[member.id] = '';
  });
  expenseForm.value = {
    ...defaultExpenseForm(),
    monthly_pool_id: activePoolId(),
    paid_by: authStore.user?.id ? String(authStore.user.id) : '',
    split_member_ids: members.value.map((member) => member.id),
    custom_amounts: customMap,
  };
  showFormModal.value = true;
  fetchAwayUsersForExpenseDate();
};

const openEditModal = (row) => {
  resetErrors();
  resetBillSelection();
  isEditing.value = true;
  const customMap = {};
  members.value.forEach((member) => {
    customMap[member.id] = '';
  });
  const selectedIds = [];
  (row.splits || []).forEach((split) => {
    selectedIds.push(split.user_id);
    customMap[split.user_id] = split.share_amount;
  });

  expenseForm.value = {
    id: row.id,
    title: row.title === '-' ? '' : row.title,
    category_id: String(row.category_id),
    monthly_pool_id: row.monthly_pool_id ? String(row.monthly_pool_id) : '',
    cash_advance_id: row.cash_advance_id ? String(row.cash_advance_id) : '',
    total_amount: row.total_amount,
    paid_by: String(row.paid_by),
    expense_date: row.expense_date === '-' ? todayDate() : row.expense_date,
    payment_source: String(row.payment_source),
    payment_mode: String(row.payment_mode),
    split_type: String(row.split_type),
    split_member_ids: selectedIds,
    custom_amounts: customMap,
    remove_bill: false,
    notes: row.notes || '',
  };
  existingBillUrl.value = row.bill_image_url || '';
  showFormModal.value = true;
  fetchAwayUsersForExpenseDate();
};

const closeFormModal = () => {
  showFormModal.value = false;
  isEditing.value = false;
  expenseForm.value = defaultExpenseForm();
  awayUserIdsForDate.value = [];
  resetBillSelection();
  resetErrors();
};

const handleSourceChange = () => {
  clearFieldError('payment_source');
  clearFieldError('cash_advance_id');
  if (Number(expenseForm.value.payment_source) !== 3) {
    expenseForm.value.cash_advance_id = '';
  }
};

const handleFileChange = (event) => {
  clearFieldError('bill_image');
  const file = event.target.files?.[0];
  if (!file) return;

  const extension = (file.name.split('.').pop() || '').toLowerCase();
  const allowed = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];

  if (extension === 'webp' || file.type === 'image/webp' || !allowed.includes(extension)) {
    fieldErrors.value = {
      ...fieldErrors.value,
      bill_image: 'Allowed file types: jpg, jpeg, png, gif, pdf.',
    };
    event.target.value = '';
    return;
  }

  if (billPreviewUrl.value) {
    URL.revokeObjectURL(billPreviewUrl.value);
  }

  billFile.value = file;
  billIsPdf.value = extension === 'pdf';
  billPreviewUrl.value = URL.createObjectURL(file);
  expenseForm.value.remove_bill = false;
};

const clearReceipt = () => {
  if (billPreviewUrl.value) {
    URL.revokeObjectURL(billPreviewUrl.value);
  }
  billFile.value = null;
  billPreviewUrl.value = '';
  billIsPdf.value = false;
  if (billInputRef.value) {
    billInputRef.value.value = '';
  }
  if (existingBillUrl.value) {
    existingBillUrl.value = '';
    expenseForm.value.remove_bill = true;
  }
};

const validateExpenseForm = () => {
  const errors = {};
  if (!String(expenseForm.value.title || '').trim()) errors.title = 'Expense title is required.';
  if (!expenseForm.value.category_id) errors.category_id = 'Please select a category.';
  if (!expenseForm.value.total_amount || Number(expenseForm.value.total_amount) <= 0) {
    errors.total_amount = 'Enter a valid amount greater than 0.';
  }
  if (!expenseForm.value.expense_date) errors.expense_date = 'Please select an expense date.';
  if (!expenseForm.value.paid_by) errors.paid_by = 'Please select who paid.';
  if (Number(expenseForm.value.payment_source) === 3 && !expenseForm.value.cash_advance_id) {
    errors.cash_advance_id = 'Please select a cash advance record.';
  }

  const splitType = Number(expenseForm.value.split_type);
  if (splitType === 2 && expenseForm.value.split_member_ids.length === 0) {
    errors.splits = 'Select at least one flatmate.';
  }
  if (splitType === 3) {
    if (customTotal.value <= 0) {
      errors.splits = 'Enter share amounts for at least one flatmate.';
    } else if (Math.abs(customDiff.value) >= 0.01) {
      errors.splits = 'Custom split total must equal the expense amount.';
    }
  }

  fieldErrors.value = errors;
  return Object.keys(errors).length === 0;
};

const queueCurrentExpenseOffline = async () => {
  const splitType = Number(expenseForm.value.split_type);
  const customList = [];
  if (splitType === 3) {
    Object.entries(expenseForm.value.custom_amounts).forEach(([userId, amount]) => {
      const numeric = Number(amount || 0);
      if (numeric > 0) {
        customList.push({ user_id: Number(userId), share_amount: numeric });
      }
    });
  }

  const matchedCategory = categories.value.find((cat) => String(cat.id) === String(expenseForm.value.category_id));
  const matchedPayer = members.value.find((member) => String(member.id) === String(expenseForm.value.paid_by));
  const sourceLabels = { '1': 'Monthly Pool', '2': 'Personal', '3': 'Cash Advance' };
  const modeLabels = { '1': 'Cash', '2': 'UPI', '3': 'Card', '4': 'Bank Transfer' };

  await enqueueOfflineExpense({
    userId: authStore.user?.id,
    payload: {
      title: String(expenseForm.value.title).trim(),
      category_id: expenseForm.value.category_id,
      total_amount: expenseForm.value.total_amount,
      paid_by: expenseForm.value.paid_by,
      expense_date: expenseForm.value.expense_date,
      payment_source: expenseForm.value.payment_source,
      payment_mode: expenseForm.value.payment_mode,
      split_type: expenseForm.value.split_type,
      monthly_pool_id: expenseForm.value.monthly_pool_id || '',
      cash_advance_id: Number(expenseForm.value.payment_source) === 3 ? expenseForm.value.cash_advance_id : '',
      notes: String(expenseForm.value.notes || '').trim(),
      split_member_ids: splitType === 2 ? [...expenseForm.value.split_member_ids] : [],
      custom_splits: splitType === 3 ? customList : [],
    },
    display: {
      category_name: matchedCategory?.name || '-',
      category_icon: matchedCategory?.icon || '',
      payer_name: matchedPayer?.name || '-',
      payment_source_label: sourceLabels[String(expenseForm.value.payment_source)] || '-',
      payment_mode_label: modeLabels[String(expenseForm.value.payment_mode)] || '-',
    },
    billFile: billFile.value,
  });

  await loadPendingQueue();
  window.dispatchEvent(new CustomEvent('flat-kharch:offline-queue-updated'));
  closeFormModal();
  toast.warning('Saved offline. It will auto-sync when internet returns.', 'Queued Offline');
};

const submitExpenseForm = async () => {
  modalError.value = '';
  if (!validateExpenseForm()) return;

  submitting.value = true;

  if (!isEditing.value && !navigator.onLine) {
    try {
      await queueCurrentExpenseOffline();
    } catch (queueError) {
      modalError.value = queueError?.message || 'Unable to save expense offline on this device.';
    } finally {
      submitting.value = false;
    }
    return;
  }

  const formData = new FormData();
  formData.append('title', String(expenseForm.value.title).trim());
  formData.append('category_id', expenseForm.value.category_id);
  formData.append('total_amount', expenseForm.value.total_amount);
  formData.append('paid_by', expenseForm.value.paid_by);
  formData.append('expense_date', expenseForm.value.expense_date);
  formData.append('payment_source', expenseForm.value.payment_source);
  formData.append('payment_mode', expenseForm.value.payment_mode);
  formData.append('split_type', expenseForm.value.split_type);
  formData.append('monthly_pool_id', expenseForm.value.monthly_pool_id || '');
  if (Number(expenseForm.value.payment_source) === 3 && expenseForm.value.cash_advance_id) {
    formData.append('cash_advance_id', expenseForm.value.cash_advance_id);
  }
  formData.append('notes', String(expenseForm.value.notes || '').trim());

  const splitType = Number(expenseForm.value.split_type);
  if (splitType === 2) {
    formData.append('split_member_ids', JSON.stringify(expenseForm.value.split_member_ids));
  } else if (splitType === 3) {
    const customList = [];
    Object.entries(expenseForm.value.custom_amounts).forEach(([userId, amount]) => {
      const numeric = Number(amount || 0);
      if (numeric > 0) {
        customList.push({ user_id: Number(userId), share_amount: numeric });
      }
    });
    formData.append('custom_splits', JSON.stringify(customList));
  }

  if (billFile.value) {
    formData.append('bill_image', billFile.value);
  }
  if (expenseForm.value.remove_bill) {
    formData.append('remove_bill', '1');
  }

  try {
    const url = isEditing.value ? `/expenses/update/${expenseForm.value.id}` : '/expenses/store';
    const response = await apiClient.post(url, formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    if (response.data?.status === 'success') {
      const wasEditing = isEditing.value;
      closeFormModal();
      showBanner(response.data.message);
      await fetchExpenses(wasEditing ? pagination.value.current_page : 1);
    }
  } catch (error) {
    if (!isEditing.value && !error.response) {
      try {
        await queueCurrentExpenseOffline();
      } catch {
        modalError.value = 'Network unavailable and offline save failed.';
      }
      return;
    }

    const serverErrors = error.response?.data?.errors;
    if (serverErrors) {
      const mapped = {};
      Object.keys(serverErrors).forEach((key) => {
        mapped[key] = serverErrors[key][0];
      });
      fieldErrors.value = mapped;
    }
    modalError.value = error.response?.data?.message || 'Unable to save expense.';
  } finally {
    submitting.value = false;
  }
};

const clearCategoryFieldError = (field) => {
  if (categoryFieldErrors.value[field]) {
    const next = { ...categoryFieldErrors.value };
    delete next[field];
    categoryFieldErrors.value = next;
  }
};

const openCategoryModal = () => {
  categoryError.value = '';
  categoryFieldErrors.value = {};
  categoryForm.value = defaultCategoryForm();
  showCategoryModal.value = true;
};

const closeCategoryModal = () => {
  showCategoryModal.value = false;
  categoryError.value = '';
  categoryFieldErrors.value = {};
  categoryForm.value = defaultCategoryForm();
};

const resetCategoryForm = () => {
  categoryError.value = '';
  categoryFieldErrors.value = {};
  categoryForm.value = defaultCategoryForm();
};

const editCategory = (category) => {
  categoryError.value = '';
  categoryFieldErrors.value = {};
  categoryForm.value = {
    id: category.id,
    name: category.name,
    icon: category.icon || '',
    color_code: category.color_code || '#0EA5E9',
    category_type: String(category.category_type || 1),
  };
};

const submitCategoryForm = async () => {
  categoryError.value = '';
  categoryFieldErrors.value = {};
  if (!String(categoryForm.value.name || '').trim()) {
    categoryFieldErrors.value = { name: 'Category name is required.' };
    return;
  }

  categorySubmitting.value = true;
  const payload = {
    name: String(categoryForm.value.name).trim(),
    icon: String(categoryForm.value.icon || '').trim() || null,
    color_code: categoryForm.value.color_code || '#0EA5E9',
    category_type: Number(categoryForm.value.category_type || 1),
  };

  try {
    const response = categoryForm.value.id
      ? await apiClient.post(`/expenses/categories/update/${categoryForm.value.id}`, payload)
      : await apiClient.post('/expenses/categories/store', payload);

    if (response.data?.status === 'success') {
      showBanner(response.data.message);
      resetCategoryForm();
      await fetchExpenses(pagination.value.current_page);
    }
  } catch (error) {
    const serverErrors = error.response?.data?.errors;
    if (serverErrors) {
      const mapped = {};
      Object.keys(serverErrors).forEach((key) => {
        mapped[key] = serverErrors[key][0];
      });
      categoryFieldErrors.value = mapped;
    }
    categoryError.value = error.response?.data?.message || 'Unable to save category.';
  } finally {
    categorySubmitting.value = false;
  }
};

const deleteCategory = async (category) => {
  categoryError.value = '';
  categorySubmitting.value = true;
  try {
    const response = await apiClient.post(`/expenses/categories/delete/${category.id}`);
    if (response.data?.status === 'success') {
      showBanner(response.data.message);
      await fetchExpenses(pagination.value.current_page);
    }
  } catch (error) {
    categoryError.value = error.response?.data?.message || 'Unable to delete category.';
  } finally {
    categorySubmitting.value = false;
  }
};

const openSplitModal = (row) => {
  selectedExpense.value = row;
  showSplitModal.value = true;
};

const closeSplitModal = () => {
  showSplitModal.value = false;
  selectedExpense.value = null;
};

const openReceiptModal = (row) => {
  selectedExpense.value = row;
  showReceiptModal.value = true;
};

const closeReceiptModal = () => {
  showReceiptModal.value = false;
  selectedExpense.value = null;
};

const openDeleteModal = (row) => {
  deleteTarget.value = row;
  showDeleteModal.value = true;
};

const closeDeleteModal = () => {
  showDeleteModal.value = false;
  deleteTarget.value = null;
};

const confirmDeleteExpense = async () => {
  if (!deleteTarget.value) return;
  submitting.value = true;
  try {
    const response = await apiClient.post(`/expenses/delete/${deleteTarget.value.id}`);
    if (response.data?.status === 'success') {
      closeDeleteModal();
      showBanner(response.data.message);
      const nextPage = expenses.value.length === 1 && pagination.value.current_page > 1
        ? pagination.value.current_page - 1
        : pagination.value.current_page;
      await fetchExpenses(nextPage);
    }
  } catch (error) {
    closeDeleteModal();
    showBanner(error.response?.data?.message || 'Failed to delete expense.', 'error');
  } finally {
    submitting.value = false;
  }
};

const handleExpensesSynced = async (event) => {
  await loadPendingQueue();
  if (event?.detail?.syncedCount > 0 && navigator.onLine) {
    await fetchExpenses(1);
  }
};

const handleQueueUpdated = () => {
  loadPendingQueue();
};

onMounted(() => {
  loadPendingQueue();
  fetchExpenses(1);
  window.addEventListener('flat-kharch:expenses-synced', handleExpensesSynced);
  window.addEventListener('flat-kharch:offline-queue-updated', handleQueueUpdated);
});

onUnmounted(() => {
  window.removeEventListener('flat-kharch:expenses-synced', handleExpensesSynced);
  window.removeEventListener('flat-kharch:offline-queue-updated', handleQueueUpdated);
});
</script>
