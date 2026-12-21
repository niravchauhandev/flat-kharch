<template>
  <AppLayout>
    <div class="space-y-6">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white tracking-tight">Monthly Pool Management</h1>
          <p class="text-xs sm:text-sm text-slate-400 mt-1">
            Track Central Flat Pool, Monthly Contributions &amp; Cash Reserves
          </p>
        </div>

        <button
          v-if="canAddPool"
          @click="openCreateModal"
          class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 text-white text-xs font-semibold shadow-lg shadow-emerald-500/20 flex items-center justify-center gap-1.5 transition"
        >
          <Plus class="w-4 h-4" />
          <span>Create Monthly Pool</span>
        </button>
      </div>

      <!-- Toast / Alert Banner -->
      <div
        v-if="banner.message"
        class="p-3.5 rounded-xl border text-xs flex items-center justify-between gap-3"
        :class="banner.type === 'success'
          ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
          : 'bg-rose-500/10 border-rose-500/30 text-rose-300'"
      >
        <span>{{ banner.message }}</span>
        <button @click="banner.message = ''" class="opacity-70 hover:opacity-100">
          <X class="w-4 h-4" />
        </button>
      </div>

      <!-- Active Pool Summary Cards -->
      <div v-if="activeSummary" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
          <div class="flex items-center justify-between text-xs text-slate-400 font-medium">
            <span>Active Pool ({{ activeSummary.pool.month_name }} {{ activeSummary.pool.target_year }})</span>
            <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-400 flex items-center justify-center">
              <WalletCards class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 flex items-baseline justify-between gap-2">
            <span class="text-2xl font-extrabold text-white">{{ formatRupee(activeSummary.total_target) }}</span>
            <span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 font-semibold">
              Ongoing
            </span>
          </div>
        </div>

        <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
          <div class="flex items-center justify-between text-xs text-slate-400 font-medium">
            <span>Total Deposited ({{ activeSummary.paid_count }} / {{ activeSummary.total_members }} Paid)</span>
            <div class="w-8 h-8 rounded-lg bg-teal-500/10 text-teal-400 flex items-center justify-center">
              <CheckCircle2 class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 flex items-baseline justify-between mb-2">
            <span class="text-2xl font-extrabold text-teal-400">{{ formatRupee(activeSummary.total_collected) }}</span>
            <span class="text-xs font-bold text-slate-300">{{ activeSummary.percentage }}%</span>
          </div>
          <div class="w-full h-1.5 rounded-full bg-slate-800 overflow-hidden">
            <div
              class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-cyan-400 transition-all duration-500"
              :style="{ width: activeSummary.percentage + '%' }"
            ></div>
          </div>
        </div>

        <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
          <div class="flex items-center justify-between text-xs text-slate-400 font-medium">
            <span>Pending Collection</span>
            <div class="w-8 h-8 rounded-lg bg-amber-500/10 text-amber-400 flex items-center justify-center">
              <Clock class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 flex items-baseline justify-between gap-2">
            <span class="text-2xl font-extrabold text-amber-400">{{ formatRupee(activeSummary.remaining_target) }}</span>
            <span class="text-[11px] px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-300 border border-amber-500/30 font-semibold">
              {{ activeSummary.pending_count + activeSummary.partial_count }} Roommates
            </span>
          </div>
        </div>

        <div class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl">
          <div class="flex items-center justify-between text-xs text-slate-400 font-medium">
            <span>Per Flatmate Share ({{ activeSummary.pool.pool_code }})</span>
            <div class="w-8 h-8 rounded-lg bg-cyan-500/10 text-cyan-400 flex items-center justify-center">
              <Users class="w-4 h-4" />
            </div>
          </div>
          <div class="mt-3 flex items-center justify-between gap-2">
            <span class="text-2xl font-extrabold text-white">{{ formatRupee(activeSummary.pool.target_amount_per_member) }}</span>
            <button
              @click="openLedgerModal(activeSummary.pool.id)"
              class="px-2.5 py-1.5 rounded-lg bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-500/30 text-cyan-300 text-[11px] font-semibold transition"
            >
              Member Ledger
            </button>
          </div>
        </div>
      </div>

      <!-- Cycles Table Card -->
      <div class="rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl overflow-hidden">
        <div class="p-5 border-b border-slate-800/80 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h2 class="text-base font-bold text-white">Monthly Pool Cycles</h2>
            <p class="text-xs text-slate-400">Click Member Ledger on any cycle to record deposits or send WhatsApp reminders</p>
          </div>

          <div class="relative w-full sm:w-64">
            <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
            <input
              v-model="searchQuery"
              @input="debouncedFetchPools"
              type="text"
              placeholder="Search pool code or year..."
              class="w-full pl-10 pr-4 py-2 bg-slate-950 border border-slate-800 rounded-xl text-slate-100 placeholder-slate-500 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
            />
          </div>
        </div>

        <div v-if="loading" class="py-12 flex flex-col items-center justify-center text-slate-400">
          <Loader2 class="w-7 h-7 animate-spin text-emerald-400 mb-2" />
          <span class="text-xs">Loading monthly pools...</span>
        </div>

        <div v-else-if="pools.length === 0" class="py-12 text-center text-slate-400 text-xs">
          No monthly pool cycles found.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="border-b border-slate-800/80 text-[11px] uppercase tracking-wider text-slate-400 bg-slate-950/40">
                <th class="py-3.5 px-4 text-center w-12">#</th>
                <th class="py-3.5 px-4">Pool Code</th>
                <th class="py-3.5 px-4">Month / Year</th>
                <th class="py-3.5 px-4">Per Member</th>
                <th class="py-3.5 px-4 min-w-[180px]">Collection Progress</th>
                <th class="py-3.5 px-4 text-center">Status</th>
                <th class="py-3.5 px-4 text-center">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/60 text-xs">
              <tr v-for="(pool, idx) in pools" :key="pool.id" class="hover:bg-slate-800/30 transition">
                <td class="py-3.5 px-4 text-center text-slate-500 font-semibold">
                  {{ ((pagination.current_page - 1) * pagination.per_page) + idx + 1 }}
                </td>
                <td class="py-3.5 px-4 font-bold text-white">{{ pool.pool_code }}</td>
                <td class="py-3.5 px-4 font-semibold text-slate-200">{{ pool.month_name }} {{ pool.target_year }}</td>
                <td class="py-3.5 px-4 text-slate-200">{{ formatRupee(pool.target_amount_per_member) }}</td>
                <td class="py-3.5 px-4">
                  <div class="flex items-center justify-between text-[11px] mb-1">
                    <span class="font-semibold text-slate-200">{{ formatRupee(pool.total_collected) }} / {{ formatRupee(pool.total_target_amount) }}</span>
                    <span class="text-slate-400">{{ pool.percentage }}%</span>
                  </div>
                  <div class="w-full h-1.5 rounded-full bg-slate-800 overflow-hidden">
                    <div
                      class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-cyan-400"
                      :style="{ width: pool.percentage + '%' }"
                    ></div>
                  </div>
                </td>
                <td class="py-3.5 px-4 text-center">
                  <span
                    class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                    :class="pool.pool_status === 1
                      ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                      : 'bg-rose-500/15 text-rose-300 border-rose-500/30'"
                  >
                    {{ pool.pool_status_label }}
                  </span>
                </td>
                <td class="py-3.5 px-4">
                  <div class="flex items-center justify-center gap-1.5">
                    <button
                      @click="openLedgerModal(pool.id)"
                      title="View Member Contributions"
                      class="p-2 rounded-lg bg-cyan-500/10 hover:bg-cyan-500/20 text-cyan-300 transition"
                    >
                      <Users class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canEditPool"
                      @click="openEditModal(pool)"
                      title="Edit Pool"
                      class="p-2 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 transition"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canDeletePool"
                      @click="confirmDeletePool(pool)"
                      title="Delete Pool"
                      class="p-2 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-300 transition"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination -->
        <div
          v-if="pagination.last_page > 1"
          class="px-5 py-3.5 border-t border-slate-800/80 flex items-center justify-between text-xs text-slate-400"
        >
          <span>Page {{ pagination.current_page }} of {{ pagination.last_page }} ({{ pagination.total }} cycles)</span>
          <div class="flex items-center gap-2">
            <button
              :disabled="pagination.current_page <= 1"
              @click="fetchPools(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 disabled:opacity-40"
            >
              Prev
            </button>
            <button
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchPools(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-200 disabled:opacity-40"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Create Pool Modal -->
      <div v-if="showCreateModal" class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-lg p-6 shadow-2xl">
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-bold text-white">Initialize Monthly Pool Cycle</h2>
            <button @click="showCreateModal = false" class="text-slate-400 hover:text-white"><X class="w-5 h-5" /></button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs">
            {{ modalError }}
          </div>

          <form @submit.prevent="createPool" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Target Month</label>
                <select v-model.number="createForm.target_month" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40">
                  <option v-for="(name, num) in months" :key="num" :value="Number(num)">{{ name }}</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Target Year</label>
                <input v-model.number="createForm.target_year" type="number" min="2020" max="2099" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Amount Per Member (₹)</label>
                <input v-model.number="createForm.target_amount_per_member" type="number" min="1" step="1" required placeholder="5000" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Opening Balance Rollover (₹)</label>
                <input v-model.number="createForm.opening_balance" type="number" min="0" step="0.01" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Cycle Notes / Instructions</label>
              <textarea v-model="createForm.notes" rows="2" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="showCreateModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:text-white">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-white font-semibold text-xs disabled:opacity-50">
                {{ submitting ? 'Creating...' : 'Create Pool Cycle' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Edit Pool Modal -->
      <div v-if="showEditModal" class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-lg p-6 shadow-2xl">
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-bold text-white">Edit Monthly Pool ({{ editForm.pool_code }})</h2>
            <button @click="showEditModal = false" class="text-slate-400 hover:text-white"><X class="w-5 h-5" /></button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs">
            {{ modalError }}
          </div>

          <form @submit.prevent="updatePool" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Pool Code</label>
                <input :value="editForm.pool_code" readonly class="w-full px-3.5 py-2 bg-slate-950/60 border border-slate-800 rounded-xl text-slate-400 text-xs" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Cycle Period</label>
                <input :value="editForm.period" readonly class="w-full px-3.5 py-2 bg-slate-950/60 border border-slate-800 rounded-xl text-slate-400 text-xs" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Amount Per Member (₹)</label>
                <input v-model.number="editForm.target_amount_per_member" type="number" min="1" step="1" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Opening Balance (₹)</label>
                <input v-model.number="editForm.opening_balance" type="number" min="0" step="0.01" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-slate-300 mb-1">Cycle Status</label>
                <select v-model.number="editForm.pool_status" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40">
                  <option :value="1">Ongoing</option>
                  <option :value="2">Settled and Closed</option>
                </select>
              </div>
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Cycle Notes / Remarks</label>
              <textarea v-model="editForm.notes" rows="2" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="showEditModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:text-white">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-white font-semibold text-xs disabled:opacity-50">
                {{ submitting ? 'Updating...' : 'Update Pool' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Member Contribution Ledger Modal -->
      <div v-if="showLedgerModal" class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-4xl max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
          <div class="p-5 border-b border-slate-800 flex items-start justify-between gap-4">
            <div v-if="ledgerData">
              <h2 class="text-base font-bold text-white">
                Member Contribution Ledger — {{ ledgerData.pool.month_name }} {{ ledgerData.pool.target_year }}
              </h2>
              <p class="text-xs text-slate-400 mt-0.5">
                {{ ledgerData.pool.pool_code }} • Target: {{ formatRupee(ledgerData.total_target) }} • Collected:
                <strong class="text-emerald-400">{{ formatRupee(ledgerData.total_collected) }}</strong> ({{ ledgerData.percentage }}%)
              </p>
            </div>
            <button @click="showLedgerModal = false" class="text-slate-400 hover:text-white"><X class="w-5 h-5" /></button>
          </div>

          <div class="p-5 overflow-y-auto flex-1">
            <div v-if="ledgerLoading" class="py-12 flex flex-col items-center justify-center text-slate-400">
              <Loader2 class="w-7 h-7 animate-spin text-emerald-400 mb-2" />
              <span class="text-xs">Loading flatmate contributions...</span>
            </div>

            <div v-else-if="ledgerData" class="space-y-4">
              <div class="w-full h-2 rounded-full bg-slate-800 overflow-hidden">
                <div
                  class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-cyan-400 transition-all duration-500"
                  :style="{ width: ledgerData.percentage + '%' }"
                ></div>
              </div>

              <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                  <thead>
                    <tr class="border-b border-slate-800 text-[11px] uppercase text-slate-400">
                      <th class="py-3 px-3 text-center">#</th>
                      <th class="py-3 px-3">Flatmate</th>
                      <th class="py-3 px-3">Assigned</th>
                      <th class="py-3 px-3">Deposited</th>
                      <th class="py-3 px-3 text-center">Status</th>
                      <th class="py-3 px-3">Mode / Ref</th>
                      <th class="py-3 px-3 text-center">Actions</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-slate-800/60">
                    <tr v-for="(row, index) in ledgerData.contributions" :key="row.id" class="hover:bg-slate-800/30">
                      <td class="py-3 px-3 text-center text-slate-500">{{ index + 1 }}</td>
                      <td class="py-3 px-3">
                        <div class="flex items-center gap-2.5">
                          <img
                            v-if="row.user?.avatar_url"
                            :src="row.user.avatar_url"
                            :alt="row.user?.name"
                            class="w-8 h-8 rounded-full object-cover border border-slate-700"
                          />
                          <div>
                            <div class="font-bold text-white">{{ row.user?.name || '-' }}</div>
                            <div class="text-[11px] text-slate-400">{{ row.user?.phone || '-' }}</div>
                          </div>
                        </div>
                      </td>
                      <td class="py-3 px-3 text-slate-200">{{ formatRupee(row.expected_amount) }}</td>
                      <td class="py-3 px-3 font-bold" :class="row.payment_status === 1 ? 'text-emerald-400' : (row.payment_status === 3 ? 'text-amber-400' : 'text-rose-400')">
                        {{ formatRupee(row.paid_amount) }}
                      </td>
                      <td class="py-3 px-3 text-center">
                        <span
                          class="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold border"
                          :class="row.payment_status === 1
                            ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30'
                            : (row.payment_status === 3
                              ? 'bg-amber-500/15 text-amber-300 border-amber-500/30'
                              : 'bg-rose-500/15 text-rose-300 border-rose-500/30')"
                        >
                          {{ row.payment_status_name }}
                        </span>
                      </td>
                      <td class="py-3 px-3">
                        <div class="text-slate-200">{{ row.payment_mode_name }}</div>
                        <div class="text-[11px] text-slate-400">{{ row.transaction_reference || '-' }}</div>
                      </td>
                      <td class="py-3 px-3">
                        <div class="flex items-center justify-center gap-1.5">
                          <button
                            v-if="canEditPool"
                            @click="openPaymentModal(row)"
                            title="Record Payment"
                            class="p-2 rounded-lg bg-emerald-500/10 hover:bg-emerald-500/20 text-emerald-300 transition"
                          >
                            <IndianRupee class="w-3.5 h-3.5" />
                          </button>
                          <button
                            v-if="row.payment_status !== 1 && row.user?.phone"
                            @click="sendWhatsAppReminder(row.id)"
                            title="Send WhatsApp Reminder"
                            class="p-2 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 transition"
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

          <div class="p-4 border-t border-slate-800 flex justify-end">
            <button @click="showLedgerModal = false" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-semibold">
              Close
            </button>
          </div>
        </div>
      </div>

      <!-- Record Payment Modal -->
      <div v-if="showPaymentModal" class="fixed inset-0 z-[60] bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-lg p-6 shadow-2xl">
          <div class="flex items-center justify-between mb-4">
            <h2 class="text-base font-bold text-white">Record Pool Deposit</h2>
            <button @click="showPaymentModal = false" class="text-slate-400 hover:text-white"><X class="w-5 h-5" /></button>
          </div>

          <div class="p-3.5 rounded-xl bg-slate-950 border border-slate-800 flex items-center justify-between mb-4 text-xs">
            <div>
              <span class="text-slate-400 block">Flatmate</span>
              <strong class="text-white text-sm">{{ paymentForm.member_name }}</strong>
            </div>
            <div class="text-right">
              <span class="text-slate-400 block">Target Share</span>
              <strong class="text-emerald-400 text-sm">{{ formatRupee(paymentForm.expected_amount) }}</strong>
            </div>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs">
            {{ modalError }}
          </div>

          <form @submit.prevent="submitPayment" class="space-y-3.5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Amount Deposited (₹)</label>
                <input v-model.number="paymentForm.paid_amount" type="number" step="0.01" min="0" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Payment Mode</label>
                <select v-model.number="paymentForm.payment_mode" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40">
                  <option :value="2">UPI / GPay / PhonePe</option>
                  <option :value="1">Cash to Drawer</option>
                  <option :value="3">Bank Transfer</option>
                  <option :value="4">Other</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Transaction Ref / UPI UTR</label>
                <input v-model="paymentForm.transaction_reference" type="text" placeholder="Optional UTR / Ref" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Payment Date</label>
                <input v-model="paymentForm.payment_date" type="date" required class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40" />
              </div>
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Notes / Remarks</label>
              <textarea v-model="paymentForm.notes" rows="2" class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs outline-none focus:ring-2 focus:ring-emerald-500/40"></textarea>
            </div>
            <div class="pt-2 flex justify-end gap-2.5">
              <button type="button" @click="showPaymentModal = false" class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:text-white">Cancel</button>
              <button type="submit" :disabled="submitting" class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-white font-semibold text-xs disabled:opacity-50">
                {{ submitting ? 'Saving...' : 'Save Deposit' }}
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
import apiClient from '@/api/axios';
import { formatRupee } from '@/utils/format';
import {
  Plus,
  Search,
  Loader2,
  X,
  WalletCards,
  CheckCircle2,
  Clock,
  Users,
  Pencil,
  Trash2,
  IndianRupee,
  MessageCircle,
} from 'lucide-vue-next';

const authStore = useAuthStore();

const canAddPool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool add'));
const canEditPool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool edit'));
const canDeletePool = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('monthly-pool delete'));

const loading = ref(true);
const submitting = ref(false);
const pools = ref([]);
const activeSummary = ref(null);
const months = ref({});
const defaults = ref({ month: new Date().getMonth() + 1, year: new Date().getFullYear() });
const pagination = ref({ current_page: 1, last_page: 1, per_page: 10, total: 0 });
const searchQuery = ref('');
const banner = ref({ type: 'success', message: '' });
const modalError = ref('');

const showCreateModal = ref(false);
const showEditModal = ref(false);
const showLedgerModal = ref(false);
const showPaymentModal = ref(false);
const ledgerLoading = ref(false);
const ledgerData = ref(null);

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
  banner.value = { message, type };
};

const fetchPools = async (page = 1) => {
  loading.value = true;
  try {
    const res = await apiClient.get('/monthly-pools', {
      params: { page, search: searchQuery.value },
    });
    if (res.data?.success) {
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
    const res = await apiClient.post('/monthly-pools', createForm.value);
    if (res.data?.success) {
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
    const res = await apiClient.put(`/monthly-pools/${editForm.value.id}`, {
      target_amount_per_member: editForm.value.target_amount_per_member,
      opening_balance: editForm.value.opening_balance,
      pool_status: editForm.value.pool_status,
      notes: editForm.value.notes,
    });
    if (res.data?.success) {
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
    const res = await apiClient.delete(`/monthly-pools/${pool.id}`);
    if (res.data?.success) {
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
    const res = await apiClient.get(`/monthly-pools/${poolId}`);
    if (res.data?.success) {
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
    if (res.data?.success) {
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

const sendWhatsAppReminder = async (contributionId) => {
  try {
    const res = await apiClient.get(`/monthly-pools/contributions/${contributionId}/whatsapp-reminder`);
    if (res.data?.success && res.data.url) {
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
