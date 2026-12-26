<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Hero Header -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Roommate Directory</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Flat Members
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Manage roommates, login access &amp; role permissions
          </p>
        </div>

        <button
          v-if="canAddMember"
          @click="openAddModal"
          class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer self-start sm:self-auto"
        >
          <UserPlus class="w-4 h-4" />
          <span>Add Flatmate</span>
        </button>
      </div>

      <!-- Compact Summary Strip -->
      <div class="grid grid-cols-3 gap-2.5 sm:gap-3">
        <div class="fk-card-green rounded-[18px] p-3.5 text-center">
          <span class="block text-xl sm:text-2xl font-extrabold text-[#064E3B] tabular-nums">{{ activeCount }}</span>
          <span class="text-[11px] font-bold text-[#065F46]">Active</span>
        </div>
        <div class="fk-card p-3.5 text-center">
          <span class="block text-xl sm:text-2xl font-extrabold text-sky-600 tabular-nums">{{ adminCount }}</span>
          <span class="text-[11px] font-bold text-slate-500">Admin</span>
        </div>
        <div class="fk-card p-3.5 text-center">
          <span class="block text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">{{ summary.total }}</span>
          <span class="text-[11px] font-bold text-slate-500">Total</span>
        </div>
      </div>

      <!-- Toolbar Filters & Right-Aligned Search -->
      <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
        <div class="flex gap-2">
          <select
            v-model="roleFilter"
            @change="handleFilterChange"
            class="flex-1 sm:w-36 px-3.5 py-2.5 fk-input text-xs font-semibold"
          >
            <option value="">All Roles</option>
            <option :value="1">Admin</option>
            <option :value="2">Member</option>
          </select>

          <select
            v-model="statusFilter"
            @change="handleFilterChange"
            class="flex-1 sm:w-36 px-3.5 py-2.5 fk-input text-xs font-semibold"
          >
            <option value="">All Status</option>
            <option :value="1">Active</option>
            <option :value="2">Inactive</option>
          </select>
        </div>

        <div class="relative w-full sm:w-64 sm:ml-auto">
          <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            v-model="searchQuery"
            @input="handleSearchInput"
            type="text"
            placeholder="Search..."
            class="w-full pl-10 pr-4 py-2.5 fk-input text-xs"
          />
        </div>
      </div>

      <!-- Loading State -->
      <div v-if="loading" class="py-12 flex flex-col items-center justify-center text-slate-500 fk-card">
        <Loader2 class="w-8 h-8 animate-spin text-sky-500 mb-2" />
        <span class="text-xs font-semibold">Loading flatmates...</span>
      </div>

      <!-- Empty State -->
      <div v-else-if="members.length === 0" class="py-12 text-center fk-card p-6">
        <p class="text-sm font-bold text-slate-800">No flatmates found</p>
        <p class="text-xs text-slate-500 mt-1">Try adjusting your search or filters.</p>
      </div>

      <!-- Members Table (Desktop) & Cards (Mobile) -->
      <div v-else class="fk-card overflow-hidden">
        <div class="hidden md:block overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-[#F8FAFC] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th class="py-3 px-4 text-center w-14">#</th>
                <th class="py-3 px-4">Member</th>
                <th class="py-3 px-4">Phone</th>
                <th class="py-3 px-4">Email</th>
                <th class="py-3 px-4 text-center">Role</th>
                <th class="py-3 px-4 text-center">Status</th>
                <th class="py-3 px-4">Joined</th>
                <th class="py-3 px-4 text-center">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[#EEF2F5] text-xs">
              <tr
                v-for="(member, index) in members"
                :key="member.id"
                class="hover:bg-[#F8FAFC]/80 transition"
              >
                <td class="py-3 px-4 text-center font-bold text-slate-500 tabular-nums">
                  {{ rowNumber(index) }}
                </td>
                <td class="py-3 px-4">
                  <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-[#F0F9FF] border border-sky-200/80 flex items-center justify-center text-sky-600 font-extrabold text-sm overflow-hidden shrink-0">
                      <img v-if="member.avatar_url" :src="member.avatar_url" :alt="member.name" class="w-full h-full object-cover" />
                      <span v-else>{{ member.name ? member.name[0].toUpperCase() : '-' }}</span>
                    </div>
                    <span class="font-extrabold text-slate-900 truncate">{{ member.name || '-' }}</span>
                  </div>
                </td>
                <td class="py-3 px-4 text-slate-600 font-medium tabular-nums">{{ member.phone || '-' }}</td>
                <td class="py-3 px-4 text-slate-600 font-medium max-w-[200px] truncate">{{ member.email || '-' }}</td>
                <td class="py-3 px-4 text-center">
                  <span
                    class="text-[10px] px-2.5 py-0.5 rounded-full font-bold inline-block"
                    :class="Number(member.role) === 1 ? 'bg-sky-100 text-sky-700' : 'bg-[#ECF1F4] text-slate-600'"
                  >
                    {{ Number(member.role) === 1 ? 'Admin' : 'Member' }}
                  </span>
                </td>
                <td class="py-3 px-4 text-center">
                  <span
                    class="inline-flex items-center gap-1.5 font-bold text-[11px] px-2.5 py-0.5 rounded-full"
                    :class="Number(member.status) === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-100 text-rose-700'"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="Number(member.status) === 1 ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                    {{ Number(member.status) === 1 ? 'Active' : 'Inactive' }}
                  </span>
                </td>
                <td class="py-3 px-4 text-slate-500 tabular-nums">{{ member.created_at?.split(' ')[0] || '-' }}</td>
                <td class="py-3 px-4">
                  <div class="flex items-center justify-center gap-1">
                    <button
                      v-if="canToggleStatus && member.id !== authStore.user?.id"
                      @click="openStatusModal(member)"
                      :title="Number(member.status) === 1 ? 'Deactivate' : 'Activate'"
                      class="p-2 rounded-xl transition cursor-pointer"
                      :class="Number(member.status) === 1 ? 'bg-amber-50 hover:bg-amber-100 text-amber-600' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-600'"
                    >
                      <UserX v-if="Number(member.status) === 1" class="w-3.5 h-3.5" />
                      <UserCheck v-else class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canEditMember"
                      @click="openEditModal(member)"
                      title="Edit Member"
                      class="p-2 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-600 transition cursor-pointer"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>
                    <button
                      v-if="canDeleteMember && member.id !== authStore.user?.id"
                      @click="openDeleteModal(member)"
                      title="Delete Member"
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

        <div class="md:hidden divide-y divide-[#EEF2F5]">
          <div
            v-for="(member, index) in members"
            :key="member.id"
            class="p-4 flex flex-col gap-3"
          >
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <span class="text-[11px] font-bold text-slate-400 tabular-nums w-5 text-center shrink-0">
                  {{ rowNumber(index) }}
                </span>
                <div class="w-11 h-11 rounded-2xl bg-[#F0F9FF] border border-sky-200/80 flex items-center justify-center text-sky-600 font-extrabold text-base overflow-hidden shrink-0">
                  <img v-if="member.avatar_url" :src="member.avatar_url" :alt="member.name" class="w-full h-full object-cover" />
                  <span v-else>{{ member.name ? member.name[0].toUpperCase() : '-' }}</span>
                </div>
                <div class="min-w-0">
                  <h3 class="text-[14px] font-extrabold text-slate-900 flex items-center gap-1.5 flex-wrap leading-snug">
                    <span class="truncate">{{ member.name || '-' }}</span>
                    <span
                      class="text-[10px] px-2 py-0.5 rounded-full font-bold"
                      :class="Number(member.role) === 1 ? 'bg-sky-100 text-sky-700' : 'bg-[#ECF1F4] text-slate-600'"
                    >
                      {{ Number(member.role) === 1 ? 'Admin' : 'Member' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-500 mt-0.5">{{ member.phone || '-' }}</p>
                </div>
              </div>

              <div class="flex items-center gap-1 shrink-0">
                <button
                  v-if="canEditMember"
                  @click="openEditModal(member)"
                  title="Edit Member"
                  class="p-2 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-600 transition cursor-pointer"
                >
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canDeleteMember && member.id !== authStore.user?.id"
                  @click="openDeleteModal(member)"
                  title="Delete Member"
                  class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>

            <div class="pl-8 space-y-1.5 text-xs">
              <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500 font-medium">Email</span>
                <span class="text-slate-800 font-semibold truncate max-w-[190px]">{{ member.email || '-' }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Status</span>
                <span
                  class="inline-flex items-center gap-1.5 font-bold text-[11px] px-2.5 py-0.5 rounded-full"
                  :class="Number(member.status) === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-100 text-rose-700'"
                >
                  <span class="w-1.5 h-1.5 rounded-full" :class="Number(member.status) === 1 ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                  {{ Number(member.status) === 1 ? 'Active' : 'Inactive' }}
                </span>
              </div>
            </div>

            <div class="pl-8 pt-2 border-t border-[#EEF2F5] flex items-center justify-between">
              <button
                v-if="canToggleStatus && member.id !== authStore.user?.id"
                @click="openStatusModal(member)"
                class="text-[11px] font-bold transition cursor-pointer"
                :class="Number(member.status) === 1 ? 'text-amber-600 hover:text-amber-700' : 'text-emerald-600 hover:text-emerald-700'"
              >
                {{ Number(member.status) === 1 ? 'Deactivate' : 'Activate' }}
              </button>
              <span v-else class="text-[11px] font-semibold text-sky-600">
                {{ member.id === authStore.user?.id ? 'Current Session' : '' }}
              </span>
              <span class="text-[11px] text-slate-400">Joined {{ member.created_at?.split(' ')[0] || '-' }}</span>
            </div>
          </div>
        </div>

        <!-- Pagination Footer -->
        <div class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] bg-[#F8FAFC] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
          <p class="text-[11px] font-semibold text-slate-500 tabular-nums">
            Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} results
          </p>
          <div class="flex items-center gap-1.5 self-start sm:self-auto">
            <button
              type="button"
              :disabled="pagination.current_page <= 1"
              @click="goToPage(pagination.current_page - 1)"
              class="px-3 py-1.5 rounded-xl border border-[#DCE4EA] bg-white text-[11px] font-bold text-slate-600 hover:bg-slate-100 disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
            >
              Prev
            </button>
            <button
              v-for="page in visiblePages"
              :key="page"
              type="button"
              @click="goToPage(page)"
              class="min-w-[30px] h-[30px] px-2 rounded-xl text-[11px] font-bold transition cursor-pointer tabular-nums"
              :class="page === pagination.current_page ? 'fk-btn-blue' : 'border border-[#DCE4EA] bg-white text-slate-600 hover:bg-slate-100'"
            >
              {{ page }}
            </button>
            <button
              type="button"
              :disabled="pagination.current_page >= pagination.last_page"
              @click="goToPage(pagination.current_page + 1)"
              class="px-3 py-1.5 rounded-xl border border-[#DCE4EA] bg-white text-[11px] font-bold text-slate-600 hover:bg-slate-100 disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>

      <!-- Add / Edit Member Modal -->
      <div
        v-if="showModal"
        @click.self="closeModal"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div
          role="dialog"
          aria-modal="true"
          aria-labelledby="member-modal-title"
          class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-[460px] shadow-2xl fk-animate-up max-h-[90vh] flex flex-col overflow-hidden"
        >
          <!-- Sticky Modal Header -->
          <div class="shrink-0 px-5 sm:px-6 pt-3.5 sm:pt-5 pb-3.5 border-b border-[#EEF2F5] bg-white">
            <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-3 sm:hidden"></div>
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <h2 id="member-modal-title" class="text-[17px] font-extrabold text-slate-900 tracking-tight leading-tight">
                  {{ isEditMode ? 'Edit Flatmate Details' : 'Add New Flatmate' }}
                </h2>
                <p class="text-[11px] font-medium text-slate-500 mt-0.5">
                  {{ isEditMode ? 'Update profile, login details & account status' : 'Create roommate profile and login credentials' }}
                </p>
              </div>
              <button
                type="button"
                @click="closeModal"
                aria-label="Close modal"
                class="w-8 h-8 rounded-xl bg-[#F5F7F8] hover:bg-slate-200/80 flex items-center justify-center text-slate-500 hover:text-slate-700 transition cursor-pointer shrink-0"
              >
                <X class="w-4 h-4" />
              </button>
            </div>
          </div>

          <!-- Form wrapping scrollable body + sticky footer -->
          <form @submit.prevent="saveMember" novalidate class="flex flex-col flex-1 min-h-0 overflow-hidden">
            <div class="flex-1 min-h-0 overflow-y-auto px-5 sm:px-6 py-4 space-y-3.5 fk-modal-scroll">
              <div v-if="modalError" class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-semibold">
                {{ modalError }}
              </div>

              <!-- Profile Photo Upload -->
              <div class="p-3 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0]">
                <div class="flex items-center gap-3.5">
                  <div class="w-13 h-13 rounded-2xl bg-sky-50 border border-sky-200/80 overflow-hidden flex items-center justify-center text-sky-600 font-extrabold text-base shrink-0 shadow-xs">
                    <img v-if="avatarPreview" :src="avatarPreview" alt="Profile preview" class="w-full h-full object-cover" />
                    <span v-else>{{ avatarInitials }}</span>
                  </div>
                  <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-1.5 mb-1.5">
                      <span class="text-xs font-bold text-slate-700">Profile Photo</span>
                      <span class="text-[10px] font-semibold text-slate-400">(Optional)</span>
                    </div>
                    <div class="flex items-center flex-wrap gap-2">
                      <input
                        ref="avatarInputRef"
                        type="file"
                        accept=".png,.jpg,.jpeg"
                        class="sr-only"
                        @change="handleAvatarChange"
                      />
                      <button
                        type="button"
                        @click="triggerAvatarPicker"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-sky-100 hover:bg-sky-200/80 text-sky-700 text-[11px] font-bold transition cursor-pointer"
                      >
                        <Upload class="w-3.5 h-3.5" />
                        <span>{{ avatarFile ? 'Change Photo' : 'Choose Photo' }}</span>
                      </button>
                      <button
                        v-if="avatarFile"
                        type="button"
                        @click="clearSelectedAvatar"
                        class="text-[11px] font-bold text-rose-600 hover:text-rose-700 cursor-pointer"
                      >
                        Remove
                      </button>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-1 truncate">
                      {{ avatarFile ? avatarFile.name : 'PNG, JPG, JPEG only • Max 2MB' }}
                    </p>
                  </div>
                </div>
                <p v-if="fieldErrors.avatar" class="text-[11px] font-semibold text-rose-600 mt-1.5">
                  {{ fieldErrors.avatar }}
                </p>
              </div>

              <!-- Full Name -->
              <div>
                <label for="member-name" class="block text-xs font-bold text-slate-700 mb-1.5">
                  Full Name <span class="text-rose-500">*</span>
                </label>
                <input
                  id="member-name"
                  v-model="form.name"
                  @input="clearFieldError('name')"
                  type="text"
                  maxlength="100"
                  autocomplete="name"
                  class="w-full h-[42px] px-3.5 fk-input text-[13px] font-medium"
                  :class="fieldErrors.name ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                />
                <p v-if="fieldErrors.name" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ fieldErrors.name }}
                </p>
              </div>

              <!-- Email -->
              <div>
                <label for="member-email" class="block text-xs font-bold text-slate-700 mb-1.5">
                  Email <span class="text-rose-500">*</span>
                </label>
                <input
                  id="member-email"
                  v-model="form.email"
                  @input="clearFieldError('email')"
                  type="email"
                  maxlength="150"
                  autocomplete="email"
                  class="w-full h-[42px] px-3.5 fk-input text-[13px] font-medium"
                  :class="fieldErrors.email ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                />
                <p v-if="fieldErrors.email" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ fieldErrors.email }}
                </p>
              </div>

              <!-- Mobile Number -->
              <div>
                <label for="member-phone" class="block text-xs font-bold text-slate-700 mb-1.5">
                  Mobile Number <span class="text-rose-500">*</span>
                </label>
                <input
                  id="member-phone"
                  v-model="form.phone"
                  @input="handlePhoneInput"
                  type="tel"
                  inputmode="numeric"
                  maxlength="10"
                  autocomplete="tel"
                  class="w-full h-[42px] px-3.5 fk-input text-[13px] font-medium tabular-nums"
                  :class="fieldErrors.phone ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                />
                <p v-if="fieldErrors.phone" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ fieldErrors.phone }}
                </p>
              </div>

              <!-- Password -->
              <div>
                <label for="member-password" class="block text-xs font-bold text-slate-700 mb-1.5">
                  Password <span v-if="!isEditMode" class="text-rose-500">*</span>
                </label>
                <div class="relative">
                  <input
                    id="member-password"
                    v-model="form.password"
                    @input="clearFieldError('password')"
                    :type="showPassword ? 'text' : 'password'"
                    minlength="6"
                    autocomplete="new-password"
                    class="w-full h-[42px] pl-3.5 pr-10 fk-input text-[13px] font-medium"
                    :class="fieldErrors.password ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                  />
                  <button
                    type="button"
                    @click="showPassword = !showPassword"
                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                    class="absolute right-3 top-1/2 -translate-y-1/2 text-slate-400 hover:text-sky-600 transition cursor-pointer"
                  >
                    <EyeOff v-if="showPassword" class="w-4 h-4" />
                    <Eye v-else class="w-4 h-4" />
                  </button>
                </div>
                <p v-if="fieldErrors.password" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ fieldErrors.password }}
                </p>
              </div>

              <!-- Role & Status -->
              <div class="grid grid-cols-2 gap-3">
                <div>
                  <label for="member-role" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Role <span class="text-rose-500">*</span>
                  </label>
                  <div class="relative">
                    <select
                      id="member-role"
                      v-model.number="form.role"
                      @change="clearFieldError('role')"
                      class="w-full h-[42px] pl-3.5 pr-9 fk-input text-[13px] font-medium appearance-none cursor-pointer"
                      :class="fieldErrors.role ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                    >
                      <option :value="2">Flat Member</option>
                      <option :value="1">Admin</option>
                    </select>
                    <ChevronDown class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                  </div>
                  <p v-if="fieldErrors.role" class="text-[11px] font-semibold text-rose-600 mt-1">
                    {{ fieldErrors.role }}
                  </p>
                </div>

                <div>
                  <label for="member-status" class="block text-xs font-bold text-slate-700 mb-1.5">
                    Status <span class="text-rose-500">*</span>
                  </label>
                  <div class="relative">
                    <select
                      id="member-status"
                      v-model.number="form.status"
                      @change="clearFieldError('status')"
                      class="w-full h-[42px] pl-3.5 pr-9 fk-input text-[13px] font-medium appearance-none cursor-pointer"
                      :class="fieldErrors.status ? '!border-rose-400 focus:!border-rose-500 focus:!shadow-[0_0_0_3px_rgba(244,63,94,0.18)]' : ''"
                    >
                      <option :value="1">Active</option>
                      <option :value="2">Inactive</option>
                    </select>
                    <ChevronDown class="w-4 h-4 text-slate-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                  </div>
                  <p v-if="fieldErrors.status" class="text-[11px] font-semibold text-rose-600 mt-1">
                    {{ fieldErrors.status }}
                  </p>
                </div>
              </div>
            </div>

            <!-- Sticky Modal Footer -->
            <div class="shrink-0 px-5 sm:px-6 py-3.5 border-t border-[#EEF2F5] bg-[#F8FAFC] flex items-center justify-end gap-2.5">
              <button
                type="button"
                @click="closeModal"
                class="px-4 py-2.5 rounded-xl bg-white border border-[#DCE4EA] hover:bg-slate-100 text-xs font-bold text-slate-600 transition cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-5 py-2.5 rounded-xl fk-btn-blue font-bold text-xs flex items-center gap-1.5 disabled:opacity-60 disabled:cursor-not-allowed cursor-pointer"
              >
                <Loader2 v-if="submitting" class="w-4 h-4 animate-spin" />
                <span>{{ submitting ? 'Please wait...' : (isEditMode ? 'Update Flatmate' : 'Save Flatmate') }}</span>
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Delete / Active / Inactive Confirmation Modal -->
      <div
        v-if="confirmModal.open && confirmModal.member"
        @click.self="!actionSubmitting && closeConfirmModal()"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div
          role="alertdialog"
          aria-modal="true"
          aria-labelledby="member-confirm-title"
          class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-sm p-5 sm:p-6 shadow-2xl fk-animate-up"
        >
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>

          <div class="flex items-start justify-between gap-3">
            <div
              class="w-11 h-11 rounded-2xl flex items-center justify-center shrink-0"
              :class="confirmMeta.iconBg"
            >
              <component :is="confirmMeta.icon" class="w-5 h-5" />
            </div>
            <button
              type="button"
              :disabled="actionSubmitting"
              @click="closeConfirmModal"
              aria-label="Close modal"
              class="w-8 h-8 rounded-xl bg-[#F5F7F8] hover:bg-slate-200/80 flex items-center justify-center text-slate-500 transition cursor-pointer disabled:opacity-50"
            >
              <X class="w-4 h-4" />
            </button>
          </div>

          <h3 id="member-confirm-title" class="text-[17px] font-extrabold text-slate-900 mt-4 leading-tight">
            {{ confirmMeta.title }}
          </h3>
          <p class="text-xs text-slate-500 mt-1.5 leading-relaxed">
            {{ confirmMeta.description }}
          </p>

          <!-- Target Member Preview -->
          <div class="mt-4 p-3 rounded-2xl bg-[#F8FAFC] border border-[#E6ECF0] flex items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-50 border border-sky-200/80 flex items-center justify-center text-sky-600 font-extrabold text-sm overflow-hidden shrink-0">
              <img
                v-if="confirmModal.member.avatar_url"
                :src="confirmModal.member.avatar_url"
                :alt="confirmModal.member.name"
                class="w-full h-full object-cover"
              />
              <span v-else>{{ (confirmModal.member.name || 'U')[0].toUpperCase() }}</span>
            </div>
            <div class="min-w-0 flex-1">
              <p class="text-xs font-extrabold text-slate-900 truncate">{{ confirmModal.member.name }}</p>
              <p class="text-[11px] text-slate-500 truncate">{{ confirmModal.member.phone || confirmModal.member.email || '-' }}</p>
            </div>
            <span
              class="shrink-0 text-[10px] font-bold px-2 py-0.5 rounded-full"
              :class="Number(confirmModal.member.status) === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-100 text-rose-700'"
            >
              {{ Number(confirmModal.member.status) === 1 ? 'Active' : 'Inactive' }}
            </span>
          </div>

          <div class="mt-5 flex items-center justify-end gap-2.5">
            <button
              type="button"
              :disabled="actionSubmitting"
              @click="closeConfirmModal"
              class="flex-1 sm:flex-none px-4 py-2.5 rounded-xl bg-white border border-[#DCE4EA] hover:bg-slate-100 text-xs font-bold text-slate-600 transition cursor-pointer disabled:opacity-50"
            >
              Cancel
            </button>
            <button
              type="button"
              :disabled="actionSubmitting"
              @click="executeConfirmedAction"
              class="flex-1 sm:flex-none px-5 py-2.5 rounded-xl text-white text-xs font-bold flex items-center justify-center gap-1.5 transition cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed"
              :class="confirmMeta.btnClass"
            >
              <Loader2 v-if="actionSubmitting" class="w-4 h-4 animate-spin" />
              <span>{{ actionSubmitting ? 'Please wait...' : confirmMeta.confirmLabel }}</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import AppLayout from '@/components/layout/AppLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import apiClient from '@/api/axios';
import { UserPlus, Search, Loader2, X, Pencil, Trash2, Eye, EyeOff, Upload, ChevronDown, UserCheck, UserX } from 'lucide-vue-next';

const authStore = useAuthStore();
const toast = useToastStore();

const canAddMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user add'));
const canEditMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user edit'));
const canDeleteMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user delete'));
const canToggleStatus = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user status'));

const members = ref([]);
const summary = ref({ total: 0, active: 0, admin: 0 });
const pagination = ref({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});
const loading = ref(true);
const searchQuery = ref('');
const roleFilter = ref('');
const statusFilter = ref('');
let searchTimeout = null;
const showModal = ref(false);
const isEditMode = ref(false);
const editingId = ref(null);
const submitting = ref(false);
const actionSubmitting = ref(false);
const confirmModal = ref({ open: false, type: '', member: null });
const modalError = ref('');
const fieldErrors = ref({});
const showPassword = ref(false);
const avatarInputRef = ref(null);
const avatarFile = ref(null);
const avatarPreview = ref('');
const existingAvatarUrl = ref('');
let avatarObjectUrl = null;

const createEmptyForm = () => ({
  name: '',
  email: '',
  phone: '',
  password: '',
  role: 2,
  status: 1,
});

const form = ref(createEmptyForm());

const activeCount = computed(() => summary.value.active);
const adminCount = computed(() => summary.value.admin);
const rowNumber = (index) => (pagination.value.from || 1) + index;
const visiblePages = computed(() => {
  const total = pagination.value.last_page || 1;
  const current = pagination.value.current_page || 1;
  const start = Math.max(1, current - 2);
  const end = Math.min(total, current + 2);
  const pages = [];
  for (let p = start; p <= end; p++) pages.push(p);
  return pages;
});
const avatarInitials = computed(() => {
  const parts = (form.value.name || '').trim().split(/\s+/).filter(Boolean);
  if (parts.length === 0) return 'U';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
});

const revokeAvatarObjectUrl = () => {
  if (avatarObjectUrl) {
    URL.revokeObjectURL(avatarObjectUrl);
    avatarObjectUrl = null;
  }
};

const clearFieldError = (field) => {
  if (fieldErrors.value[field]) {
    const updated = { ...fieldErrors.value };
    delete updated[field];
    fieldErrors.value = updated;
  }
};

const resetModalState = () => {
  revokeAvatarObjectUrl();
  modalError.value = '';
  fieldErrors.value = {};
  showPassword.value = false;
  avatarFile.value = null;
  avatarPreview.value = '';
  existingAvatarUrl.value = '';
  if (avatarInputRef.value) {
    avatarInputRef.value.value = '';
  }
  form.value = createEmptyForm();
};

const closeModal = () => {
  showModal.value = false;
  isEditMode.value = false;
  editingId.value = null;
  resetModalState();
};

const fetchMembers = async (page = pagination.value.current_page) => {
  loading.value = true;
  try {
    const params = {
      page,
      per_page: pagination.value.per_page,
    };
    if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
    if (roleFilter.value !== '') params.role = roleFilter.value;
    if (statusFilter.value !== '') params.status = statusFilter.value;

    const res = await apiClient.post('/members', params);
    if (res.data?.status === 'success') {
      members.value = res.data.data || [];
      if (res.data.summary) {
        summary.value = res.data.summary;
      } else {
        summary.value = {
          total: members.value.length,
          active: members.value.filter((m) => Number(m.status) === 1).length,
          admin: members.value.filter((m) => Number(m.role) === 1).length,
        };
      }
      if (res.data.pagination) {
        pagination.value = res.data.pagination;
      }
    }
  } catch (err) {
    toast.error('Failed to load members.');
  } finally {
    loading.value = false;
  }
};

const handleSearchInput = () => {
  if (searchTimeout) clearTimeout(searchTimeout);
  searchTimeout = setTimeout(() => {
    fetchMembers(1);
  }, 300);
};

const handleFilterChange = () => {
  fetchMembers(1);
};

const goToPage = (page) => {
  if (page < 1 || page > pagination.value.last_page || page === pagination.value.current_page) return;
  fetchMembers(page);
};

const openAddModal = () => {
  resetModalState();
  isEditMode.value = false;
  editingId.value = null;
  showModal.value = true;
};

const openEditModal = (member) => {
  resetModalState();
  isEditMode.value = true;
  editingId.value = member.id;
  existingAvatarUrl.value = member.avatar_url || '';
  avatarPreview.value = existingAvatarUrl.value;
  form.value = {
    name: member.name || '',
    email: member.email || '',
    phone: String(member.phone || '').replace(/\D/g, '').slice(0, 10),
    password: '',
    role: Number(member.role) || 2,
    status: Number(member.status) || 1,
  };
  showModal.value = true;
};

const triggerAvatarPicker = () => {
  avatarInputRef.value?.click();
};

const clearSelectedAvatar = () => {
  revokeAvatarObjectUrl();
  avatarFile.value = null;
  avatarPreview.value = isEditMode.value ? existingAvatarUrl.value : '';
  if (avatarInputRef.value) {
    avatarInputRef.value.value = '';
  }
  clearFieldError('avatar');
};

const handleAvatarChange = (e) => {
  const file = e.target.files?.[0];
  clearFieldError('avatar');
  if (!file) return;

  const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg'];
  const extension = (file.name.split('.').pop() || '').toLowerCase();
  const allowedExtensions = ['jpg', 'jpeg', 'png'];

  if (!allowedTypes.includes(file.type) || !allowedExtensions.includes(extension)) {
    fieldErrors.value = {
      ...fieldErrors.value,
      avatar: 'Only PNG, JPG, and JPEG images are allowed.',
    };
    e.target.value = '';
    return;
  }

  if (file.size > 2 * 1024 * 1024) {
    fieldErrors.value = {
      ...fieldErrors.value,
      avatar: 'Profile photo size must not exceed 2MB.',
    };
    e.target.value = '';
    return;
  }

  revokeAvatarObjectUrl();
  avatarFile.value = file;
  avatarObjectUrl = URL.createObjectURL(file);
  avatarPreview.value = avatarObjectUrl;
};

const handlePhoneInput = (e) => {
  const digits = String(e.target.value || '').replace(/\D/g, '').slice(0, 10);
  form.value.phone = digits;
  if (e.target.value !== digits) {
    e.target.value = digits;
  }
  clearFieldError('phone');
};

const validateForm = () => {
  const errors = {};
  const name = form.value.name.trim();
  const email = form.value.email.trim();
  const phone = form.value.phone.trim();
  const password = form.value.password;

  if (!name) {
    errors.name = 'Full name is required.';
  } else if (name.length > 100) {
    errors.name = 'Full name must not exceed 100 characters.';
  }

  if (!email) {
    errors.email = 'Email address is required.';
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    errors.email = 'Please enter a valid email address.';
  }

  if (!phone) {
    errors.phone = 'Mobile number is required.';
  } else if (!/^\d{10}$/.test(phone)) {
    errors.phone = 'Mobile number must be exactly 10 digits.';
  }

  if (!isEditMode.value) {
    if (!password) {
      errors.password = 'Password is required.';
    } else if (password.length < 6) {
      errors.password = 'Password must be at least 6 characters.';
    }
  } else if (password && password.length < 6) {
    errors.password = 'Password must be at least 6 characters.';
  }

  if (![1, 2].includes(Number(form.value.role))) {
    errors.role = 'Please select a valid role.';
  }

  if (![1, 2].includes(Number(form.value.status))) {
    errors.status = 'Please select a valid status.';
  }

  fieldErrors.value = errors;
  return Object.keys(errors).length === 0;
};

const saveMember = async () => {
  modalError.value = '';
  if (!validateForm()) {
    return;
  }

  submitting.value = true;
  try {
    const payload = new FormData();
    payload.append('name', form.value.name.trim());
    payload.append('email', form.value.email.trim());
    payload.append('phone', form.value.phone.trim());
    payload.append('role', String(form.value.role));
    payload.append('status', String(form.value.status));
    if (form.value.password) {
      payload.append('password', form.value.password);
    }
    if (avatarFile.value) {
      payload.append('avatar', avatarFile.value);
    }

    const url = isEditMode.value ? `/members/update/${editingId.value}` : '/members/store';
    const res = await apiClient.post(url, payload, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    if (res.data?.status === 'success') {
      closeModal();
      toast.success(res.data.message);
      await fetchMembers();
    }
  } catch (err) {
    const errors = err.response?.data?.errors;
    if (errors) {
      const mapped = {};
      Object.entries(errors).forEach(([key, messages]) => {
        mapped[key] = Array.isArray(messages) ? messages[0] : String(messages);
      });
      fieldErrors.value = mapped;
    } else {
      modalError.value = err.response?.data?.message || 'Error saving member.';
    }
  } finally {
    submitting.value = false;
  }
};

const confirmMeta = computed(() => {
  const member = confirmModal.value.member;
  const name = member?.name || 'this flatmate';

  if (confirmModal.value.type === 'delete') {
    return {
      icon: Trash2,
      iconBg: 'bg-rose-50 text-rose-600 border border-rose-200/70',
      title: 'Delete Flatmate?',
      description: `Are you sure you want to permanently remove ${name}? Their account and access will be deleted.`,
      confirmLabel: 'Delete',
      btnClass: 'bg-rose-600 hover:bg-rose-700 shadow-sm',
    };
  }

  const isCurrentlyActive = Number(member?.status) === 1;
  if (isCurrentlyActive) {
    return {
      icon: UserX,
      iconBg: 'bg-amber-50 text-amber-600 border border-amber-200/70',
      title: 'Deactivate Flatmate?',
      description: `${name} will be marked as inactive and will not be able to log in until reactivated.`,
      confirmLabel: 'Deactivate',
      btnClass: 'bg-amber-500 hover:bg-amber-600 shadow-sm',
    };
  }

  return {
    icon: UserCheck,
    iconBg: 'bg-[#DCFCE7] text-[#15803D] border border-emerald-200/70',
    title: 'Activate Flatmate?',
    description: `${name} will be marked as active and can log in to Flat-Kharch again.`,
    confirmLabel: 'Activate',
    btnClass: 'bg-emerald-600 hover:bg-emerald-700 shadow-sm',
  };
});

const openDeleteModal = (member) => {
  confirmModal.value = { open: true, type: 'delete', member };
};

const openStatusModal = (member) => {
  confirmModal.value = { open: true, type: 'status', member };
};

const closeConfirmModal = () => {
  confirmModal.value = { open: false, type: '', member: null };
};

const executeConfirmedAction = async () => {
  const member = confirmModal.value.member;
  const type = confirmModal.value.type;
  if (!member || !type) return;

  actionSubmitting.value = true;
  try {
    if (type === 'delete') {
      const res = await apiClient.post(`/members/delete/${member.id}`);
      if (res.data?.status === 'success') {
        closeConfirmModal();
        toast.success(res.data.message);
        await fetchMembers();
      }
    } else if (type === 'status') {
      const res = await apiClient.post(`/members/${member.id}/toggle-status`);
      if (res.data?.status === 'success') {
        const updatedStatus = res.data.data?.member_status;
        if (updatedStatus) {
          member.status = updatedStatus;
        }
        closeConfirmModal();
        toast.success(res.data.message);
        await fetchMembers(pagination.value.current_page);
      }
    }
  } catch (err) {
    closeConfirmModal();
    toast.error(err.response?.data?.message || (type === 'delete' ? 'Failed to delete member.' : 'Failed to update status.'));
  } finally {
    actionSubmitting.value = false;
  }
};

const handleKeyDown = (e) => {
  if (e.key === 'Escape') {
    if (confirmModal.value.open && !actionSubmitting.value) {
      closeConfirmModal();
    } else if (showModal.value && !submitting.value) {
      closeModal();
    }
  }
};

onMounted(() => {
  window.addEventListener('keydown', handleKeyDown);
  fetchMembers();
});

onBeforeUnmount(() => {
  if (searchTimeout) clearTimeout(searchTimeout);
  window.removeEventListener('keydown', handleKeyDown);
  revokeAvatarObjectUrl();
});
</script>
