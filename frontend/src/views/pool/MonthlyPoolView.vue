<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Hero Header -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Central Fund &amp; Reserves</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Monthly Pool
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Track monthly contributions, cash reserves &amp; member ledgers
          </p>
        </div>

        <button
          v-if="canAddPool"
          @click="openCreateModal"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
          <Plus class="w-4 h-4 stroke-[2.5]" />
          <span>Create Monthly Pool</span>
        </button>
      </div>

      <!-- Active Pool Summary KPI Cards -->
      <div v-if="activeSummary" class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <!-- Active Pool Target (Light Green Highlight Card!) -->
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">{{ activeSummary.pool.month_name }} {{ activeSummary.pool.target_year }}</span>
            <span class="px-2 py-0.5 rounded-full bg-white/80 text-[#065F46] text-[10px] font-extrabold shrink-0">
              Ongoing
            </span>
          </div>
          <div class="mt-2.5">
            <span class="text-[22px] sm:text-[26px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
              {{ formatRupee(activeSummary.total_target) }}
            </span>
            <span class="block text-[11px] font-semibold text-[#047857] mt-1">
              Target pool • {{ activeSummary.pool.pool_code }}
            </span>
          </div>
        </div>

        <!-- Deposited -->
        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Deposited</span>
            <CheckCircle2 class="w-4 h-4 text-emerald-500 shrink-0" />
          </div>
          <div class="mt-2.5 flex items-baseline justify-between gap-1 mb-2">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums leading-tight">
              {{ formatRupee(activeSummary.total_collected) }}
            </span>
            <span class="text-[11px] font-extrabold text-emerald-600">{{ activeSummary.percentage }}%</span>
          </div>
          <div class="w-full h-1.5 rounded-full bg-[#ECF1F4] overflow-hidden">
            <div
              class="h-full rounded-full bg-gradient-to-r from-[#4ADE80] to-[#16A34A] transition-all duration-500"
              :style="{ width: activeSummary.percentage + '%' }"
            ></div>
          </div>
          <span class="block text-[11px] text-slate-500 font-medium mt-1.5">
            {{ activeSummary.paid_count }} / {{ activeSummary.total_members }} paid
          </span>
        </div>

        <!-- Pending -->
        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
            <span class="truncate">Pending</span>
            <Clock class="w-4 h-4 text-amber-500 shrink-0" />
          </div>
          <div class="mt-2.5">
            <span class="text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums leading-tight block">
              {{ formatRupee(activeSummary.remaining_target) }}
            </span>
            <span class="inline-block text-[10px] px-2 py-0.5 rounded-full bg-amber-100 text-amber-700 font-bold mt-2">
              {{ activeSummary.pending_count + activeSummary.partial_count }} Roommates
            </span>
          </div>
        </div>

        <!-- Per Flatmate Share -->
        <div class="fk-card fk-card-hover p-4 sm:p-5 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between text-xs font-semibold text-slate-500">
              <span class="truncate">Per Member</span>
              <Users class="w-4 h-4 text-sky-500 shrink-0" />
            </div>
            <span class="text-[20px] sm:text-[24px] font-extrabold text-slate-900 tabular-nums leading-tight block mt-2.5">
              {{ formatRupee(activeSummary.pool.target_amount_per_member) }}
            </span>
          </div>
          <button
            @click="openLedgerModal(activeSummary.pool.id)"
            class="mt-2 w-full py-1.5 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-200/80 text-sky-700 text-[11px] font-bold transition cursor-pointer"
          >
            Open Ledger
          </button>
        </div>
      </div>

      <!-- Search & Cycles Section -->
      <div class="fk-card overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h2 class="text-[16px] font-extrabold text-slate-900 tracking-tight">Pool Cycles</h2>
            <p class="text-xs text-slate-500 mt-0.5">
              Open Member Ledger to record deposits or send WhatsApp reminders
            </p>
          </div>

          <div class="relative w-full sm:w-64 sm:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
            <input
              v-model="searchQuery"
              @input="debouncedFetchPools"
              type="text"
              placeholder="Search..."
              class="w-full pl-10 pr-4 py-2.5 fk-input text-xs"
            />
          </div>
        </div>

        <div v-if="loading" class="py-12 flex flex-col items-center justify-center text-slate-500">
          <Loader2 class="w-7 h-7 animate-spin text-sky-500 mb-2" />
          <span class="text-xs font-semibold">Loading monthly pools...</span>
        </div>

        <div v-else-if="pools.length === 0" class="py-12 text-center text-slate-500 text-xs font-medium">
          No monthly pool cycles found.
        </div>

        <template v-else>
          <!-- Mobile Friendly Card List (md:hidden) -->
          <div class="md:hidden divide-y divide-[#EEF2F5]">
            <div v-for="pool in pools" :key="'m-' + pool.id" class="p-4 space-y-3">
              <div class="flex items-start justify-between gap-3">
                <div>
                  <h3 class="text-[15px] font-extrabold text-slate-900">
                    {{ pool.month_name }} {{ pool.target_year }}
                  </h3>
                  <p class="text-[11px] font-medium text-slate-500 mt-0.5">
                    {{ pool.pool_code }} • {{ formatRupee(pool.target_amount_per_member) }} / member
                  </p>
                </div>
                <span
                  class="px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                  :class="pool.pool_status === 1
                    ? 'bg-[#DCFCE7] text-[#15803D]'
                    : 'bg-rose-100 text-rose-700'"
                >
                  {{ pool.pool_status_label }}
                </span>
              </div>

              <div>
                <div class="flex items-center justify-between text-[11px] mb-1.5">
                  <span class="font-bold text-slate-800 tabular-nums">
                    {{ formatRupee(pool.total_collected) }} / {{ formatRupee(pool.total_target_amount) }}
                  </span>
                  <span class="font-bold text-emerald-600 tabular-nums">{{ pool.percentage }}%</span>
                </div>
                <div class="w-full h-2 rounded-full bg-[#ECF1F4] overflow-hidden">
                  <div
                    class="h-full rounded-full bg-gradient-to-r from-[#4ADE80] to-[#16A34A]"
                    :style="{ width: pool.percentage + '%' }"
                  ></div>
                </div>
              </div>

              <div class="flex items-center gap-2 pt-1">
                <button
                  @click="openLedgerModal(pool.id)"
                  class="flex-1 py-2 px-3 rounded-xl bg-sky-50 hover:bg-sky-100 border border-sky-200/80 text-sky-700 text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
                >
                  <Users class="w-3.5 h-3.5" />
                  <span>Ledger</span>
                </button>
                <button
                  v-if="canEditPool && pool.pool_status === 1"
                  @click="openClosePoolModal(pool)"
                  class="p-2 rounded-xl bg-emerald-50 border border-emerald-200/80 text-emerald-700 cursor-pointer"
                  aria-label="Close and Rollover Pool"
                >
                  <ArrowRightLeft class="w-4 h-4" />
                </button>
                <button
                  v-if="canEditPool"
                  @click="openEditModal(pool)"
                  class="p-2 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-700 cursor-pointer"
                  aria-label="Edit Pool"
                >
                  <Pencil class="w-4 h-4" />
                </button>
                <button
                  v-if="canDeletePool"
                  @click="confirmDeletePool(pool)"
                  class="p-2 rounded-xl bg-rose-50 border border-rose-200/80 text-rose-600 cursor-pointer"
                  aria-label="Delete Pool"
                >
                  <Trash2 class="w-4 h-4" />
                </button>
              </div>
            </div>
          </div>

          <!-- Desktop Table View (hidden md:block) -->
          <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="border-b border-[#E6ECF0] text-[11px] uppercase tracking-wider text-slate-500 bg-[#F8FAFC]">
                  <th class="py-3.5 px-4 text-center w-12">#</th>
                  <th class="py-3.5 px-4">Pool Code</th>
                  <th class="py-3.5 px-4">Month / Year</th>
                  <th class="py-3.5 px-4">Per Member</th>
                  <th class="py-3.5 px-4 min-w-[200px]">Collection Progress</th>
                  <th class="py-3.5 px-4 text-center">Status</th>
                  <th class="py-3.5 px-4 text-center">Actions</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-[#EEF2F5] text-xs">
                <tr v-for="(pool, idx) in pools" :key="pool.id" class="hover:bg-[#F8FAFC] transition">
                  <td class="py-3.5 px-4 text-center text-slate-400 font-semibold">
                    {{ ((pagination.current_page - 1) * pagination.per_page) + idx + 1 }}
                  </td>
                  <td class="py-3.5 px-4 font-bold text-slate-900">{{ pool.pool_code }}</td>
                  <td class="py-3.5 px-4 font-semibold text-slate-700">{{ pool.month_name }} {{ pool.target_year }}</td>
                  <td class="py-3.5 px-4 font-semibold text-slate-800 tabular-nums">{{ formatRupee(pool.target_amount_per_member) }}</td>
                  <td class="py-3.5 px-4">
                    <div class="flex items-center justify-between text-[11px] mb-1">
                      <span class="font-bold text-slate-800 tabular-nums">{{ formatRupee(pool.total_collected) }} / {{ formatRupee(pool.total_target_amount) }}</span>
                      <span class="text-emerald-600 font-bold tabular-nums">{{ pool.percentage }}%</span>
                    </div>
                    <div class="w-full h-1.5 rounded-full bg-[#ECF1F4] overflow-hidden">
                      <div
                        class="h-full rounded-full bg-gradient-to-r from-[#4ADE80] to-[#16A34A]"
                        :style="{ width: pool.percentage + '%' }"
                      ></div>
                    </div>
                  </td>
                  <td class="py-3.5 px-4 text-center">
                    <span
                      class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                      :class="pool.pool_status === 1
                        ? 'bg-[#DCFCE7] text-[#15803D]'
                        : 'bg-rose-100 text-rose-700'"
                    >
                      {{ pool.pool_status_label }}
                    </span>
                  </td>
                  <td class="py-3.5 px-4">
                    <div class="flex items-center justify-center gap-1.5">
                      <button
                        @click="openLedgerModal(pool.id)"
                        title="View Member Contributions"
                        class="p-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-600 transition cursor-pointer"
                      >
                        <Users class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canEditPool && pool.pool_status === 1"
                        @click="openClosePoolModal(pool)"
                        title="Close & Rollover Surplus"
                        class="p-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-600 transition cursor-pointer"
                      >
                        <ArrowRightLeft class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canEditPool"
                        @click="openEditModal(pool)"
                        title="Edit Pool"
                        class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-600 transition cursor-pointer"
                      >
                        <Pencil class="w-3.5 h-3.5" />
                      </button>
                      <button
                        v-if="canDeletePool"
                        @click="confirmDeletePool(pool)"
                        title="Delete Pool"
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
        </template>

        <!-- Pagination -->
        <div
          v-if="pagination.total > 0"
          class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-slate-500"
        >
          <span>
            Showing <strong class="text-slate-800">{{ pagination.from || 0 }}</strong> to
            <strong class="text-slate-800">{{ pagination.to || 0 }}</strong> of
            <strong class="text-slate-800">{{ pagination.total }}</strong> results
          </span>
          <div class="flex items-center gap-2">
            <button
              :disabled="pagination.current_page <= 1"
              @click="fetchPools(pagination.current_page - 1)"
              class="px-3.5 py-1.5 rounded-xl bg-[#F5F7F8] hover:bg-sky-50 border border-[#E6ECF0] text-slate-700 font-semibold disabled:opacity-40 cursor-pointer"
            >
              Prev
            </button>
            <span class="px-2 font-semibold text-slate-700">{{ pagination.current_page }} / {{ pagination.last_page }}</span>
            <button
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchPools(pagination.current_page + 1)"
              class="px-3.5 py-1.5 rounded-xl bg-[#F5F7F8] hover:bg-sky-50 border border-[#E6ECF0] text-slate-700 font-semibold disabled:opacity-40 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Create Pool Modal (Bottom sheet on mobile!) -->
      <div
        v-if="showCreateModal"
        @click.self="showCreateModal = false"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-extrabold text-slate-900">Initialize Monthly Pool</h2>
            <button @click="showCreateModal = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"><X class="w-4 h-4" /></button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            {{ modalError }}
          </div>

          <form @submit.prevent="createPool" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Month <span class="text-rose-600">*</span></label>
                <select v-model.number="createForm.target_month" required class="w-full px-3.5 py-2.5 fk-input text-xs">
                  <option v-for="(name, num) in months" :key="num" :value="Number(num)">{{ name }}</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Target Year <span class="text-rose-600">*</span></label>
                <input v-model.number="createForm.target_year" type="number" min="2020" max="2099" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Amount Per Member (₹) <span class="text-rose-600">*</span></label>
                <input v-model.number="createForm.target_amount_per_member" type="number" min="1" step="1" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Opening Rollover (₹)</label>
                <input v-model.number="createForm.opening_balance" type="number" min="0" step="0.01" class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Cycle Notes / Instructions</label>
              <textarea v-model="createForm.notes" rows="2" class="w-full px-3.5 py-2.5 fk-input text-xs"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="closeModals" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-2xl fk-btn-blue font-bold text-xs disabled:opacity-50 cursor-pointer">
                {{ submitting ? 'Please wait...' : 'Create Pool Cycle' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Edit Pool Modal -->
      <div
        v-if="showEditModal"
        @click.self="showEditModal = false"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-extrabold text-slate-900">Edit Pool ({{ editForm.pool_code }})</h2>
            <button @click="showEditModal = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"><X class="w-4 h-4" /></button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            {{ modalError }}
          </div>

          <form @submit.prevent="updatePool" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Pool Code</label>
                <input :value="editForm.pool_code" readonly class="w-full px-3.5 py-2.5 rounded-[14px] bg-slate-100 border border-[#E6ECF0] text-slate-500 text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Cycle Period</label>
                <input :value="editForm.period" readonly class="w-full px-3.5 py-2.5 rounded-[14px] bg-slate-100 border border-[#E6ECF0] text-slate-500 text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Amount Per Member (₹) <span class="text-rose-600">*</span></label>
                <input v-model.number="editForm.target_amount_per_member" type="number" min="1" step="1" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Opening Balance (₹)</label>
                <input v-model.number="editForm.opening_balance" type="number" min="0" step="0.01" class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div class="sm:col-span-2">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Cycle Status <span class="text-rose-600">*</span></label>
                <select v-model.number="editForm.pool_status" required class="w-full px-3.5 py-2.5 fk-input text-xs">
                  <option :value="1">Ongoing</option>
                  <option :value="2">Settled and Closed</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Cycle Notes / Remarks</label>
              <textarea v-model="editForm.notes" rows="2" class="w-full px-3.5 py-2.5 fk-input text-xs"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="closeModals" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-2xl fk-btn-blue font-bold text-xs disabled:opacity-50 cursor-pointer">
                {{ submitting ? 'Please wait...' : 'Update Pool' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Member Contribution Ledger Modal -->
      <div
        v-if="showLedgerModal"
        @click.self="showLedgerModal = false"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden fk-animate-up">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mt-3 sm:hidden"></div>
          <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex items-start justify-between gap-3">
            <div v-if="ledgerData">
              <h2 class="text-base font-extrabold text-slate-900">
                Ledger — {{ ledgerData.pool.month_name }} {{ ledgerData.pool.target_year }}
              </h2>
              <p class="text-xs text-slate-500 mt-0.5 tabular-nums">
                {{ ledgerData.pool.pool_code }} • Target: {{ formatRupee(ledgerData.total_target) }} • Collected:
                <strong class="text-emerald-600">{{ formatRupee(ledgerData.total_collected) }}</strong> ({{ ledgerData.percentage }}%)
              </p>
            </div>
            <button @click="showLedgerModal = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 shrink-0 cursor-pointer"><X class="w-4 h-4" /></button>
          </div>

          <div class="p-4 sm:p-5 overflow-y-auto flex-1 bg-[#F5F7F8]">
            <div v-if="ledgerLoading" class="py-12 flex flex-col items-center justify-center text-slate-500">
              <Loader2 class="w-7 h-7 animate-spin text-sky-500 mb-2" />
              <span class="text-xs font-semibold">Loading flatmate contributions...</span>
            </div>

            <div v-else-if="ledgerData" class="space-y-4">
              <div class="w-full h-2.5 rounded-full bg-white border border-[#E6ECF0] overflow-hidden">
                <div
                  class="h-full rounded-full bg-gradient-to-r from-[#4ADE80] to-[#16A34A] transition-all duration-500"
                  :style="{ width: ledgerData.percentage + '%' }"
                ></div>
              </div>

              <!-- Mobile Ledger Cards (md:hidden) -->
              <div class="md:hidden space-y-2.5">
                <div
                  v-for="row in ledgerData.contributions"
                  :key="'lm-' + row.id"
                  class="fk-card p-3.5 space-y-3"
                >
                  <div class="flex items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2.5 min-w-0">
                      <img
                        v-if="row.user?.avatar_url"
                        :src="row.user.avatar_url"
                        :alt="row.user?.name"
                        class="w-10 h-10 rounded-xl object-cover border border-[#E6ECF0] shrink-0"
                      />
                      <div class="min-w-0">
                        <div class="text-sm font-bold text-slate-900 truncate">{{ row.user?.name || '-' }}</div>
                        <div class="text-[11px] text-slate-500">{{ row.payment_mode_name }} {{ row.transaction_reference ? `• ${row.transaction_reference}` : '' }}</div>
                      </div>
                    </div>
                    <div class="text-right shrink-0">
                      <span
                        class="text-sm font-extrabold tabular-nums block"
                        :class="row.payment_status === 1 ? 'text-emerald-600' : (row.payment_status === 3 ? 'text-amber-600' : 'text-rose-600')"
                      >
                        {{ formatRupee(row.paid_amount) }}
                      </span>
                      <span class="text-[10px] text-slate-400 tabular-nums">of {{ formatRupee(row.expected_amount) }}</span>
                    </div>
                  </div>

                  <div class="flex items-center justify-between gap-2 pt-2 border-t border-[#EEF2F5]">
                    <span
                      class="px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                      :class="row.payment_status === 1
                        ? 'bg-[#DCFCE7] text-[#15803D]'
                        : (row.payment_status === 3 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700')"
                    >
                      {{ row.payment_status_name }}
                    </span>

                    <div class="flex items-center gap-1.5">
                      <button
                        v-if="canEditPool"
                        @click="openPaymentModal(row)"
                        class="px-3 py-1.5 rounded-xl bg-sky-50 border border-sky-200/80 text-sky-700 text-[11px] font-bold flex items-center gap-1 cursor-pointer"
                      >
                        <IndianRupee class="w-3 h-3" />
                        <span>Record</span>
                      </button>
                      <button
                        v-if="row.payment_status !== 1 && row.user?.phone"
                        @click="sendWhatsAppReminder(row.id)"
                        class="p-1.5 rounded-xl bg-[#DCFCE7] border border-emerald-200 text-[#15803D] cursor-pointer"
                        title="Send WhatsApp Reminder"
                      >
                        <MessageCircle class="w-3.5 h-3.5" />
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Desktop Ledger Table -->
              <div class="hidden md:block fk-card overflow-hidden">
                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="border-b border-[#E6ECF0] text-[11px] uppercase text-slate-500 bg-[#F8FAFC]">
                      <th class="py-3 px-3 text-center">#</th>
                      <th class="py-3 px-3">Flatmate</th>
                      <th class="py-3 px-3">Assigned</th>
                      <th class="py-3 px-3">Deposited</th>
                      <th class="py-3 px-3 text-center">Status</th>
                      <th class="py-3 px-3">Mode / Ref</th>
                      <th class="py-3 px-3 text-center">Actions</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-[#EEF2F5]">
                    <tr v-for="(row, index) in ledgerData.contributions" :key="row.id" class="hover:bg-[#F8FAFC]">
                      <td class="py-3 px-3 text-center text-slate-400">{{ index + 1 }}</td>
                      <td class="py-3 px-3">
                        <div class="flex items-center gap-2.5">
                          <img
                            v-if="row.user?.avatar_url"
                            :src="row.user.avatar_url"
                            :alt="row.user?.name"
                            class="w-8 h-8 rounded-xl object-cover border border-[#E6ECF0]"
                          />
                          <div>
                            <div class="font-bold text-slate-900">{{ row.user?.name || '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ row.user?.phone || '-' }}</div>
                          </div>
                        </div>
                      </td>
                      <td class="py-3 px-3 font-semibold text-slate-700 tabular-nums">{{ formatRupee(row.expected_amount) }}</td>
                      <td class="py-3 px-3 font-extrabold tabular-nums" :class="row.payment_status === 1 ? 'text-emerald-600' : (row.payment_status === 3 ? 'text-amber-600' : 'text-rose-600')">
                        {{ formatRupee(row.paid_amount) }}
                      </td>
                      <td class="py-3 px-3 text-center">
                        <span
                          class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                          :class="row.payment_status === 1
                            ? 'bg-[#DCFCE7] text-[#15803D]'
                            : (row.payment_status === 3
                              ? 'bg-amber-100 text-amber-700'
                              : 'bg-rose-100 text-rose-700')"
                        >
                          {{ row.payment_status_name }}
                        </span>
                      </td>
                      <td class="py-3 px-3">
                        <div class="font-medium text-slate-800">{{ row.payment_mode_name }}</div>
                        <div class="text-[11px] text-slate-500">{{ row.transaction_reference || '-' }}</div>
                      </td>
                      <td class="py-3 px-3">
                        <div class="flex items-center justify-center gap-1.5">
                          <button
                            v-if="canEditPool"
                            @click="openPaymentModal(row)"
                            title="Record Payment"
                            class="p-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-600 transition cursor-pointer"
                          >
                            <IndianRupee class="w-3.5 h-3.5" />
                          </button>
                          <button
                            v-if="row.payment_status !== 1 && row.user?.phone"
                            @click="sendWhatsAppReminder(row.id)"
                            title="Send WhatsApp Reminder"
                            class="p-2 rounded-xl bg-[#DCFCE7] hover:bg-[#BBF7D0] text-[#15803D] transition cursor-pointer"
                          >
                            <MessageCircle class="w-3.5 h-3.5" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
          </div>

          <div class="p-4 border-t border-[#E6ECF0] bg-white flex items-center justify-between gap-2">
            <button
              v-if="canEditPool && ledgerData?.pool?.pool_status === 1"
              @click="openClosePoolModal(ledgerData.pool)"
              class="px-4 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200/80 text-emerald-700 text-xs font-bold flex items-center gap-1.5 cursor-pointer"
            >
              <ArrowRightLeft class="w-3.5 h-3.5" />
              <span>Close &amp; Rollover</span>
            </button>
            <div v-else></div>
            <button @click="showLedgerModal = false" class="px-5 py-2 rounded-xl bg-[#F5F7F8] hover:bg-slate-200 text-slate-800 text-xs font-bold cursor-pointer">
              Close
            </button>
          </div>
        </div>
      </div>

      <!-- Close & Rollover Pool Modal -->
      <div
        v-if="showCloseModal"
        @click.self="closeModals"
        class="fixed inset-0 z-[65] bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-base font-extrabold text-slate-900">Close &amp; Rollover ({{ closeForm.pool_code }})</h2>
            <button @click="closeModals" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"><X class="w-4 h-4" /></button>
          </div>

          <div v-if="closeSummaryLoading" class="py-10 flex flex-col items-center justify-center text-slate-500">
            <Loader2 class="w-6 h-6 animate-spin text-emerald-500 mb-2" />
            <span class="text-xs font-semibold">Calculating pool balance...</span>
          </div>

          <template v-else-if="closeSummary">
            <div class="rounded-2xl border border-[#E6ECF0] bg-[#F8FAFC] p-4 space-y-2 text-xs mb-4">
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Opening Balance</span>
                <span class="font-bold text-slate-800 tabular-nums">{{ formatRupee(closeSummary.opening_balance) }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Total Collected</span>
                <span class="font-bold text-emerald-700 tabular-nums">+ {{ formatRupee(closeSummary.total_collected) }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Direct Pool Expenses</span>
                <span class="font-bold text-rose-600 tabular-nums">- {{ formatRupee(closeSummary.direct_pool_spend) }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Net Cash Advances Out</span>
                <span class="font-bold text-rose-600 tabular-nums">- {{ formatRupee(closeSummary.net_advance_outflow) }}</span>
              </div>
              <div v-if="closeSummary.reimbursement_due > 0" class="flex items-center justify-between pt-1 text-amber-700">
                <span class="font-semibold">Pending Reimbursement Due</span>
                <span class="font-bold tabular-nums">{{ formatRupee(closeSummary.reimbursement_due) }}</span>
              </div>
              <div class="pt-2.5 border-t border-[#E6ECF0] flex items-center justify-between text-sm">
                <span class="font-extrabold text-slate-900">Rollover Surplus</span>
                <span class="font-extrabold text-emerald-700 tabular-nums">{{ formatRupee(closeSummary.rollover_amount) }}</span>
              </div>
            </div>

            <div v-if="modalError" class="mb-4 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
              {{ modalError }}
            </div>

            <form @submit.prevent="submitClosePool" class="space-y-3.5">
              <label class="flex items-center gap-2.5 text-xs font-bold text-slate-700 cursor-pointer">
                <input v-model="closeForm.create_next_pool" type="checkbox" class="rounded border-slate-300 text-sky-600" />
                <span>Create next month pool cycle automatically (if not created)</span>
              </label>

              <div v-if="closeForm.create_next_pool">
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Next Month Per Member Target (₹) <span class="text-rose-600">*</span></label>
                <input v-model.number="closeForm.next_target_amount_per_member" type="number" min="1" step="0.01" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Closing Notes</label>
                <textarea v-model="closeForm.notes" rows="2" class="w-full px-3.5 py-2.5 fk-input text-xs"></textarea>
              </div>

              <div class="pt-2 flex justify-end gap-2.5">
                <button type="button" @click="closeModals" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
                <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-2xl fk-btn-blue font-bold text-xs disabled:opacity-50 cursor-pointer">
                  {{ submitting ? 'Please wait...' : 'Close & Rollover' }}
                </button>
              </div>
            </form>
          </template>
        </div>
      </div>

      <!-- Record Payment Modal -->
      <div
        v-if="showPaymentModal"
        @click.self="showPaymentModal = false"
        class="fixed inset-0 z-[60] bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-lg p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-base font-extrabold text-slate-900">Record Pool Deposit</h2>
            <button @click="showPaymentModal = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer"><X class="w-4 h-4" /></button>
          </div>

          <div class="p-4 rounded-2xl fk-card-green flex items-center justify-between mb-4 text-xs">
            <div>
              <span class="text-[#047857] font-semibold block">Flatmate</span>
              <strong class="text-[#064E3B] text-sm font-extrabold">{{ paymentForm.member_name }}</strong>
            </div>
            <div class="text-right">
              <span class="text-[#047857] font-semibold block">Target Share</span>
              <strong class="text-[#064E3B] text-base font-extrabold tabular-nums">{{ formatRupee(paymentForm.expected_amount) }}</strong>
            </div>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            {{ modalError }}
          </div>

          <form @submit.prevent="submitPayment" class="space-y-3.5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Amount Deposited (₹) <span class="text-rose-600">*</span></label>
                <input v-model.number="paymentForm.paid_amount" type="number" step="0.01" min="0" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Payment Mode <span class="text-rose-600">*</span></label>
                <select v-model.number="paymentForm.payment_mode" required class="w-full px-3.5 py-2.5 fk-input text-xs">
                  <option :value="2">UPI / GPay / PhonePe</option>
                  <option :value="1">Cash to Drawer</option>
                  <option :value="3">Bank Transfer</option>
                  <option :value="4">Other</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Transaction Ref / UTR</label>
                <input v-model="paymentForm.transaction_reference" type="text" class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Payment Date <span class="text-rose-600">*</span></label>
                <input v-model="paymentForm.payment_date" type="date" required class="w-full px-3.5 py-2.5 fk-input text-xs" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes / Remarks</label>
              <textarea v-model="paymentForm.notes" rows="2" class="w-full px-3.5 py-2.5 fk-input text-xs"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="closeModals" class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 cursor-pointer">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-5 py-2.5 rounded-2xl fk-btn-blue font-bold text-xs disabled:opacity-50 cursor-pointer">
                {{ submitting ? 'Please wait...' : 'Save Deposit' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import apiClient from '@/api/axios';
import { formatRupee } from '@/utils/format';
import {
  Plus,
  Search,
  Loader2,
  X,
  CheckCircle2,
  Clock,
  Users,
  Pencil,
  Trash2,
  IndianRupee,
  MessageCircle,
  ArrowRightLeft,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const canAddPool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool add'));
const canEditPool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool edit'));
const canDeletePool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool delete'));

const loading = ref(true);
const submitting = ref(false);
const pools = ref([]);
const activeSummary = ref(null);
const months = ref({});
const defaults = ref({ month: new Date().getMonth() + 1, year: new Date().getFullYear() });
const pagination = ref({ current_page: 1, last_page: 1, per_page: 10, total: 0, from: 0, to: 0 });
const searchQuery = ref('');
const modalError = ref('');

const showCreateModal = ref(false);
const showEditModal = ref(false);
const showLedgerModal = ref(false);
const showPaymentModal = ref(false);
const showCloseModal = ref(false);
const closeSummaryLoading = ref(false);
const closeSummary = ref(null);
const ledgerLoading = ref(false);
const ledgerData = ref(null);

const closeForm = ref({
  pool_id: null,
  pool_code: '',
  create_next_pool: true,
  next_target_amount_per_member: 0,
  notes: '',
});

const createForm = ref({
  target_month: new Date().getMonth() + 1,
  target_year: new Date().getFullYear(),
  target_amount_per_member: 5000,
  opening_balance: 0,
  notes: '',
});

const editForm = ref({
  id: null,
  pool_code: '',
  period: '',
  target_amount_per_member: 0,
  opening_balance: 0,
  pool_status: 1,
  notes: '',
});

const paymentForm = ref({
  contribution_id: null,
  monthly_pool_id: null,
  member_name: '',
  expected_amount: 0,
  paid_amount: 0,
  payment_mode: 2,
  transaction_reference: '',
  payment_date: new Date().toISOString().slice(0, 10),
  notes: '',
});

let searchTimeout = null;
const debouncedFetchPools = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => fetchPools(1), 300);
};

const showBanner = (message, type = 'success') => {
  if (type === 'error') {
    toast.error(message);
  } else {
    toast.success(message);
  }
};

const fetchPools = async (page = 1) => {
  loading.value = true;
  try {
    const res = await apiClient.post('/monthly-pools', { page, search: searchQuery.value });
    if (res.data?.status === 'success') {
      const payload = res.data.data;
      pools.value = payload.pools;
      activeSummary.value = payload.active_pool_summary;
      months.value = payload.months || {};
      defaults.value = payload.defaults || defaults.value;
      pagination.value = payload.pagination;
    }
  } catch (err) {
    showBanner(err.response?.data?.message || 'Failed to load monthly pools.', 'error');
  } finally {
    loading.value = false;
  }
};

const openCreateModal = () => {
  modalError.value = '';
  createForm.value = {
    target_month: defaults.value.month,
    target_year: defaults.value.year,
    target_amount_per_member: 5000,
    opening_balance: 0,
    notes: '',
  };
  showCreateModal.value = true;
};

const createPool = async () => {
  submitting.value = true;
  modalError.value = '';
  try {
    const res = await apiClient.post('/monthly-pools/store', createForm.value);
    if (res.data?.status === 'success') {
      showCreateModal.value = false;
      showBanner(res.data.message);
      await fetchPools(1);
    }
  } catch (err) {
    modalError.value = err.response?.data?.message || 'Failed to create monthly pool.';
  } finally {
    submitting.value = false;
  }
};

const openEditModal = (pool) => {
  modalError.value = '';
  editForm.value = {
    id: pool.id,
    pool_code: pool.pool_code,
    period: `${pool.month_name} ${pool.target_year}`,
    target_amount_per_member: pool.target_amount_per_member,
    opening_balance: pool.opening_balance,
    pool_status: pool.pool_status,
    notes: pool.notes || '',
  };
  showEditModal.value = true;
};

const updatePool = async () => {
  submitting.value = true;
  modalError.value = '';
  try {
    const res = await apiClient.post(`/monthly-pools/update/${editForm.value.id}`, {
      target_amount_per_member: editForm.value.target_amount_per_member,
      opening_balance: editForm.value.opening_balance,
      pool_status: editForm.value.pool_status,
      notes: editForm.value.notes,
    });
    if (res.data?.status === 'success') {
      showEditModal.value = false;
      showBanner(res.data.message);
      await fetchPools(pagination.value.current_page);
    }
  } catch (err) {
    modalError.value = err.response?.data?.message || 'Failed to update monthly pool.';
  } finally {
    submitting.value = false;
  }
};

const confirmDeletePool = async (pool) => {
  if (!confirm(`Delete monthly pool ${pool.pool_code} (${pool.month_name} ${pool.target_year})?`)) {
    return;
  }
  try {
    const res = await apiClient.post(`/monthly-pools/delete/${pool.id}`);
    if (res.data?.status === 'success') {
      showBanner(res.data.message);
      await fetchPools(pagination.value.current_page);
    }
  } catch (err) {
    showBanner(err.response?.data?.message || 'Failed to delete monthly pool.', 'error');
  }
};

const openLedgerModal = async (poolId) => {
  showLedgerModal.value = true;
  ledgerLoading.value = true;
  try {
    const res = await apiClient.post(`/monthly-pools/details/${poolId}`);
    if (res.data?.status === 'success') {
      ledgerData.value = res.data.data;
    }
  } catch (err) {
    showBanner(err.response?.data?.message || 'Failed to load contribution ledger.', 'error');
    showLedgerModal.value = false;
  } finally {
    ledgerLoading.value = false;
  }
};

const openPaymentModal = (row) => {
  modalError.value = '';
  paymentForm.value = {
    contribution_id: row.id,
    monthly_pool_id: row.monthly_pool_id,
    member_name: row.user?.name || '-',
    expected_amount: row.expected_amount,
    paid_amount: row.paid_amount > 0 ? row.paid_amount : row.expected_amount,
    payment_mode: row.payment_mode || 2,
    transaction_reference: row.transaction_reference || '',
    payment_date: row.payment_date || new Date().toISOString().slice(0, 10),
    notes: row.notes || '',
  };
  showPaymentModal.value = true;
};

const submitPayment = async () => {
  submitting.value = true;
  modalError.value = '';
  try {
    const res = await apiClient.post(
      `/monthly-pools/contributions/${paymentForm.value.contribution_id}/payment`,
      {
        paid_amount: paymentForm.value.paid_amount,
        payment_mode: paymentForm.value.payment_mode,
        transaction_reference: paymentForm.value.transaction_reference,
        payment_date: paymentForm.value.payment_date,
        notes: paymentForm.value.notes,
      }
    );
    if (res.data?.status === 'success') {
      showPaymentModal.value = false;
      showBanner(res.data.message);
      await Promise.all([
        openLedgerModal(paymentForm.value.monthly_pool_id),
        fetchPools(pagination.value.current_page),
      ]);
    }
  } catch (err) {
    modalError.value = err.response?.data?.message || 'Failed to save payment.';
  } finally {
    submitting.value = false;
  }
};

const closeModals = () => {
  showCreateModal.value = false;
  showEditModal.value = false;
  showPaymentModal.value = false;
  showCloseModal.value = false;
  closeSummary.value = null;
  modalError.value = '';
};

const openClosePoolModal = async (pool) => {
  modalError.value = '';
  closeSummary.value = null;
  closeForm.value = {
    pool_id: pool.id,
    pool_code: pool.pool_code,
    create_next_pool: true,
    next_target_amount_per_member: pool.target_amount_per_member,
    notes: pool.notes || '',
  };
  showCloseModal.value = true;
  closeSummaryLoading.value = true;
  try {
    const res = await apiClient.post(`/monthly-pools/details/${pool.id}`);
    if (res.data?.status === 'success') {
      closeSummary.value = res.data.data.financial_summary;
    }
  } catch (err) {
    modalError.value = err.response?.data?.message || 'Failed to calculate pool balance.';
  } finally {
    closeSummaryLoading.value = false;
  }
};

const submitClosePool = async () => {
  submitting.value = true;
  modalError.value = '';
  try {
    const res = await apiClient.post(`/monthly-pools/${closeForm.value.pool_id}/close`, {
      create_next_pool: closeForm.value.create_next_pool,
      next_target_amount_per_member: closeForm.value.next_target_amount_per_member,
      notes: closeForm.value.notes,
    });
    if (res.data?.status === 'success') {
      showCloseModal.value = false;
      showLedgerModal.value = false;
      closeSummary.value = null;
      showBanner(res.data.message);
      await fetchPools(1);
    }
  } catch (err) {
    modalError.value = err.response?.data?.message || 'Failed to close monthly pool.';
  } finally {
    submitting.value = false;
  }
};

const sendWhatsAppReminder = async (contributionId) => {
  try {
    const res = await apiClient.post(`/monthly-pools/contributions/${contributionId}/whatsapp-reminder`);
    if (res.data?.status === 'success' && res.data.url) {
      window.open(res.data.url, '_blank');
    }
  } catch (err) {
    showBanner(err.response?.data?.message || 'Could not generate WhatsApp reminder.', 'error');
  }
};

onMounted(() => {
  fetchPools(1);
});
</script>
