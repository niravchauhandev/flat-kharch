<template>
  <AppLayout>
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-white tracking-tight">Flat Members</h1>
          <p class="text-xs sm:text-sm text-slate-400 mt-1">
            Manage roommates, login access, and role permissions
          </p>
        </div>

        <button
          v-if="canAddMember"
          @click="openAddModal"
          class="px-4 py-2 rounded-xl bg-gradient-to-r from-emerald-500 to-teal-600 hover:from-emerald-400 hover:to-teal-500 text-white text-xs font-semibold shadow-lg shadow-emerald-500/20 flex items-center justify-center gap-1.5 transition"
        >
          <UserPlus class="w-4 h-4" />
          <span>+ Add New Flatmate</span>
        </button>
      </div>

      <!-- Status Banner -->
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

      <!-- Search & Filters -->
      <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
        <div class="relative sm:col-span-2">
          <Search class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Search by name, phone or email..."
            class="w-full pl-10 pr-4 py-2 bg-slate-900 border border-slate-800 rounded-xl text-slate-100 placeholder-slate-500 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
          />
        </div>

        <select
          v-model="roleFilter"
          class="px-3.5 py-2 bg-slate-900 border border-slate-800 rounded-xl text-slate-100 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
        >
          <option value="">All Roles</option>
          <option :value="1">Admin</option>
          <option :value="2">Member</option>
        </select>

        <select
          v-model="statusFilter"
          class="px-3.5 py-2 bg-slate-900 border border-slate-800 rounded-xl text-slate-100 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500/40"
        >
          <option value="">All Status</option>
          <option :value="1">Active</option>
          <option :value="2">Inactive</option>
        </select>
      </div>

      <!-- Loading State -->
      <div v-if="loading" class="py-12 flex flex-col items-center justify-center text-slate-400">
        <Loader2 class="w-8 h-8 animate-spin text-emerald-400 mb-2" />
        <span class="text-xs">Loading members from REST API...</span>
      </div>

      <!-- Empty State -->
      <div v-else-if="filteredMembers.length === 0" class="py-12 text-center text-xs text-slate-400">
        No flatmates match your search/filter.
      </div>

      <!-- Members Grid -->
      <div v-else class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
          v-for="member in filteredMembers"
          :key="member.id"
          class="p-5 rounded-2xl bg-slate-900/80 border border-slate-800/80 backdrop-blur-xl hover:border-slate-700/80 transition flex flex-col justify-between"
        >
          <div>
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-tr from-emerald-500/20 to-teal-500/20 border border-emerald-500/30 flex items-center justify-center text-emerald-400 font-bold text-lg overflow-hidden shrink-0">
                  <img v-if="member.avatar_url" :src="member.avatar_url" :alt="member.name" class="w-full h-full object-cover" />
                  <span v-else>{{ member.name[0].toUpperCase() }}</span>
                </div>
                <div class="min-w-0">
                  <h3 class="text-sm font-bold text-white flex items-center gap-2 flex-wrap">
                    <span class="truncate">{{ member.name }}</span>
                    <span
                      class="text-[10px] px-2 py-0.5 rounded-full font-semibold"
                      :class="member.role === 1 ? 'bg-amber-500/20 text-amber-300 border border-amber-500/30' : 'bg-slate-800 text-slate-300'"
                    >
                      {{ member.role === 1 ? 'Admin' : 'Member' }}
                    </span>
                  </h3>
                  <p class="text-xs text-slate-400 mt-0.5">{{ member.phone || 'No phone' }}</p>
                </div>
              </div>

              <div class="flex items-center gap-1 shrink-0">
                <button
                  v-if="canEditMember"
                  @click="openEditModal(member)"
                  title="Edit Member"
                  class="p-1.5 rounded-lg bg-amber-500/10 hover:bg-amber-500/20 text-amber-300 transition"
                >
                  <Pencil class="w-3.5 h-3.5" />
                </button>
                <button
                  v-if="canDeleteMember && member.id !== authStore.user?.id"
                  @click="deleteMember(member)"
                  title="Delete Member"
                  class="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-300 transition"
                >
                  <Trash2 class="w-3.5 h-3.5" />
                </button>
              </div>
            </div>

            <div class="mt-4 pt-3 border-t border-slate-800/60 space-y-1.5 text-xs text-slate-400">
              <div class="flex items-center justify-between gap-2">
                <span>Email:</span>
                <span class="text-slate-200 font-medium truncate max-w-[200px]">{{ member.email }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span>Status:</span>
                <span
                  class="inline-flex items-center gap-1.5 font-semibold text-[11px]"
                  :class="member.status === 1 ? 'text-emerald-400' : 'text-rose-400'"
                >
                  <span class="w-1.5 h-1.5 rounded-full" :class="member.status === 1 ? 'bg-emerald-400' : 'bg-rose-400'"></span>
                  {{ member.status === 1 ? 'Active' : 'Inactive' }}
                </span>
              </div>
            </div>
          </div>

          <div class="mt-4 pt-3 border-t border-slate-800/60 flex items-center justify-between">
            <button
              v-if="canToggleStatus && member.id !== authStore.user?.id"
              @click="toggleStatus(member)"
              class="text-[11px] font-semibold transition"
              :class="member.status === 1 ? 'text-amber-400 hover:text-amber-300' : 'text-emerald-400 hover:text-emerald-300'"
            >
              {{ member.status === 1 ? 'Deactivate' : 'Activate' }}
            </button>
            <span v-else class="text-[11px] text-slate-500">
              {{ member.id === authStore.user?.id ? 'Current Session' : '' }}
            </span>
            <span class="text-[11px] text-slate-500">Joined: {{ member.created_at?.split(' ')[0] }}</span>
          </div>
        </div>
      </div>

      <!-- Add / Edit Member Modal -->
      <div v-if="showModal" class="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-md p-6 shadow-2xl relative max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between mb-5">
            <h2 class="text-base font-bold text-white">
              {{ isEditMode ? 'Edit Flatmate Details' : 'Add New Flatmate' }}
            </h2>
            <button @click="showModal = false" class="text-slate-400 hover:text-white">
              <X class="w-5 h-5" />
            </button>
          </div>

          <div v-if="modalError" class="mb-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs">
            {{ modalError }}
          </div>

          <form @submit.prevent="saveMember" class="space-y-3.5">
            <!-- Avatar Preview & Upload -->
            <div class="flex items-center gap-4 pb-1">
              <div class="w-14 h-14 rounded-xl bg-slate-950 border border-slate-700 overflow-hidden flex items-center justify-center text-slate-400 font-bold shrink-0">
                <img v-if="avatarPreview" :src="avatarPreview" class="w-full h-full object-cover" />
                <span v-else>{{ (form.name || 'U')[0].toUpperCase() }}</span>
              </div>
              <div class="flex-1">
                <label class="block text-xs font-medium text-slate-300 mb-1">Profile Photo (Optional)</label>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/jpg"
                  @change="handleAvatarChange"
                  class="block w-full text-[11px] text-slate-400 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-slate-800 file:text-slate-200 hover:file:bg-slate-700"
                />
              </div>
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Full Name</label>
              <input
                v-model="form.name"
                type="text"
                required
                placeholder="e.g. Rahul Sharma"
                class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
              />
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Email</label>
              <input
                v-model="form.email"
                type="email"
                required
                placeholder="rahul@example.com"
                class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
              />
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">Mobile Number</label>
              <input
                v-model="form.phone"
                type="text"
                required
                placeholder="9876543210"
                class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
              />
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-300 mb-1">
                Password
                <span v-if="isEditMode" class="text-slate-500">(Leave blank to keep existing)</span>
              </label>
              <input
                v-model="form.password"
                type="password"
                :required="!isEditMode"
                placeholder="At least 6 characters"
                class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
              />
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Role</label>
                <select
                  v-model.number="form.role"
                  class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
                >
                  <option :value="2">Flat Member</option>
                  <option :value="1">Admin / Coordinator</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-300 mb-1">Status</label>
                <select
                  v-model.number="form.status"
                  class="w-full px-3.5 py-2 bg-slate-950 border border-slate-700 rounded-xl text-slate-100 text-xs focus:ring-2 focus:ring-emerald-500/40 outline-none"
                >
                  <option :value="1">Active</option>
                  <option :value="2">Inactive</option>
                </select>
              </div>
            </div>

            <div class="pt-3 flex items-center justify-end gap-2.5">
              <button
                type="button"
                @click="showModal = false"
                class="px-4 py-2 rounded-xl text-xs text-slate-400 hover:text-white"
              >
                Cancel
              </button>
              <button
                type="submit"
                :disabled="submitting"
                class="px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-white font-semibold text-xs transition disabled:opacity-50"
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
