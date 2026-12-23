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

      <!-- Segmented Tabs (Members active in Light Blue) -->
      <SectionTabs />

      <!-- Status Banner -->
      <div
        v-if="banner.message"
        class="p-3.5 rounded-2xl border text-xs font-semibold flex items-center justify-between gap-3"
        :class="banner.type === 'success'
          ? 'bg-[#DCFCE7] border-emerald-200 text-[#065F46]'
          : 'bg-rose-50 border-rose-200 text-rose-700'"
      >
        <span>{{ banner.message }}</span>
        <button @click="banner.message = ''" class="opacity-70 hover:opacity-100 cursor-pointer">
          <X class="w-4 h-4" />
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
          <span class="block text-xl sm:text-2xl font-extrabold text-slate-900 tabular-nums">{{ members.length }}</span>
          <span class="text-[11px] font-bold text-slate-500">Total</span>
        </div>
      </div>

      <!-- Search & Filter Pill Controls -->
      <div class="space-y-2.5">
        <div class="flex flex-col sm:flex-row gap-2.5">
          <div class="relative flex-1">
            <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Search by name, phone or email..."
              class="w-full pl-10 pr-4 py-2.5 fk-input text-xs"
            />
          </div>

          <div class="flex gap-2">
            <select
              v-model="roleFilter"
              class="flex-1 sm:w-36 px-3.5 py-2.5 fk-input text-xs font-semibold"
            >
              <option value="">All Roles</option>
              <option :value="1">Admin</option>
              <option :value="2">Member</option>
            </select>

            <select
              v-model="statusFilter"
              class="flex-1 sm:w-36 px-3.5 py-2.5 fk-input text-xs font-semibold"
            >
              <option value="">All Status</option>
              <option :value="1">Active</option>
              <option :value="2">Inactive</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Loading State -->
      <div v-if="loading" class="py-12 flex flex-col items-center justify-center text-slate-500 fk-card">
        <Loader2 class="w-8 h-8 animate-spin text-sky-500 mb-2" />
        <span class="text-xs font-semibold">Loading flatmates...</span>
      </div>

      <!-- Empty State -->
      <div v-else-if="filteredMembers.length === 0" class="py-12 text-center fk-card p-6">
        <p class="text-sm font-bold text-slate-800">No flatmates found</p>
        <p class="text-xs text-slate-500 mt-1">Try adjusting your search or filters.</p>
      </div>

      <!-- Members Grid -->
      <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-3.5">
        <div
          v-for="member in filteredMembers"
          :key="member.id"
          class="fk-card fk-card-hover p-4 sm:p-5 flex flex-col justify-between"
        >
          <div>
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <div class="w-12 h-12 rounded-2xl bg-[#F0F9FF] border border-sky-200/80 flex items-center justify-center text-sky-600 font-extrabold text-lg overflow-hidden shrink-0">
                  <img v-if="member.avatar_url" :src="member.avatar_url" :alt="member.name" class="w-full h-full object-cover" />
                  <span v-else>{{ member.name[0].toUpperCase() }}</span>
                </div>
                <div class="min-w-0">
                  <h3 class="text-[14px] font-extrabold text-slate-900 flex items-center gap-1.5 flex-wrap leading-snug">
                    <span class="truncate">{{ member.name }}</span>
                    <span
                      class="text-[10px] px-2 py-0.5 rounded-full font-bold"
                      :class="member.role === 1 ? 'bg-sky-100 text-sky-700' : 'bg-[#ECF1F4] text-slate-600'"
                    >
                      {{ member.role === 1 ? 'Admin' : 'Member' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-500 mt-0.5">{{ member.phone || 'No phone' }}</p>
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
                  @click="deleteMember(member)"
                  title="Delete Member"
                  class="p-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-600 transition cursor-pointer"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-[#EEF2F5] space-y-2 text-xs">
              <div class="flex items-center justify-between gap-2">
                <span class="text-slate-500 font-medium">Email</span>
                <span class="text-slate-800 font-semibold truncate max-w-[190px]">{{ member.email }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-slate-500 font-medium">Status</span>
                <span
                  class="inline-flex items-center gap-1.5 font-bold text-[11px] px-2.5 py-0.5 rounded-full"
                  :class="member.status === 1 ? 'bg-[#DCFCE7] text-[#15803D]' : 'bg-rose-100 text-rose-700'"
                >
                  <span class="w-1.5 h-1.5 rounded-full" :class="member.status === 1 ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                  {{ member.status === 1 ? 'Active' : 'Inactive' }}
                </span>
              </div>
            </div>
          </div>

          <div class="mt-4 pt-3 border-t border-[#EEF2F5] flex items-center justify-between">
            <button
              v-if="canToggleStatus && member.id !== authStore.user?.id"
              @click="toggleStatus(member)"
              class="text-[11px] font-bold transition cursor-pointer"
              :class="member.status === 1 ? 'text-amber-600 hover:text-amber-700' : 'text-emerald-600 hover:text-emerald-700'"
            >
              {{ member.status === 1 ? 'Deactivate' : 'Activate' }}
            </button>
            <span v-else class="text-[11px] font-semibold text-sky-600">
              {{ member.id === authStore.user?.id ? 'Current Session' : '' }}
            </span>
            <span class="text-[11px] text-slate-400">Joined {{ member.created_at?.split(' ')[0] }}</span>
          </div>
        </div>
      </div>

      <!-- Add / Edit Member Modal (Bottom sheet on mobile!) -->
      <div
        v-if="showModal"
        @click.self="showModal = false"
        class="fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
      >
        <div class="bg-white border border-[#E6ECF0] rounded-t-[28px] sm:rounded-[26px] w-full max-w-md p-5 sm:p-6 shadow-2xl fk-animate-up max-h-[90vh] overflow-y-auto">
          <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-extrabold text-slate-900">
              {{ isEditMode ? 'Edit Flatmate Details' : 'Add New Flatmate' }}
            </h2>
            <button @click="showModal = false" class="w-8 h-8 rounded-xl bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
              <X class="w-4 h-4" />
            </button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            {{ modalError }}
          </div>

          <form @submit.prevent="saveMember" class="space-y-3.5">
            <!-- Avatar Upload -->
            <div class="flex items-center gap-3.5 p-3 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0]">
              <div class="w-14 h-14 rounded-2xl bg-white border border-[#E6ECF0] overflow-hidden flex items-center justify-center text-sky-600 font-extrabold text-lg shrink-0">
                <img v-if="avatarPreview" :src="avatarPreview" class="w-full h-full object-cover" />
                <span v-else>{{ (form.name || 'U')[0].toUpperCase() }}</span>
              </div>
              <div class="flex-1 min-w-0">
                <label class="block text-xs font-bold text-slate-700 mb-1">Profile Photo (Optional)</label>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/jpg"
                  @change="handleAvatarChange"
                  class="block w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-sky-100 file:text-sky-700 hover:file:bg-sky-200"
                />
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Full Name</label>
              <input v-model="form.name" type="text" required placeholder="e.g. Rahul Sharma" class="w-full px-3.5 py-2.5 fk-input text-xs" />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Email</label>
              <input v-model="form.email" type="email" required placeholder="rahul@example.com" class="w-full px-3.5 py-2.5 fk-input text-xs" />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Mobile Number</label>
              <input v-model="form.phone" type="text" required placeholder="9876543210" class="w-full px-3.5 py-2.5 fk-input text-xs" />
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Password
                <span v-if="isEditMode" class="text-slate-400 font-medium">(Leave blank to keep existing)</span>
              </label>
              <input v-model="form.password" type="password" :required="!isEditMode" placeholder="At least 6 characters" class="w-full px-3.5 py-2.5 fk-input text-xs" />
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Role</label>
                <select v-model.number="form.role" class="w-full px-3.5 py-2.5 fk-input text-xs">
                  <option :value="2">Flat Member</option>
                  <option :value="1">Admin</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">Status</label>
                <select v-model.number="form.status" class="w-full px-3.5 py-2.5 fk-input text-xs">
                  <option :value="1">Active</option>
                  <option :value="2">Inactive</option>
                </select>
              </div>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2.5">
              <button
                type="button"
                @click="showModal = false"
                class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-500 hover:bg-slate-100 cursor-pointer"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-5 py-2.5 rounded-2xl fk-btn-blue font-bold text-xs disabled:opacity-50 cursor-pointer"
              >
                {{ submitting ? 'Saving...' : (isEditMode ? 'Update Flatmate' : 'Save Flatmate') }}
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
import SectionTabs from '@/components/common/SectionTabs.vue';
import { useAuthStore } from '@/stores/auth';
import apiClient from '@/api/axios';
import { UserPlus, Search, Loader2, X, Pencil, Trash2 } from 'lucide-vue-next';

const authStore = useAuthStore();

const canAddMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user add'));
const canEditMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user edit'));
const canDeleteMember = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user delete'));
const canToggleStatus = computed(() => authStore.isAdmin || authStore.user?.permissions?.includes('user status'));

const members = ref([]);
const loading = ref(true);
const searchQuery = ref('');
const roleFilter = ref('');
const statusFilter = ref('');
const showModal = ref(false);
const isEditMode = ref(false);
const editingId = ref(null);
const submitting = ref(false);
const modalError = ref('');
const banner = ref({ type: 'success', message: '' });
const avatarFile = ref(null);
const avatarPreview = ref('');

const form = ref({
  name: '',
  email: '',
  phone: '',
  password: '',
  role: 2,
  status: 1,
});

const activeCount = computed(() => members.value.filter((m) => Number(m.status) === 1).length);
const adminCount = computed(() => members.value.filter((m) => Number(m.role) === 1).length);

const fetchMembers = async () => {
  loading.value = true;
  try {
    const res = await apiClient.get('/members');
    if (res.data?.success) {
      members.value = res.data.data;
    }
  } catch (err) {
    banner.value = { type: 'error', message: 'Failed to load members.' };
  } finally {
    loading.value = false;
  }
};

const filteredMembers = computed(() => {
  return members.value.filter((m) => {
    if (roleFilter.value !== '' && Number(m.role) !== Number(roleFilter.value)) {
      return false;
    }
    if (statusFilter.value !== '' && Number(m.status) !== Number(statusFilter.value)) {
      return false;
    }
    if (searchQuery.value) {
      const q = searchQuery.value.toLowerCase();
      return (
        m.name?.toLowerCase().includes(q) ||
        m.email?.toLowerCase().includes(q) ||
        m.phone?.includes(q)
      );
    }
    return true;
  });
});

const openAddModal = () => {
  isEditMode.value = false;
  editingId.value = null;
  modalError.value = '';
  avatarFile.value = null;
  avatarPreview.value = '';
  form.value = { name: '', email: '', phone: '', password: '', role: 2, status: 1 };
  showModal.value = true;
};

const openEditModal = (member) => {
  isEditMode.value = true;
  editingId.value = member.id;
  modalError.value = '';
  avatarFile.value = null;
  avatarPreview.value = member.avatar_url || '';
  form.value = {
    name: member.name,
    email: member.email,
    phone: member.phone,
    password: '',
    role: member.role,
    status: member.status,
  };
  showModal.value = true;
};

const handleAvatarChange = (e) => {
  const file = e.target.files?.[0];
  if (!file) return;
  avatarFile.value = file;
  avatarPreview.value = URL.createObjectURL(file);
};

const saveMember = async () => {
  submitting.value = true;
  modalError.value = '';
  try {
    const payload = new FormData();
    payload.append('name', form.value.name);
    payload.append('email', form.value.email);
    payload.append('phone', form.value.phone);
    payload.append('role', String(form.value.role));
    payload.append('status', String(form.value.status));
    if (form.value.password) {
      payload.append('password', form.value.password);
    }
    if (avatarFile.value) {
      payload.append('avatar', avatarFile.value);
    }

    const url = isEditMode.value ? `/members/${editingId.value}` : '/members';
    const res = await apiClient.post(url, payload, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    if (res.data?.success) {
      showModal.value = false;
      banner.value = { type: 'success', message: res.data.message };
      await fetchMembers();
    }
  } catch (err) {
    const errors = err.response?.data?.errors;
    if (errors) {
      modalError.value = Object.values(errors).flat()[0];
    } else {
      modalError.value = err.response?.data?.message || 'Error saving member.';
    }
  } finally {
    submitting.value = false;
  }
};

const toggleStatus = async (member) => {
  try {
    const res = await apiClient.patch(`/members/${member.id}/toggle-status`);
    if (res.data?.success) {
      member.status = res.data.status;
      member.is_active = res.data.status;
      banner.value = { type: 'success', message: res.data.message };
    }
  } catch (err) {
    banner.value = { type: 'error', message: err.response?.data?.message || 'Failed to update status.' };
  }
};

const deleteMember = async (member) => {
  if (!confirm(`Delete flatmate "${member.name}"?`)) {
    return;
  }
  try {
    const res = await apiClient.delete(`/members/${member.id}`);
    if (res.data?.success) {
      banner.value = { type: 'success', message: res.data.message };
      await fetchMembers();
    }
  } catch (err) {
    banner.value = { type: 'error', message: err.response?.data?.message || 'Failed to delete member.' };
  }
};

onMounted(() => {
  fetchMembers();
});
</script>
