<template>
  <AppLayout>
    <div class="space-y-5">
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Petty Cash Drawer</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Cash Advances
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Issue drawer cash, log bills &amp; reconcile returned balances
          </p>
        </div>

        <button
          v-if="canAddAdvance"
          @click="openIssueModal"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
          <Plus class="w-4 h-4 stroke-[2.5]" />
          <span>Issue Advance</span>
        </button>
      </div>

      <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Open Advances</span>
            <Clock class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
              {{ summary.open_advances_count }}
            </span>
            <span class="block text-[11px] font-semibold text-[#047857] mt-1">
              Pending: {{ formatRupee(summary.pending_with_members) }}
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Total Issued</span>
            <HandCoins class="w-4 h-4 text-sky-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums leading-tight block">
              {{ formatRupee(summary.total_issued_amount) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              Spent: {{ formatRupee(summary.total_spend_amount) }}
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Returned Cash</span>
            <Undo2 class="w-4 h-4 text-emerald-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-emerald-600 tabular-nums leading-tight block">
              {{ formatRupee(summary.total_returned_amount) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              Back in drawer
            </span>
          </div>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Reimburse Due</span>
            <ArrowUpRight class="w-4 h-4 text-rose-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-rose-600 tabular-nums leading-tight block">
              {{ formatRupee(summary.total_reimbursement_due) }}
            </span>
            <span class="block text-[11px] font-medium text-slate-500 mt-1">
              Payable to flatmates
            </span>
          </div>
        </div>
      </div>

      <div class="fk-card overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col md:flex-row md:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <select
              v-model="statusFilter"
              @change="fetchAdvances(1)"
              aria-label="Filter by status"
              class="w-full sm:w-44 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Status</option>
              <option value="1">Issued</option>
              <option value="2">Partially Settled</option>
              <option value="3">Fully Settled</option>
            </select>

            <select
              v-model="poolFilter"
              @change="fetchAdvances(1)"
              aria-label="Filter by monthly pool"
              class="w-full sm:w-48 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Monthly Pools</option>
              <option v-for="pool in pools" :key="pool.id" :value="String(pool.id)">
                {{ pool.pool_code }} ({{ pool.month_name }} {{ pool.target_year }})
              </option>
            </select>
          </div>

          <div class="relative w-full md:w-64 md:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              @input="debouncedFetchAdvances"
              type="text"
              placeholder="Search code, flatmate, purpose, notes"
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            />
          </div>
        </div>

        <div v-if="loading" class="p-10 text-center text-slate-500 text-xs flex flex-col items-center gap-2">
          <Loader2 class="w-6 h-6 animate-spin text-sky-500" />
          <span>Loading cash advances...</span>
        </div>

        <div v-else-if="advances.length === 0" class="p-10 text-center">
          <div class="w-12 h-12 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0] flex items-center justify-center mx-auto text-slate-400 mb-3">
            <HandCoins class="w-6 h-6" />
          </div>
          <p class="text-sm font-bold text-slate-800">No cash advances found</p>
          <p class="text-xs text-slate-500 mt-1">Issue a drawer advance when a flatmate goes shopping.</p>
        </div>

        <div v-else>
          <div class="md:hidden divide-y divide-[#EEF2F5]">
            <div v-for="(row, index) in advances" :key="row.id" class="p-4 space-y-3">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5">
                    <span class="text-[10px] font-bold text-slate-400">#{{ rowIndex(index) }}</span>
                    <span class="text-xs font-extrabold text-slate-900">{{ row.advance_code }}</span>
                  </div>
                  <p class="text-sm font-bold text-slate-800 mt-0.5 truncate">{{ row.member_name }}</p>
                  <p class="text-[11px] text-slate-500 truncate">{{ row.purpose }}</p>
                </div>

                <span
                  class="px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                  :class="statusBadgeClass(row.advance_status)"
                >
                  {{ row.advance_status_label }}
                </span>
              </div>

              <div class="grid grid-cols-3 gap-2 p-2.5 rounded-xl bg-[#F8FAFC] border border-[#EEF2F5] text-[11px]">
                <div>
                  <span class="block text-slate-400 font-medium">Issued</span>
                  <span class="font-extrabold text-slate-900 tabular-nums">{{ formatRupee(row.advance_amount) }}</span>
                </div>
                <div>
                  <span class="block text-slate-400 font-medium">Spent</span>
                  <span class="font-bold text-slate-800 tabular-nums">{{ formatRupee(row.settled_spend_amount) }}</span>
                </div>
                <div>
                  <span class="block text-slate-400 font-medium">{{ row.reimbursement_due > 0 ? 'Reimburse' : 'Returned' }}</span>
                  <span
                    class="font-extrabold tabular-nums"
                    :class="row.reimbursement_due > 0 ? 'text-rose-600' : 'text-emerald-600'"
                  >
                    {{ row.reimbursement_due > 0 ? formatRupee(row.reimbursement_due) : formatRupee(row.unspent_returned_amount) }}
                  </span>
                </div>
              </div>

              <div class="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                <span>{{ formatDate(row.issued_date) }} • {{ row.pool_code }}</span>
                <div class="flex items-center gap-1.5">
                  <button
                    v-if="canEditAdvance"
                    @click="openSettleModal(row)"
                    class="px-2.5 py-1.5 rounded-xl bg-[#DCFCE7] text-[#15803D] font-bold text-[11px] cursor-pointer"
                  >
                    Settle
                  </button>
                  <button
                    v-if="canEditAdvance"
                    @click="openEditModal(row)"
                    aria-label="Edit Advance"
                    class="p-1.5 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-700 cursor-pointer"
                  >
                    <Pencil class="w-3.5 h-3.5" />
                  </button>
                  <button
                    v-if="canDeleteAdvance"
                    @click="openDeleteModal(row)"
                    aria-label="Delete Advance"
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
                  <th class="py-3.5 px-4">Code</th>
                  <th class="py-3.5 px-4">Flatmate</th>
                  <th class="py-3.5 px-4">Purpose</th>
                  <th class="py-3.5 px-4">Pool</th>
                  <th class="py-3.5 px-4 text-right">Issued</th>
                  <th class="py-3.5 px-4 text-right">Spent</th>
                  <th class="py-3.5 px-4 text-right">Return / Due</th>
                  <th class="py-3.5 px-4 text-center">Status</th>
                  <th class="py-3.5 px-4 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#EEF2F5] text-xs">
                <tr v-for="(row, index) in advances" :key="row.id" class="hover:bg-[#F8FAFC] transition">
                  <td class="py-3.5 px-4 text-center text-slate-400 font-semibold">
                    {{ rowIndex(index) }}
                  </td>
                  <td class="py-3.5 px-4">
                    <div class="font-bold text-slate-900">{{ row.advance_code }}</div>
                    <div class="text-[11px] text-slate-400">{{ formatDate(row.issued_date) }}</div>
                  </td>
                  <td class="py-3.5 px-4 font-semibold text-slate-800">{{ row.member_name }}</td>
                  <td class="py-3.5 px-4 text-slate-600 max-w-[200px] truncate">{{ row.purpose }}</td>
                  <td class="py-3.5 px-4 text-slate-600">{{ row.pool_code }}</td>
                  <td class="py-3.5 px-4 text-right font-extrabold text-slate-900 tabular-nums">
                    {{ formatRupee(row.advance_amount) }}
                  </td>
                  <td class="py-3.5 px-4 text-right font-semibold text-slate-700 tabular-nums">
                    {{ formatRupee(row.settled_spend_amount) }}
                  </td>
                  <td class="py-3.5 px-4 text-right tabular-nums">
                    <span v-if="row.reimbursement_due > 0" class="font-extrabold text-rose-600">
                      +{{ formatRupee(row.reimbursement_due) }} due
                    </span>
                    <span v-else class="font-bold text-emerald-600">
                      {{ formatRupee(row.unspent_returned_amount) }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <span
                      class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold whitespace-nowrap"
                      :class="statusBadgeClass(row.advance_status)"
                    >
                      {{ row.advance_status_label }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4">
                    <div class="flex items-center justify-center gap-1.5">
                      <button
                        v-if="canEditAdvance"
                        @click="openSettleModal(row)"
                        title="Settle Advance"
                        class="p-2 rounded-xl bg-[#DCFCE7] hover:bg-[#BBF7D0] text-[#15803D] transition cursor-pointer"
                      >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canEditAdvance"
                        @click="openEditModal(row)"
                        title="Edit Advance"
                        class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 transition cursor-pointer"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canDeleteAdvance"
                        @click="openDeleteModal(row)"
                        title="Delete Advance"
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
              @click="fetchAdvances(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="pageNum in visiblePages"
              :key="pageNum"
              @click="fetchAdvances(pageNum)"
              class="min-w-[32px] h-8 px-2 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="pageNum === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-100'"
            >
              {{ pageNum }}
            </button>

            <button
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchAdvances(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] font-semibold text-slate-700 disabled:opacity-40 disabled:cursor-not-allowed hover:bg-slate-100 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Issue / Edit Advance Modal -->
      <div
        v-if="showFormModal"
        @click.self="closeFormModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-lg font-extrabold text-slate-900">
              {{ isEditing ? 'Edit Cash Advance' : 'Issue Cash Advance' }}
            </h2>
            <button @click="closeFormModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
            {{ modalError }}
          </div>

          <form @submit.prevent="submitAdvanceForm" class="space-y-4">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Flatmate <span class="text-rose-500">*</span>
              </label>
              <select
                v-model="advanceForm.user_id"
                @change="clearFieldError('user_id')"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="">-</option>
                <option v-for="member in members" :key="member.id" :value="String(member.id)">
                  {{ member.name }}
                </option>
              </select>
              <p v-if="fieldErrors.user_id" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.user_id }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Advance Amount (₹) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="advanceForm.advance_amount"
                  @input="clearFieldError('advance_amount')"
                  type="number"
                  step="0.01"
                  min="0.01"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="fieldErrors.advance_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.advance_amount }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Issued Date <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="advanceForm.issued_date"
                  @input="clearFieldError('issued_date')"
                  type="date"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="fieldErrors.issued_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.issued_date }}</p>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Purpose <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="advanceForm.purpose"
                @input="clearFieldError('purpose')"
                type="text"
                maxlength="255"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="fieldErrors.purpose" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.purpose }}</p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Monthly Pool Cycle
              </label>
              <select
                v-model="advanceForm.monthly_pool_id"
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

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Notes
              </label>
              <textarea
                v-model="advanceForm.notes"
                @input="clearFieldError('notes')"
                rows="2"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
              ></textarea>
              <p v-if="fieldErrors.notes" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.notes }}</p>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2">
              <button
                type="button"
                @click="closeFormModal"
                class="px-4 py-2.5 rounded-xl bg-[#F5F7F8] hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer"
              >
                <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                <span>{{ submitting ? 'Please wait...' : (isEditing ? 'Save Changes' : 'Issue Advance') }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Settle / Reconcile Modal -->
      <div
        v-if="showSettleModal"
        @click.self="closeSettleModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <div>
              <h2 class="text-lg font-extrabold text-slate-900">Settle Cash Advance</h2>
              <p class="text-xs text-slate-500 mt-0.5">
                {{ settleForm.advance_code }} • {{ settleForm.member_name }}
              </p>
            </div>
            <button @click="closeSettleModal" class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer" aria-label="Close modal">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
            {{ modalError }}
          </div>

          <form @submit.prevent="submitSettleForm" class="space-y-4">
            <div class="p-3.5 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] flex items-center justify-between text-xs">
              <span class="font-semibold text-slate-500">Issued from Drawer</span>
              <span class="text-base font-extrabold text-slate-900 tabular-nums">
                {{ formatRupee(settleForm.advance_amount) }}
              </span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Actual Spend (₹) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="settleForm.settled_spend_amount"
                  @input="handleSpendInput"
                  type="number"
                  step="0.01"
                  min="0"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="fieldErrors.settled_spend_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.settled_spend_amount }}</p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Returned Cash (₹) <span class="text-rose-500">*</span>
                </label>
                <input
                  v-model="settleForm.unspent_returned_amount"
                  @input="clearFieldError('unspent_returned_amount')"
                  :disabled="settlePreview.expectedReturn <= 0"
                  type="number"
                  step="0.01"
                  min="0"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white disabled:opacity-50"
                />
                <p v-if="fieldErrors.unspent_returned_amount" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.unspent_returned_amount }}</p>
              </div>
            </div>

            <div v-if="settlePreview.expectedReturn > 0" class="space-y-1.5">
              <div class="flex items-center justify-between text-[11px]">
                <span class="font-semibold text-slate-500">Quick return slider</span>
                <button
                  type="button"
                  @click="settleForm.unspent_returned_amount = settlePreview.expectedReturn"
                  class="font-bold text-sky-600 hover:underline cursor-pointer"
                >
                  Return full {{ formatRupee(settlePreview.expectedReturn) }}
                </button>
              </div>
              <input
                v-model.number="settleForm.unspent_returned_amount"
                type="range"
                min="0"
                :max="settlePreview.expectedReturn"
                step="1"
                class="w-full accent-emerald-600 cursor-pointer"
              />
            </div>

            <div
              class="p-3.5 rounded-2xl border text-xs flex items-center justify-between gap-2"
              :class="settlePreview.reimbursementDue > 0
                ? 'bg-rose-50 border-rose-200 text-rose-700'
                : (settlePreview.pendingAfter > 0
                  ? 'bg-amber-50 border-amber-200 text-amber-800'
                  : 'bg-[#DCFCE7] border-emerald-200 text-[#065F46]')"
            >
              <span class="font-bold">{{ settlePreview.label }}</span>
              <span class="text-sm font-extrabold tabular-nums">{{ formatRupee(settlePreview.amount) }}</span>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Settlement Date <span class="text-rose-500">*</span>
              </label>
              <input
                v-model="settleForm.settled_date"
                @input="clearFieldError('settled_date')"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="fieldErrors.settled_date" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.settled_date }}</p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Bill / Remarks
              </label>
              <textarea
                v-model="settleForm.notes"
                @input="clearFieldError('notes')"
                rows="2"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white resize-none"
              ></textarea>
              <p v-if="fieldErrors.notes" class="text-[11px] font-semibold text-rose-600 mt-1">{{ fieldErrors.notes }}</p>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2">
              <button
                type="button"
                @click="closeSettleModal"
                class="px-4 py-2.5 rounded-xl bg-[#F5F7F8] hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer"
              >
                <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                <span>{{ submitting ? 'Please wait...' : 'Save Settlement' }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Delete Confirmation Modal -->
      <div
        v-if="showDeleteModal"
        @click.self="closeDeleteModal"
        class="fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-[2px] flex items-center justify-center p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-[24px] w-full max-w-sm p-6 shadow-2xl fk-animate-up">
          <div class="w-11 h-11 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mb-3.5">
            <Trash2 class="w-5 h-5" />
          </div>
          <h3 class="text-base font-extrabold text-slate-900">Delete Cash Advance?</h3>
          <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
            Remove <strong class="text-slate-800">{{ deleteTarget?.advance_code }}</strong> for
            <strong class="text-slate-800">{{ deleteTarget?.member_name }}</strong>?
          </p>

          <div class="flex items-center justify-end gap-2.5 mt-5">
            <button
              type="button"
              @click="closeDeleteModal"
              class="px-4 py-2 rounded-xl bg-[#F5F7F8] hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="button"
              :disabled="submitting"
              @click="confirmDeleteAdvance"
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
import { ref, computed, onMounted } from 'vue';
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
  Clock,
  HandCoins,
  Undo2,
  ArrowUpRight,
  CheckCircle2,
  Pencil,
  Trash2,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const canAddAdvance = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('cash-advance add'));
const canEditAdvance = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('cash-advance edit'));
const canDeleteAdvance = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('cash-advance delete'));

const loading = ref(true);
const submitting = ref(false);
const advances = ref([]);
const members = ref([]);
const pools = ref([]);
const summary = ref({
  total_records: 0,
  open_advances_count: 0,
  total_issued_amount: 0,
  total_spend_amount: 0,
  total_returned_amount: 0,
  total_reimbursement_due: 0,
  pending_with_members: 0,
});
const pagination = ref({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const searchQuery = ref('');
const statusFilter = ref('0');
const poolFilter = ref('0');
const modalError = ref('');
const fieldErrors = ref({});

const showFormModal = ref(false);
const isEditing = ref(false);
const showSettleModal = ref(false);
const showDeleteModal = ref(false);
const deleteTarget = ref(null);

const todayDate = () => new Date().toISOString().slice(0, 10);

const defaultAdvanceForm = () => ({
  id: null,
  user_id: '',
  monthly_pool_id: '',
  advance_amount: '',
  purpose: '',
  issued_date: todayDate(),
  notes: '',
});

const defaultSettleForm = () => ({
  id: null,
  advance_code: '',
  member_name: '',
  advance_amount: 0,
  settled_spend_amount: 0,
  unspent_returned_amount: 0,
  settled_date: todayDate(),
  notes: '',
});

const advanceForm = ref(defaultAdvanceForm());
const settleForm = ref(defaultSettleForm());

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

const settlePreview = computed(() => {
  const advance = Number(settleForm.value.advance_amount || 0);
  const spend = Math.max(0, Number(settleForm.value.settled_spend_amount || 0));
  const returned = Math.max(0, Number(settleForm.value.unspent_returned_amount || 0));

  if (spend >= advance) {
    const due = Number((spend - advance).toFixed(2));
    return {
      expectedReturn: 0,
      reimbursementDue: due,
      pendingAfter: 0,
      label: due > 0 ? 'Reimburse to flatmate' : 'Exact match — Fully Settled',
      amount: due,
    };
  }

  const expectedReturn = Number((advance - spend).toFixed(2));
  const pendingAfter = Number(Math.max(0, expectedReturn - returned).toFixed(2));

  return {
    expectedReturn,
    reimbursementDue: 0,
    pendingAfter,
    label: pendingAfter > 0 ? 'Remaining balance with flatmate' : 'Balanced — Fully Settled',
    amount: pendingAfter > 0 ? pendingAfter : returned,
  };
});

const rowIndex = (index) => ((pagination.value.current_page - 1) * pagination.value.per_page) + index + 1;

const statusBadgeClass = (status) => {
  if (status === 3) return 'bg-[#DCFCE7] text-[#15803D]';
  if (status === 2) return 'bg-amber-100 text-amber-700';
  return 'bg-sky-100 text-sky-700';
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
const debouncedFetchAdvances = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => fetchAdvances(1), 300);
};

const fetchAdvances = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/cash-advances', {
        page,
        per_page: pagination.value.per_page,
        search: searchQuery.value,
        advance_status: Number(statusFilter.value) || undefined,
        monthly_pool_id: Number(poolFilter.value) || undefined,
      });

    if (response.data?.status === 'success') {
      const payload = response.data.data;
      advances.value = payload.advances;
      summary.value = payload.summary;
      members.value = payload.members || [];
      pools.value = payload.pools || [];
      pagination.value = payload.pagination;
    }
  } catch (error) {
    showBanner(error.response?.data?.message || 'Failed to load cash advances.', 'error');
  } finally {
    loading.value = false;
  }
};

const activePoolId = () => {
  const ongoing = pools.value.find((pool) => Number(pool.pool_status) === 1);
  return ongoing ? String(ongoing.id) : '';
};

const openIssueModal = () => {
  resetErrors();
  isEditing.value = false;
  advanceForm.value = {
    ...defaultAdvanceForm(),
    monthly_pool_id: activePoolId(),
  };
  showFormModal.value = true;
};

const openEditModal = (row) => {
  resetErrors();
  isEditing.value = true;
  advanceForm.value = {
    id: row.id,
    user_id: String(row.user_id),
    monthly_pool_id: row.monthly_pool_id ? String(row.monthly_pool_id) : '',
    advance_amount: row.advance_amount,
    purpose: row.purpose === '-' ? '' : row.purpose,
    issued_date: row.issued_date === '-' ? todayDate() : row.issued_date,
    notes: row.notes || '',
  };
  showFormModal.value = true;
};

const closeFormModal = () => {
  showFormModal.value = false;
  isEditing.value = false;
  advanceForm.value = defaultAdvanceForm();
  resetErrors();
};

const validateAdvanceForm = () => {
  const errors = {};
  if (!advanceForm.value.user_id) errors.user_id = 'Please select a flatmate.';
  if (!advanceForm.value.advance_amount || Number(advanceForm.value.advance_amount) <= 0) {
    errors.advance_amount = 'Enter a valid amount greater than 0.';
  }
  if (!advanceForm.value.issued_date) errors.issued_date = 'Please select an issued date.';
  if (!String(advanceForm.value.purpose || '').trim()) errors.purpose = 'Purpose is required.';
  fieldErrors.value = errors;
  return Object.keys(errors).length === 0;
};

const submitAdvanceForm = async () => {
  modalError.value = '';
  if (!validateAdvanceForm()) return;

  submitting.value = true;
  const payload = {
    user_id: Number(advanceForm.value.user_id),
    monthly_pool_id: advanceForm.value.monthly_pool_id ? Number(advanceForm.value.monthly_pool_id) : null,
    advance_amount: Number(advanceForm.value.advance_amount),
    purpose: String(advanceForm.value.purpose).trim(),
    issued_date: advanceForm.value.issued_date,
    notes: String(advanceForm.value.notes || '').trim() || null,
  };

  try {
    const response = isEditing.value
      ? await apiClient.post(`/cash-advances/update/${advanceForm.value.id}`, payload)
      : await apiClient.post('/cash-advances/store', payload);

    if (response.data?.status === 'success') {
      closeFormModal();
      showBanner(response.data.message);
      await fetchAdvances(isEditing.value ? pagination.value.current_page : 1);
    }
  } catch (error) {
    const serverErrors = error.response?.data?.errors;
    if (serverErrors) {
      const mappedErrors = {};
      Object.keys(serverErrors).forEach((key) => {
        mappedErrors[key] = serverErrors[key][0];
      });
      fieldErrors.value = mappedErrors;
    }
    modalError.value = error.response?.data?.message || 'Unable to save cash advance.';
  } finally {
    submitting.value = false;
  }
};

const openSettleModal = (row) => {
  resetErrors();
  settleForm.value = {
    id: row.id,
    advance_code: row.advance_code,
    member_name: row.member_name,
    advance_amount: row.advance_amount,
    settled_spend_amount: row.settled_spend_amount,
    unspent_returned_amount: row.unspent_returned_amount,
    settled_date: row.settled_date || todayDate(),
    notes: row.notes || '',
  };
  showSettleModal.value = true;
};

const closeSettleModal = () => {
  showSettleModal.value = false;
  settleForm.value = defaultSettleForm();
  resetErrors();
};

const handleSpendInput = () => {
  clearFieldError('settled_spend_amount');
  clearFieldError('unspent_returned_amount');
  const advance = Number(settleForm.value.advance_amount || 0);
  const spend = Number(settleForm.value.settled_spend_amount || 0);
  if (spend >= advance) {
    settleForm.value.unspent_returned_amount = 0;
  } else {
    const maxReturn = Number((advance - Math.max(0, spend)).toFixed(2));
    if (Number(settleForm.value.unspent_returned_amount || 0) > maxReturn) {
      settleForm.value.unspent_returned_amount = maxReturn;
    }
  }
};

const submitSettleForm = async () => {
  modalError.value = '';
  const errors = {};
  const spend = Number(settleForm.value.settled_spend_amount);
  const returned = Number(settleForm.value.unspent_returned_amount);

  const advanceAmount = Number(settleForm.value.advance_amount || 0);
  const expectedReturn = Math.max(0, Number((advanceAmount - spend).toFixed(2)));

  if (Number.isNaN(spend) || spend < 0) errors.settled_spend_amount = 'Spend amount cannot be negative.';
  if (Number.isNaN(returned) || returned < 0) errors.unspent_returned_amount = 'Returned cash cannot be negative.';
  if (!Number.isNaN(spend) && !Number.isNaN(returned)) {
    if (spend >= advanceAmount && returned > 0) {
      errors.unspent_returned_amount = 'Returned cash must be zero when spend covers or exceeds advance.';
    } else if (spend < advanceAmount && returned > expectedReturn) {
      errors.unspent_returned_amount = `Returned cash cannot exceed ${formatRupee(expectedReturn)}.`;
    }
  }
  if (!settleForm.value.settled_date) errors.settled_date = 'Please select a settlement date.';

  fieldErrors.value = errors;
  if (Object.keys(errors).length > 0) return;

  submitting.value = true;
  try {
    const response = await apiClient.post(`/cash-advances/${settleForm.value.id}/settle`, {
      settled_spend_amount: spend,
      unspent_returned_amount: returned,
      settled_date: settleForm.value.settled_date,
      notes: String(settleForm.value.notes || '').trim() || null,
    });

    if (response.data?.status === 'success') {
      closeSettleModal();
      showBanner(response.data.message);
      await fetchAdvances(pagination.value.current_page);
    }
  } catch (error) {
    const serverErrors = error.response?.data?.errors;
    if (serverErrors) {
      const mappedErrors = {};
      Object.keys(serverErrors).forEach((key) => {
        mappedErrors[key] = serverErrors[key][0];
      });
      fieldErrors.value = mappedErrors;
    }
    modalError.value = error.response?.data?.message || 'Unable to save settlement.';
  } finally {
    submitting.value = false;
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

const confirmDeleteAdvance = async () => {
  if (!deleteTarget.value) return;
  submitting.value = true;
  try {
    const response = await apiClient.post(`/cash-advances/delete/${deleteTarget.value.id}`);
    if (response.data?.status === 'success') {
      closeDeleteModal();
      showBanner(response.data.message);
      const nextPage = advances.value.length === 1 && pagination.value.current_page > 1
        ? pagination.value.current_page - 1
        : pagination.value.current_page;
      await fetchAdvances(nextPage);
    }
  } catch (error) {
    closeDeleteModal();
    showBanner(error.response?.data?.message || 'Failed to delete cash advance.', 'error');
  } finally {
    submitting.value = false;
  }
};

onMounted(() => {
  fetchAdvances(1);
});
</script>
