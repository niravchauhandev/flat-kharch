<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">House Guidelines</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Room Rules
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            {{ isAdmin
              ? 'Manage active room rules and review rule suggestions submitted by members.'
              : 'Read active room rules and suggest new rules for admin approval.' }}
          </p>
        </div>

        <button
          type="button"
          @click="openRuleModal()"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
          <Plus class="w-4 h-4 stroke-[2.5]" />
          <span>{{ isAdmin ? 'Add Rule' : 'Suggest Rule' }}</span>
        </button>
      </div>

      <!-- Feedback Banner -->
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

      <!-- KPI Summary Cards -->
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">Active Rules</span>
            <CheckCircle2 class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
            {{ summary.accepted_count }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Pending Suggestions</span>
            <Clock class="w-4 h-4 text-amber-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-amber-600 tabular-nums tracking-tight block leading-tight">
            {{ summary.pending_count }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Rejected</span>
            <XCircle class="w-4 h-4 text-rose-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-rose-600 tabular-nums tracking-tight block leading-tight">
            {{ summary.rejected_count }}
          </span>
        </div>
      </div>

      <!-- Listing Card -->
      <div class="fk-card overflow-hidden">
        <!-- Toolbar -->
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <select
              v-model="approvalFilter"
              @change="fetchRules(1)"
              aria-label="Filter by approval status"
              class="w-full sm:w-52 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option :value="2">Active Rules</option>
              <option :value="1">Pending Suggestions</option>
              <option :value="3">Rejected</option>
            </select>

            <select
              v-model="perPage"
              @change="fetchRules(1)"
              aria-label="Rows per page"
              class="w-full sm:w-28 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option :value="10">10 / page</option>
              <option :value="20">20 / page</option>
              <option :value="50">50 / page</option>
            </select>
          </div>

          <div class="relative w-full sm:w-64 sm:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              @input="handleSearchInput"
              type="text"
              placeholder="Search..."
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            />
          </div>
        </div>

        <!-- Loading State -->
        <div v-if="loading" class="py-12 px-4 text-center text-xs font-semibold text-slate-500 flex items-center justify-center gap-2">
          <Loader2 class="w-4 h-4 animate-spin text-sky-600" />
          <span>Please wait...</span>
        </div>

        <!-- Empty State -->
        <div v-else-if="rules.length === 0" class="py-12 px-4 text-center">
          <ScrollText class="w-8 h-8 text-slate-300 mx-auto mb-2.5" />
          <p class="text-sm font-bold text-slate-700">{{ emptyStateTitle }}</p>
          <p class="text-xs text-slate-500 mt-1">{{ emptyStateMessage }}</p>
        </div>

        <!-- Table View (Desktop) -->
        <div v-else class="hidden md:block overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th class="px-4 py-3 text-center w-14">#</th>
                <th class="px-4 py-3">Rule</th>
                <th class="px-4 py-3 w-36">{{ Number(approvalFilter) === 2 ? 'Added By' : 'Suggested By' }}</th>
                <th v-if="Number(approvalFilter) === 3" class="px-4 py-3 w-52">Reason</th>
                <th class="px-4 py-3 text-center w-28">Status</th>
                <th class="px-4 py-3 text-center w-48">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#EEF2F5] text-xs">
              <tr v-for="(rule, index) in rules" :key="rule.id" class="hover:bg-[#F8FAFC] transition">
                <td class="px-4 py-3.5 text-center font-bold text-slate-500 tabular-nums align-top">
                  {{ serialNumber(index) }}
                </td>
                <td class="px-4 py-3.5 align-top">
                  <p class="font-bold text-slate-900 text-[13px] leading-snug">{{ rule.title || '-' }}</p>
                  <p class="text-slate-600 mt-1 leading-relaxed whitespace-pre-line">{{ rule.description || '-' }}</p>
                </td>
                <td class="px-4 py-3.5 align-top">
                  <p class="font-semibold text-slate-800">{{ rule.suggested_by_name || '-' }}</p>
                  <p class="text-[11px] text-slate-400 mt-0.5">{{ rule.created_at || '-' }}</p>
                </td>
                <td v-if="Number(approvalFilter) === 3" class="px-4 py-3.5 align-top text-slate-600">
                  {{ rule.rejection_reason || '-' }}
                </td>
                <td class="px-4 py-3.5 text-center align-top">
                  <span
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                    :class="statusChipClass(rule.approval_status)"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="statusDotClass(rule.approval_status)"></span>
                    {{ rule.approval_status_label || '-' }}
                  </span>
                </td>
                <td class="px-4 py-3.5 text-center align-top">
                  <div class="inline-flex flex-wrap items-center justify-center gap-1.5">
                    <button
                      v-if="rule.can_review"
                      type="button"
                      :disabled="actionRuleId === rule.id"
                      @click="handleAccept(rule)"
                      class="px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-700 text-[11px] font-bold inline-flex items-center gap-1 transition cursor-pointer disabled:opacity-60"
                    >
                      <Loader2 v-if="actionRuleId === rule.id && actionType === 'accept'" class="w-3 h-3 animate-spin" />
                      <Check v-else class="w-3.5 h-3.5" />
                      <span>{{ actionRuleId === rule.id && actionType === 'accept' ? 'Please wait...' : 'Accept' }}</span>
                    </button>

                    <button
                      v-if="rule.can_review"
                      type="button"
                      :disabled="actionRuleId === rule.id"
                      @click="openRejectModal(rule)"
                      class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-600 text-[11px] font-bold inline-flex items-center gap-1 transition cursor-pointer disabled:opacity-60"
                    >
                      <X class="w-3.5 h-3.5" />
                      <span>Reject</span>
                    </button>

                    <button
                      v-if="rule.can_edit && !rule.can_review"
                      type="button"
                      @click="openRuleModal(rule)"
                      class="p-1.5 rounded-xl bg-slate-100 hover:bg-sky-50 text-slate-600 hover:text-sky-700 transition cursor-pointer"
                      title="Edit rule"
                      aria-label="Edit rule"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>

                    <button
                      v-if="rule.can_delete"
                      type="button"
                      @click="openDeleteModal(rule)"
                      class="p-1.5 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-600 hover:text-rose-600 transition cursor-pointer"
                      title="Delete rule"
                      aria-label="Delete rule"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>

                    <span v-if="!rule.can_review && !rule.can_edit && !rule.can_delete" class="text-slate-400">-</span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Mobile Cards -->
        <div v-if="!loading && rules.length > 0" class="md:hidden divide-y divide-[#EEF2F5]">
          <div v-for="(rule, index) in rules" :key="`mobile-${rule.id}`" class="p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="flex items-start gap-2 min-w-0">
                <span class="px-2 py-0.5 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-bold tabular-nums shrink-0 mt-0.5">
                  #{{ serialNumber(index) }}
                </span>
                <p class="font-bold text-slate-900 text-sm leading-snug">{{ rule.title || '-' }}</p>
              </div>
              <span
                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                :class="statusChipClass(rule.approval_status)"
              >
                <span class="w-1.5 h-1.5 rounded-full" :class="statusDotClass(rule.approval_status)"></span>
                {{ rule.approval_status_label || '-' }}
              </span>
            </div>

            <p class="text-xs text-slate-600 leading-relaxed whitespace-pre-line">{{ rule.description || '-' }}</p>

            <div class="flex items-center justify-between text-[11px] text-slate-500">
              <span>{{ rule.suggested_by_name || '-' }}</span>
              <span>{{ rule.created_at || '-' }}</span>
            </div>

            <p v-if="Number(approvalFilter) === 3 && rule.rejection_reason && rule.rejection_reason !== '-'" class="text-[11px] font-semibold text-rose-600 bg-rose-50 border border-rose-100 rounded-xl px-3 py-2">
              Reason: {{ rule.rejection_reason }}
            </p>

            <div v-if="rule.can_review || rule.can_edit || rule.can_delete" class="flex flex-wrap items-center gap-2 pt-1">
              <button
                v-if="rule.can_review"
                type="button"
                :disabled="actionRuleId === rule.id"
                @click="handleAccept(rule)"
                class="flex-1 px-3 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-700 text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
              >
                <Loader2 v-if="actionRuleId === rule.id && actionType === 'accept'" class="w-3.5 h-3.5 animate-spin" />
                <Check v-else class="w-3.5 h-3.5" />
                <span>{{ actionRuleId === rule.id && actionType === 'accept' ? 'Please wait...' : 'Accept' }}</span>
              </button>

              <button
                v-if="rule.can_review"
                type="button"
                :disabled="actionRuleId === rule.id"
                @click="openRejectModal(rule)"
                class="flex-1 px-3 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-600 text-xs font-bold inline-flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
              >
                <X class="w-3.5 h-3.5" />
                <span>Reject</span>
              </button>

              <button
                v-if="rule.can_edit && !rule.can_review"
                type="button"
                @click="openRuleModal(rule)"
                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-sky-50 text-slate-700 hover:text-sky-700 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
              >
                <Pencil class="w-3.5 h-3.5" />
                <span>Edit</span>
              </button>

              <button
                v-if="rule.can_delete"
                type="button"
                @click="openDeleteModal(rule)"
                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-rose-50 text-slate-700 hover:text-rose-600 text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer"
              >
                <Trash2 class="w-3.5 h-3.5" />
                <span>Delete</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Pagination Footer -->
        <div
          v-if="!loading && pagination.total > 0"
          class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] bg-[#F8FAFC] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 text-xs"
        >
          <p class="text-slate-500 font-medium">
            Showing <span class="font-bold text-slate-800">{{ pagination.from }}</span> to
            <span class="font-bold text-slate-800">{{ pagination.to }}</span> of
            <span class="font-bold text-slate-800">{{ pagination.total }}</span> results
          </p>

          <div class="flex items-center gap-1.5">
            <button
              type="button"
              :disabled="pagination.current_page <= 1"
              @click="fetchRules(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 font-bold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="page in visiblePages"
              :key="page"
              type="button"
              @click="fetchRules(page)"
              class="w-8 h-8 rounded-xl font-bold text-xs transition cursor-pointer"
              :class="page === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50'"
            >
              {{ page }}
            </button>

            <button
              type="button"
              :disabled="pagination.current_page >= pagination.last_page"
              @click="fetchRules(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 font-bold hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Add / Suggest / Edit Rule Modal -->
    <div
      v-if="showRuleModal"
      @click.self="closeRuleModal"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-lg rounded-[24px] border border-[#E6ECF0] shadow-2xl overflow-hidden fk-animate-up">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between gap-3">
          <h3 class="text-base font-extrabold text-slate-900">
            {{ ruleForm.id ? 'Edit Room Rule' : (isAdmin ? 'Add Room Rule' : 'Suggest Room Rule') }}
          </h3>
          <button
            type="button"
            @click="closeRuleModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-600 cursor-pointer"
            aria-label="Close modal"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitRuleForm" class="p-5 space-y-4">
          <div v-if="formErrors.general" class="px-3.5 py-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
            {{ formErrors.general }}
          </div>

          <div>
            <label for="rule-title" class="block text-xs font-bold text-slate-700 mb-1.5">
              Rule Title <span class="text-rose-500">*</span>
            </label>
            <input
              id="rule-title"
              v-model="ruleForm.title"
              @input="clearFieldError('title')"
              type="text"
              maxlength="150"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
              :class="formErrors.title ? 'border-rose-400' : 'border-[#E6ECF0]'"
            />
            <p v-if="formErrors.title" class="text-[11px] font-semibold text-rose-600 mt-1">{{ formErrors.title }}</p>
          </div>

          <div>
            <label for="rule-description" class="block text-xs font-bold text-slate-700 mb-1.5">
              Rule Details <span class="text-rose-500">*</span>
            </label>
            <textarea
              id="rule-description"
              v-model="ruleForm.description"
              @input="clearFieldError('description')"
              rows="4"
              maxlength="2000"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition resize-none"
              :class="formErrors.description ? 'border-rose-400' : 'border-[#E6ECF0]'"
            ></textarea>
            <p v-if="formErrors.description" class="text-[11px] font-semibold text-rose-600 mt-1">{{ formErrors.description }}</p>
          </div>

          <div v-if="isAdmin">
            <label for="rule-order" class="block text-xs font-bold text-slate-700 mb-1.5">
              Display Order
            </label>
            <input
              id="rule-order"
              v-model.number="ruleForm.display_order"
              @input="clearFieldError('display_order')"
              type="number"
              min="1"
              max="999"
              class="w-full sm:w-36 px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
              :class="formErrors.display_order ? 'border-rose-400' : 'border-[#E6ECF0]'"
            />
            <p v-if="formErrors.display_order" class="text-[11px] font-semibold text-rose-600 mt-1">{{ formErrors.display_order }}</p>
          </div>

          <div class="pt-2 flex items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeRuleModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submittingRule"
              class="px-4 py-2.5 rounded-xl fk-btn-blue text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="submittingRule" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ submittingRule ? 'Please wait...' : (ruleForm.id ? 'Update Rule' : (isAdmin ? 'Save Rule' : 'Submit Suggestion')) }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Reject Suggestion Modal -->
    <div
      v-if="showRejectModal"
      @click.self="closeRejectModal"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-md rounded-[24px] border border-[#E6ECF0] shadow-2xl overflow-hidden fk-animate-up">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between gap-3">
          <h3 class="text-base font-extrabold text-slate-900">Reject Rule Suggestion</h3>
          <button
            type="button"
            @click="closeRejectModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-600 cursor-pointer"
            aria-label="Close modal"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitReject" class="p-5 space-y-4">
          <p class="text-xs text-slate-600 leading-relaxed">
            Reject <span class="font-bold text-slate-900">{{ targetRule?.title || '-' }}</span>?
          </p>

          <div>
            <label for="rejection-reason" class="block text-xs font-bold text-slate-700 mb-1.5">
              Reason (Optional)
            </label>
            <textarea
              id="rejection-reason"
              v-model="rejectionReason"
              @input="rejectError = ''"
              rows="3"
              maxlength="255"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-rose-300 focus:bg-white transition resize-none"
              :class="rejectError ? 'border-rose-400' : 'border-[#E6ECF0]'"
            ></textarea>
            <p v-if="rejectError" class="text-[11px] font-semibold text-rose-600 mt-1">{{ rejectError }}</p>
          </div>

          <div class="pt-1 flex items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeRejectModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="rejecting"
              class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="rejecting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ rejecting ? 'Please wait...' : 'Confirm Reject' }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div
      v-if="showDeleteModal"
      @click.self="closeDeleteModal"
      class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-center justify-center p-4"
    >
      <div class="bg-white w-full max-w-md rounded-[24px] border border-[#E6ECF0] shadow-2xl overflow-hidden fk-animate-up">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between gap-3">
          <h3 class="text-base font-extrabold text-slate-900">Delete Room Rule</h3>
          <button
            type="button"
            @click="closeDeleteModal"
            class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 flex items-center justify-center text-slate-600 cursor-pointer"
            aria-label="Close modal"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <div class="p-5 space-y-4">
          <p class="text-xs text-slate-600 leading-relaxed">
            Are you sure you want to delete <span class="font-bold text-slate-900">{{ targetRule?.title || '-' }}</span>?
          </p>

          <div class="flex items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeDeleteModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50 text-xs font-bold cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="button"
              :disabled="deleting"
              @click="confirmDelete"
              class="px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="deleting" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ deleting ? 'Please wait...' : 'Delete' }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import AppLayout from '@/components/layout/AppLayout.vue';
import {
  Plus,
  Search,
  CheckCircle2,
  Clock,
  XCircle,
  Check,
  X,
  Pencil,
  Trash2,
  Loader2,
  ScrollText,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const isAdmin = ref(authStore.isAdmin);

const rules = ref([]);
const summary = ref({
  accepted_count: 0,
  pending_count: 0,
  rejected_count: 0,
});
const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const loading = ref(false);
const approvalFilter = ref(2);
const perPage = ref(10);
const searchQuery = ref('');
let searchTimeout = null;

const feedback = ref({
  type: 'success',
  message: '',
});

const showRuleModal = ref(false);
const submittingRule = ref(false);
const ruleForm = ref({
  id: null,
  title: '',
  description: '',
  display_order: 1,
});
const formErrors = ref({
  title: '',
  description: '',
  display_order: '',
  general: '',
});

const showRejectModal = ref(false);
const rejecting = ref(false);
const rejectionReason = ref('');
const rejectError = ref('');

const showDeleteModal = ref(false);
const deleting = ref(false);

const targetRule = ref(null);
const actionRuleId = ref(null);
const actionType = ref('');

const emptyStateTitle = computed(() => {
  if (Number(approvalFilter.value) === 1) return 'No pending suggestions';
  if (Number(approvalFilter.value) === 3) return 'No rejected suggestions';
  return 'No active room rules yet';
});

const emptyStateMessage = computed(() => {
  if (Number(approvalFilter.value) === 1) {
    return isAdmin.value
      ? 'Rule suggestions from members will appear here for review.'
      : 'Use Suggest Rule to submit a new rule for admin approval.';
  }
  if (Number(approvalFilter.value) === 3) {
    return 'Rejected suggestions will be listed here.';
  }
  return isAdmin.value
    ? 'Use Add Rule to publish your first room rule.'
    : 'Rules approved by admin will appear here.';
});

const visiblePages = computed(() => {
  const totalPages = pagination.value.last_page;
  const current = pagination.value.current_page;
  const pages = [];
  const start = Math.max(1, current - 2);
  const end = Math.min(totalPages, current + 2);
  for (let page = start; page <= end; page += 1) {
    pages.push(page);
  }
  return pages;
});

const serialNumber = (index) => {
  return (pagination.value.current_page - 1) * pagination.value.per_page + index + 1;
};

const statusChipClass = (approvalStatus) => {
  if (Number(approvalStatus) === 2) return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
  if (Number(approvalStatus) === 1) return 'bg-amber-50 text-amber-700 border border-amber-200';
  if (Number(approvalStatus) === 3) return 'bg-rose-50 text-rose-700 border border-rose-200';
  return 'bg-slate-100 text-slate-600 border border-slate-200';
};

const statusDotClass = (approvalStatus) => {
  if (Number(approvalStatus) === 2) return 'bg-emerald-500';
  if (Number(approvalStatus) === 1) return 'bg-amber-500';
  if (Number(approvalStatus) === 3) return 'bg-rose-500';
  return 'bg-slate-400';
};

const showFeedback = (type, message) => {
  feedback.value = { type, message };
};

const fetchRules = async (page = 1) => {
  loading.value = true;
  try {
    const response = await apiClient.post('/room-rules', {
        page,
        per_page: perPage.value,
        approval_status: approvalFilter.value,
        search: searchQuery.value.trim(),
      });

    if (response.data?.status === 'success') {
      rules.value = response.data.data.rules || [];
      summary.value = response.data.data.summary || summary.value;
      pagination.value = response.data.data.pagination || pagination.value;
      isAdmin.value = Boolean(response.data.data.is_admin);
    }
  } catch (err) {
    showFeedback('error', err.response?.data?.message || 'Unable to load room rules.');
  } finally {
    loading.value = false;
  }
};

const handleSearchInput = () => {
  clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchRules(1);
  }, 300);
};

const resetRuleForm = () => {
  ruleForm.value = {
    id: null,
    title: '',
    description: '',
    display_order: 1,
  };
  formErrors.value = {
    title: '',
    description: '',
    display_order: '',
    general: '',
  };
};

const clearFieldError = (field) => {
  if (formErrors.value[field]) {
    formErrors.value[field] = '';
  }
  formErrors.value.general = '';
};

const openRuleModal = (rule = null) => {
  resetRuleForm();
  if (rule) {
    ruleForm.value = {
      id: rule.id,
      title: rule.title || '',
      description: rule.description || '',
      display_order: Number(rule.display_order) || 1,
    };
  }
  showRuleModal.value = true;
};

const closeRuleModal = () => {
  showRuleModal.value = false;
  resetRuleForm();
};

const submitRuleForm = async () => {
  formErrors.value = {
    title: '',
    description: '',
    display_order: '',
    general: '',
  };

  if (!ruleForm.value.title.trim()) {
    formErrors.value.title = 'Rule title is required.';
  }
  if (!ruleForm.value.description.trim()) {
    formErrors.value.description = 'Rule details are required.';
  }
  if (isAdmin.value && (!ruleForm.value.display_order || Number(ruleForm.value.display_order) < 1)) {
    formErrors.value.display_order = 'Display order must be at least 1.';
  }

  if (formErrors.value.title || formErrors.value.description || formErrors.value.display_order) {
    return;
  }

  submittingRule.value = true;
  try {
    const payload = {
      title: ruleForm.value.title.trim(),
      description: ruleForm.value.description.trim(),
    };
    if (isAdmin.value) {
      payload.display_order = Number(ruleForm.value.display_order) || 1;
    }

    const response = ruleForm.value.id
      ? await apiClient.post(`/room-rules/update/${ruleForm.value.id}`, payload)
      : await apiClient.post('/room-rules/store', payload);

    if (response.data?.status === 'success') {
      const wasEditing = Boolean(ruleForm.value.id);
      closeRuleModal();
      showFeedback('success', response.data.message || 'Saved successfully.');

      if (!wasEditing && !isAdmin.value) {
        approvalFilter.value = 1;
      } else if (!wasEditing && isAdmin.value) {
        approvalFilter.value = 2;
      }
      await fetchRules(1);
    }
  } catch (err) {
    const apiErrors = err.response?.data?.errors;
    if (apiErrors) {
      formErrors.value.title = apiErrors.title?.[0] || '';
      formErrors.value.description = apiErrors.description?.[0] || '';
      formErrors.value.display_order = apiErrors.display_order?.[0] || '';
    } else {
      formErrors.value.general = err.response?.data?.message || 'Unable to save room rule.';
    }
  } finally {
    submittingRule.value = false;
  }
};

const resolvePageAfterRemoval = () => {
  if (rules.value.length <= 1 && pagination.value.current_page > 1) {
    return pagination.value.current_page - 1;
  }
  return pagination.value.current_page;
};

const handleAccept = async (rule) => {
  actionRuleId.value = rule.id;
  actionType.value = 'accept';
  try {
    const response = await apiClient.post(`/room-rules/${rule.id}/accept`);
    if (response.data?.status === 'success') {
      const nextPage = resolvePageAfterRemoval();
      showFeedback('success', response.data.message || 'Rule accepted.');
      await fetchRules(nextPage);
    }
  } catch (err) {
    showFeedback('error', err.response?.data?.message || 'Unable to accept rule.');
  } finally {
    actionRuleId.value = null;
    actionType.value = '';
  }
};

const openRejectModal = (rule) => {
  targetRule.value = rule;
  rejectionReason.value = '';
  rejectError.value = '';
  showRejectModal.value = true;
};

const closeRejectModal = () => {
  showRejectModal.value = false;
  targetRule.value = null;
  rejectionReason.value = '';
  rejectError.value = '';
};

const submitReject = async () => {
  if (!targetRule.value) return;
  rejecting.value = true;
  rejectError.value = '';
  try {
    const response = await apiClient.post(`/room-rules/${targetRule.value.id}/reject`, {
      rejection_reason: rejectionReason.value.trim(),
    });
    if (response.data?.status === 'success') {
      const nextPage = resolvePageAfterRemoval();
      closeRejectModal();
      showFeedback('success', response.data.message || 'Rule rejected.');
      await fetchRules(nextPage);
    }
  } catch (err) {
    const apiErrors = err.response?.data?.errors;
    rejectError.value = apiErrors?.rejection_reason?.[0] || err.response?.data?.message || 'Unable to reject rule.';
  } finally {
    rejecting.value = false;
  }
};

const openDeleteModal = (rule) => {
  targetRule.value = rule;
  showDeleteModal.value = true;
};

const closeDeleteModal = () => {
  showDeleteModal.value = false;
  targetRule.value = null;
};

const confirmDelete = async () => {
  if (!targetRule.value) return;
  deleting.value = true;
  try {
    const response = await apiClient.post(`/room-rules/delete/${targetRule.value.id}`);
    if (response.data?.status === 'success') {
      const nextPage = resolvePageAfterRemoval();
      closeDeleteModal();
      showFeedback('success', response.data.message || 'Room rule deleted.');
      await fetchRules(nextPage);
    }
  } catch (err) {
    closeDeleteModal();
    showFeedback('error', err.response?.data?.message || 'Unable to delete room rule.');
  } finally {
    deleting.value = false;
  }
};

onMounted(() => {
  fetchRules(1);
});
</script>
