<template>
  <AppLayout>
    <div class="space-y-5">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-3">
        <div>
          <p class="text-[13px] font-medium text-slate-500">Pantry &amp; Household Supplies</p>
          <h1 class="text-[28px] sm:text-[32px] font-extrabold text-slate-900 tracking-tight leading-[1.12] mt-0.5">
            Grocery &amp; Stock
          </h1>
          <p class="text-[13px] text-slate-500 mt-1">
            Flag running-low items in one tap and convert shopping runs straight into shared expenses.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
          <button
            v-if="summary.shopping_list_count > 0"
            type="button"
            @click="shareWhatsappList"
            :disabled="whatsappLoading"
            class="px-3.5 py-2.5 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-700 hover:bg-emerald-100 text-xs font-bold flex items-center gap-1.5 transition cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="whatsappLoading" class="w-3.5 h-3.5 animate-spin" />
            <MessageCircle v-else class="w-3.5 h-3.5" />
            <span>{{ whatsappLoading ? 'Please wait...' : 'WhatsApp List' }}</span>
          </button>

          <button
            v-if="canAddGrocery"
            type="button"
            @click="handleSeedDefaults"
            :disabled="seedingDefaults"
            class="px-3.5 py-2.5 rounded-2xl bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50 text-xs font-bold flex items-center gap-1.5 transition cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="seedingDefaults" class="w-3.5 h-3.5 animate-spin" />
            <PackagePlus v-else class="w-3.5 h-3.5 text-sky-600" />
            <span>{{ seedingDefaults ? 'Please wait...' : 'Load Staples' }}</span>
          </button>

          <button
            v-if="canAddGrocery"
            type="button"
            @click="openCreateModal"
            class="px-4 py-2.5 rounded-2xl fk-btn-blue text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer"
          >
            <Plus class="w-4 h-4 stroke-[2.5]" />
            <span>Add Item</span>
          </button>
        </div>
      </div>

      <!-- KPI Summary Cards -->
      <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
        <div class="fk-card-green rounded-[20px] p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-[#065F46]">
            <span class="truncate">In Stock</span>
            <CheckCircle2 class="w-4 h-4 text-[#047857] shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-[#064E3B] tabular-nums tracking-tight block leading-tight">
            {{ summary.available_count }}
          </span>
          <span class="block text-[11px] font-semibold text-[#047857] mt-1">
            Total tracked: {{ summary.total_items }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Running Low</span>
            <AlertTriangle class="w-4 h-4 text-amber-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-amber-600 tabular-nums tracking-tight block leading-tight">
            {{ summary.running_low_count }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            Needs restocking soon
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Out of Stock</span>
            <XCircle class="w-4 h-4 text-rose-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[24px] sm:text-[28px] font-extrabold text-rose-600 tabular-nums tracking-tight block leading-tight">
            {{ summary.out_of_stock_count }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            Urgent items: {{ summary.urgent_count }}
          </span>
        </div>

        <div class="fk-card fk-card-hover p-4 sm:p-5">
          <div class="flex items-center justify-between gap-2 text-[11px] sm:text-xs font-bold text-slate-600">
            <span class="truncate">Shopping Estimate</span>
            <ShoppingCart class="w-4 h-4 text-sky-500 shrink-0" />
          </div>
          <span class="mt-2.5 text-[22px] sm:text-[26px] font-extrabold text-slate-900 tabular-nums tracking-tight block leading-tight">
            {{ formatRupee(summary.estimated_shopping_cost) }}
          </span>
          <span class="block text-[11px] font-medium text-slate-500 mt-1">
            {{ summary.shopping_list_count }} item(s) on list
          </span>
        </div>
      </div>

      <!-- Bulk Selection Action Bar -->
      <div
        v-if="selectedItemIds.length > 0 && canToggleOrBuy"
        class="bg-sky-50 border border-sky-200 rounded-[18px] px-4 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
      >
        <div class="text-xs font-bold text-sky-800">
          {{ selectedItemIds.length }} item(s) selected
          <span v-if="selectedEstimatedTotal > 0" class="text-sky-600 font-semibold">
            · Est. {{ formatRupee(selectedEstimatedTotal) }}
          </span>
        </div>

        <div class="flex items-center gap-2">
          <button
            type="button"
            @click="clearSelection"
            class="px-3 py-1.5 rounded-xl bg-white border border-sky-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
          >
            Clear
          </button>
          <button
            type="button"
            @click="openBuyModal(selectedItems)"
            class="px-3.5 py-1.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer"
          >
            <Receipt class="w-3.5 h-3.5" />
            <span>Mark Bought &amp; Convert</span>
          </button>
        </div>
      </div>

      <!-- Listing Card -->
      <div class="fk-card overflow-hidden">
        <!-- Toolbar -->
        <div class="p-4 sm:p-5 border-b border-[#E6ECF0] flex flex-col lg:flex-row lg:items-center gap-3">
          <div class="flex flex-wrap items-center gap-2.5">
            <select
              v-model="viewFilter"
              @change="handleFilterChange"
              aria-label="Filter by list view"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="all">All Flat Stock</option>
              <option value="shopping_list">Shopping List</option>
            </select>

            <select
              v-model="stockStatusFilter"
              @change="fetchItems(1)"
              aria-label="Filter by stock status"
              class="w-full sm:w-40 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Stock Status</option>
              <option value="1">Available</option>
              <option value="2">Running Low</option>
              <option value="3">Out of Stock</option>
            </select>

            <select
              v-model="priorityFilter"
              @change="fetchItems(1)"
              aria-label="Filter by priority"
              class="w-full sm:w-36 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Priority</option>
              <option value="1">Normal</option>
              <option value="2">Urgent</option>
            </select>

            <select
              v-model="categoryFilter"
              @change="fetchItems(1)"
              aria-label="Filter by category"
              class="w-full sm:w-44 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            >
              <option value="0">All Categories</option>
              <option v-for="category in categories" :key="category.id" :value="category.id">
                {{ category.name }}
              </option>
            </select>
          </div>

          <div class="relative w-full lg:w-64 lg:ml-auto">
            <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              v-model="searchQuery"
              @input="debouncedSearch"
              type="text"
              placeholder="Search..."
              class="w-full pl-9 pr-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white transition"
            />
          </div>
        </div>

        <!-- Table -->
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse min-w-[820px]">
            <thead>
              <tr class="bg-[#F8FAFB] border-b border-[#E6ECF0] text-[11px] font-bold uppercase tracking-wider text-slate-500">
                <th v-if="canToggleOrBuy" class="py-3 px-3 text-center w-10">
                  <input
                    type="checkbox"
                    :checked="allPageSelected"
                    @change="toggleSelectAllOnPage"
                    aria-label="Select all items on page"
                    class="w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-400 cursor-pointer"
                  />
                </th>
                <th class="py-3 px-3 text-center w-12">#</th>
                <th class="py-3 px-4">Item</th>
                <th class="py-3 px-4">Category</th>
                <th class="py-3 px-3">Quantity</th>
                <th class="py-3 px-3 text-right">Estimated Cost</th>
                <th class="py-3 px-3 text-center">Status</th>
                <th class="py-3 px-4">Last Bought</th>
                <th class="py-3 px-4 text-center w-56">Actions</th>
              </tr>
            </thead>

            <tbody v-if="loading">
              <tr>
                <td :colspan="canToggleOrBuy ? 9 : 8" class="py-12 text-center text-xs font-semibold text-slate-500">
                  <Loader2 class="w-5 h-5 animate-spin mx-auto mb-2 text-sky-500" />
                  Loading flat stock...
                </td>
              </tr>
            </tbody>

            <tbody v-else-if="items.length === 0">
              <tr>
                <td :colspan="canToggleOrBuy ? 9 : 8" class="py-12 text-center">
                  <ShoppingBasket class="w-9 h-9 text-slate-300 mx-auto mb-2" />
                  <p class="text-sm font-bold text-slate-700">No stock items found</p>
                  <p class="text-xs text-slate-500 mt-1">
                    Add your kitchen &amp; household staples or switch the filter to view all items.
                  </p>
                </td>
              </tr>
            </tbody>

            <tbody v-else class="divide-y divide-[#EEF2F5]">
              <tr
                v-for="(item, index) in items"
                :key="item.id"
                class="hover:bg-slate-50/70 transition-colors"
              >
                <td v-if="canToggleOrBuy" class="py-3.5 px-3 text-center">
                  <input
                    type="checkbox"
                    :value="item.id"
                    v-model="selectedItemIds"
                    :aria-label="`Select ${item.item_name}`"
                    class="w-4 h-4 rounded border-slate-300 text-sky-600 focus:ring-sky-400 cursor-pointer"
                  />
                </td>

                <td class="py-3.5 px-3 text-center text-xs font-bold text-slate-500 tabular-nums">
                  {{ rowNumber(index) }}
                </td>

                <td class="py-3.5 px-4">
                  <div class="flex items-center gap-2">
                    <span class="text-sm font-bold text-slate-900">{{ item.item_name }}</span>
                    <span
                      v-if="item.priority === 2"
                      class="px-1.5 py-0.5 rounded-full bg-rose-50 border border-rose-200 text-[10px] font-bold text-rose-700"
                    >
                      Urgent
                    </span>
                  </div>
                  <p v-if="item.notes" class="text-[11px] text-slate-500 mt-0.5 line-clamp-1">
                    {{ item.notes }}
                  </p>
                </td>

                <td class="py-3.5 px-4 text-xs font-semibold text-slate-700">
                  <span v-if="item.category_name !== '-'" class="inline-flex items-center gap-1.5">
                    <span
                      class="w-2 h-2 rounded-full shrink-0"
                      :style="{ backgroundColor: item.category_color || '#64748B' }"
                    ></span>
                    {{ item.category_name }}
                  </span>
                  <span v-else>-</span>
                </td>

                <td class="py-3.5 px-3 text-xs font-semibold text-slate-700">
                  {{ item.suggested_quantity || '-' }}
                </td>

                <td class="py-3.5 px-3 text-right text-xs font-bold text-slate-900 tabular-nums">
                  {{ item.estimated_cost !== null ? formatRupee(item.estimated_cost) : '-' }}
                </td>

                <td class="py-3.5 px-3 text-center">
                  <span
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                    :class="stockStatusBadgeClass(item.stock_status)"
                  >
                    <span class="w-1.5 h-1.5 rounded-full" :class="stockStatusDotClass(item.stock_status)"></span>
                    {{ item.stock_status_label }}
                  </span>
                </td>

                <td class="py-3.5 px-4 text-xs text-slate-600">
                  <div v-if="item.last_bought_at !== '-'" class="space-y-0.5">
                    <div class="font-semibold text-slate-800">{{ formatDate(item.last_bought_at) }}</div>
                    <div class="text-[11px] text-slate-500">
                      {{ item.last_bought_by_name }}
                      <span v-if="item.last_expense_code !== '-'" class="text-sky-600 font-semibold">
                        · {{ item.last_expense_code }}
                      </span>
                    </div>
                  </div>
                  <span v-else>-</span>
                </td>

                <td class="py-3.5 px-4 text-center">
                  <div class="inline-flex items-center justify-center gap-1.5 flex-wrap">
                    <template v-if="canToggleOrBuy">
                      <button
                        v-if="item.stock_status !== 2"
                        type="button"
                        @click="quickChangeStockStatus(item, 2)"
                        :disabled="statusUpdatingId === item.id"
                        title="Flag Running Low"
                        class="px-2 py-1 rounded-lg bg-amber-50 border border-amber-200 text-amber-700 hover:bg-amber-100 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                      >
                        <Loader2 v-if="statusUpdatingId === item.id && statusUpdatingTarget === 2" class="w-3 h-3 animate-spin" />
                        <span>{{ statusUpdatingId === item.id && statusUpdatingTarget === 2 ? 'Please wait...' : 'Low' }}</span>
                      </button>

                      <button
                        v-if="item.stock_status !== 3"
                        type="button"
                        @click="quickChangeStockStatus(item, 3)"
                        :disabled="statusUpdatingId === item.id"
                        title="Flag Out of Stock"
                        class="px-2 py-1 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 hover:bg-rose-100 text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer disabled:opacity-50"
                      >
                        <Loader2 v-if="statusUpdatingId === item.id && statusUpdatingTarget === 3" class="w-3 h-3 animate-spin" />
                        <span>{{ statusUpdatingId === item.id && statusUpdatingTarget === 3 ? 'Please wait...' : 'Out' }}</span>
                      </button>

                      <button
                        v-if="item.stock_status !== 1"
                        type="button"
                        @click="openBuyModal([item])"
                        title="Mark Bought &amp; Convert to Expense"
                        class="px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 hover:bg-emerald-100 text-[11px] font-bold cursor-pointer"
                      >
                        Buy
                      </button>
                    </template>

                    <button
                      v-if="canEditGrocery"
                      type="button"
                      @click="openEditModal(item)"
                      title="Edit Item"
                      class="p-1.5 rounded-lg bg-[#F5F7F8] border border-[#E6ECF0] text-slate-600 hover:text-sky-700 hover:bg-sky-50 cursor-pointer"
                    >
                      <Pencil class="w-3.5 h-3.5" />
                    </button>

                    <button
                      v-if="canDeleteGrocery"
                      type="button"
                      @click="openDeleteModal(item)"
                      title="Delete Item"
                      class="p-1.5 rounded-lg bg-[#F5F7F8] border border-[#E6ECF0] text-slate-600 hover:text-rose-700 hover:bg-rose-50 cursor-pointer"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <!-- Pagination Footer -->
        <div
          v-if="pagination.total > 0"
          class="px-4 sm:px-5 py-3.5 border-t border-[#E6ECF0] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-[#F8FAFB]"
        >
          <p class="text-xs font-semibold text-slate-500">
            Showing {{ pagination.from }} to {{ pagination.to }} of {{ pagination.total }} results
          </p>

          <div class="flex items-center gap-1.5">
            <button
              type="button"
              @click="fetchItems(pagination.current_page - 1)"
              :disabled="pagination.current_page <= 1"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
            >
              Prev
            </button>

            <button
              v-for="page in visiblePages"
              :key="page"
              type="button"
              @click="fetchItems(page)"
              class="w-8 h-8 rounded-xl text-xs font-bold transition cursor-pointer"
              :class="page === pagination.current_page
                ? 'fk-btn-blue'
                : 'bg-white border border-[#E6ECF0] text-slate-700 hover:bg-slate-50'"
            >
              {{ page }}
            </button>

            <button
              type="button"
              @click="fetchItems(pagination.current_page + 1)"
              :disabled="pagination.current_page >= pagination.last_page"
              class="px-3 py-1.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
            >
              Next
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Add / Edit Stock Item Modal -->
    <div
      v-if="showItemModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs"
      @click.self="closeItemModal"
    >
      <div class="w-full max-w-lg bg-white rounded-[24px] border border-[#E6ECF0] shadow-xl overflow-hidden">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between">
          <div>
            <h2 class="text-base font-extrabold text-slate-900">
              {{ editingItemId ? 'Edit Stock Item' : 'Add Stock Item' }}
            </h2>
            <p class="text-[11px] text-slate-500 mt-0.5">Track shared kitchen &amp; household essentials.</p>
          </div>
          <button
            type="button"
            @click="closeItemModal"
            class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitItemForm" class="p-5 space-y-4">
          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">
              Item Name <span class="text-rose-600">*</span>
            </label>
            <input
              v-model="itemForm.item_name"
              @input="clearFieldError(itemErrors, 'item_name')"
              type="text"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            />
            <p v-if="itemErrors.item_name" class="text-[11px] font-semibold text-rose-600 mt-1">
              {{ itemErrors.item_name }}
            </p>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Category</label>
              <select
                v-model="itemForm.category_id"
                @change="clearFieldError(itemErrors, 'category_id')"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="">Select Category</option>
                <option v-for="category in categories" :key="category.id" :value="category.id">
                  {{ category.name }}
                </option>
              </select>
              <p v-if="itemErrors.category_id" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ itemErrors.category_id }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Suggested Quantity</label>
              <input
                v-model="itemForm.suggested_quantity"
                @input="clearFieldError(itemErrors, 'suggested_quantity')"
                type="text"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="itemErrors.suggested_quantity" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ itemErrors.suggested_quantity }}
              </p>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Stock Status</label>
              <select
                v-model.number="itemForm.stock_status"
                @change="clearFieldError(itemErrors, 'stock_status')"
                class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option :value="1">Available</option>
                <option :value="2">Running Low</option>
                <option :value="3">Out of Stock</option>
              </select>
              <p v-if="itemErrors.stock_status" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ itemErrors.stock_status }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Priority</label>
              <select
                v-model.number="itemForm.priority"
                @change="clearFieldError(itemErrors, 'priority')"
                class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option :value="1">Normal</option>
                <option :value="2">Urgent</option>
              </select>
              <p v-if="itemErrors.priority" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ itemErrors.priority }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Estimated Cost (₹)</label>
              <input
                v-model="itemForm.estimated_cost"
                @input="clearFieldError(itemErrors, 'estimated_cost')"
                type="number"
                step="0.01"
                min="0"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="itemErrors.estimated_cost" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ itemErrors.estimated_cost }}
              </p>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes</label>
            <textarea
              v-model="itemForm.notes"
              @input="clearFieldError(itemErrors, 'notes')"
              rows="2"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            ></textarea>
            <p v-if="itemErrors.notes" class="text-[11px] font-semibold text-rose-600 mt-1">
              {{ itemErrors.notes }}
            </p>
          </div>

          <div class="pt-2 flex items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeItemModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="savingItem"
              class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="savingItem" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ savingItem ? 'Please wait...' : (editingItemId ? 'Update Item' : 'Save Item') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Mark Bought & Convert to Expense Modal -->
    <div
      v-if="showBuyModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs"
      @click.self="closeBuyModal"
    >
      <div class="w-full max-w-xl bg-white rounded-[24px] border border-[#E6ECF0] shadow-xl overflow-hidden max-h-[92vh] flex flex-col">
        <div class="px-5 py-4 border-b border-[#E6ECF0] flex items-center justify-between shrink-0">
          <div>
            <h2 class="text-base font-extrabold text-slate-900">Mark Bought &amp; Restock</h2>
            <p class="text-[11px] text-slate-500 mt-0.5">
              {{ buyTargetItems.map((i) => i.item_name).join(', ') }}
            </p>
          </div>
          <button
            type="button"
            @click="closeBuyModal"
            class="p-2 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>

        <form @submit.prevent="submitBuyForm" class="p-5 space-y-4 overflow-y-auto">
          <label
            v-if="canAddExpense"
            class="flex items-center justify-between gap-3 p-3.5 rounded-2xl bg-sky-50 border border-sky-200 cursor-pointer"
          >
            <div>
              <p class="text-xs font-extrabold text-sky-900">Convert to Shared Expense</p>
              <p class="text-[11px] text-sky-700 mt-0.5">
                Creates an expense entry &amp; updates pool / cash advance / leave splits automatically.
              </p>
            </div>
            <input
              v-model="buyForm.convert_to_expense"
              type="checkbox"
              class="w-4 h-4 rounded border-sky-300 text-sky-600 focus:ring-sky-400"
            />
          </label>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Bought By <span class="text-rose-600">*</span>
              </label>
              <select
                v-model="buyForm.paid_by"
                @change="clearFieldError(buyErrors, 'paid_by')"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="">Select Member</option>
                <option v-for="member in members" :key="member.id" :value="member.id">
                  {{ member.name }}
                </option>
              </select>
              <p v-if="buyErrors.paid_by" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.paid_by }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Purchase Date <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="buyForm.expense_date"
                @input="clearFieldError(buyErrors, 'expense_date')"
                type="date"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="buyErrors.expense_date" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.expense_date }}
              </p>
            </div>
          </div>

          <template v-if="buyForm.convert_to_expense && canAddExpense">
            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Expense Title <span class="text-rose-600">*</span>
              </label>
              <input
                v-model="buyForm.title"
                @input="clearFieldError(buyErrors, 'title')"
                type="text"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              />
              <p v-if="buyErrors.title" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.title }}
              </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Expense Category <span class="text-rose-600">*</span>
                </label>
                <select
                  v-model="buyForm.category_id"
                  @change="clearFieldError(buyErrors, 'category_id')"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option value="">Select Category</option>
                  <option v-for="category in categories" :key="category.id" :value="category.id">
                    {{ category.name }}
                  </option>
                </select>
                <p v-if="buyErrors.category_id" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ buyErrors.category_id }}
                </p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Total Bill Amount (₹) <span class="text-rose-600">*</span>
                </label>
                <input
                  v-model="buyForm.total_amount"
                  @input="clearFieldError(buyErrors, 'total_amount')"
                  type="number"
                  step="0.01"
                  min="0.01"
                  class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                />
                <p v-if="buyErrors.total_amount" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ buyErrors.total_amount }}
                </p>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Payment Source <span class="text-rose-600">*</span>
                </label>
                <select
                  v-model.number="buyForm.payment_source"
                  @change="clearFieldError(buyErrors, 'payment_source'); clearFieldError(buyErrors, 'cash_advance_id')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option :value="1">Monthly Pool</option>
                  <option :value="2">Personal</option>
                  <option :value="3">Cash Advance</option>
                </select>
                <p v-if="buyErrors.payment_source" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ buyErrors.payment_source }}
                </p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Payment Mode <span class="text-rose-600">*</span>
                </label>
                <select
                  v-model.number="buyForm.payment_mode"
                  @change="clearFieldError(buyErrors, 'payment_mode')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option :value="1">Cash</option>
                  <option :value="2">UPI</option>
                  <option :value="3">Card</option>
                  <option :value="4">Bank Transfer</option>
                </select>
                <p v-if="buyErrors.payment_mode" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ buyErrors.payment_mode }}
                </p>
              </div>

              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1.5">
                  Split Type <span class="text-rose-600">*</span>
                </label>
                <select
                  v-model.number="buyForm.split_type"
                  @change="clearFieldError(buyErrors, 'split_type'); clearFieldError(buyErrors, 'selected_user_ids')"
                  class="w-full px-3 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
                >
                  <option :value="1">Equal Split</option>
                  <option :value="2">Selective Equal</option>
                </select>
                <p v-if="buyErrors.split_type" class="text-[11px] font-semibold text-rose-600 mt-1">
                  {{ buyErrors.split_type }}
                </p>
              </div>
            </div>

            <div v-if="buyForm.payment_source === 1">
              <label class="block text-xs font-bold text-slate-700 mb-1.5">Monthly Pool</label>
              <select
                v-model="buyForm.monthly_pool_id"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="">Active Pool (Auto)</option>
                <option v-for="pool in pools" :key="pool.id" :value="pool.id">
                  {{ pool.label }}
                </option>
              </select>
            </div>

            <div v-if="buyForm.payment_source === 3">
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Cash Advance <span class="text-rose-600">*</span>
              </label>
              <select
                v-model="buyForm.cash_advance_id"
                @change="clearFieldError(buyErrors, 'cash_advance_id')"
                class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
              >
                <option value="">Select Advance</option>
                <option v-for="advance in advances" :key="advance.id" :value="advance.id">
                  {{ advance.label }}
                </option>
              </select>
              <p v-if="buyErrors.cash_advance_id" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.cash_advance_id }}
              </p>
            </div>

            <div v-if="buyForm.split_type === 2">
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Select Flatmates <span class="text-rose-600">*</span>
              </label>
              <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                <label
                  v-for="member in members"
                  :key="member.id"
                  class="flex items-center gap-2 px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs font-semibold text-slate-700 cursor-pointer"
                >
                  <input
                    type="checkbox"
                    :value="member.id"
                    v-model="buyForm.selected_user_ids"
                    class="w-3.5 h-3.5 rounded border-slate-300 text-sky-600"
                  />
                  <span class="truncate">{{ member.name }}</span>
                </label>
              </div>
              <p v-if="buyErrors.selected_user_ids" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.selected_user_ids }}
              </p>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-700 mb-1.5">
                Receipt / Bill Attachment (JPG, PNG, GIF, PDF)
              </label>
              <input
                ref="billFileInput"
                type="file"
                accept=".jpg,.jpeg,.png,.gif,.pdf"
                @change="handleBillFileChange"
                class="w-full px-3 py-2 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-xs text-slate-700 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-sky-100 file:text-sky-700 file:font-bold file:cursor-pointer"
              />
              <p v-if="buyErrors.bill_image" class="text-[11px] font-semibold text-rose-600 mt-1">
                {{ buyErrors.bill_image }}
              </p>
            </div>
          </template>

          <div>
            <label class="block text-xs font-bold text-slate-700 mb-1.5">Notes</label>
            <textarea
              v-model="buyForm.notes"
              @input="clearFieldError(buyErrors, 'notes')"
              rows="2"
              class="w-full px-3.5 py-2.5 rounded-xl bg-[#F5F7F8] border border-[#E6ECF0] text-sm text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-300 focus:bg-white"
            ></textarea>
            <p v-if="buyErrors.notes" class="text-[11px] font-semibold text-rose-600 mt-1">
              {{ buyErrors.notes }}
            </p>
          </div>

          <div class="pt-2 flex items-center justify-end gap-2.5">
            <button
              type="button"
              @click="closeBuyModal"
              class="px-4 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
            >
              Cancel
            </button>
            <button
              type="submit"
              :disabled="submittingBuy"
              class="px-5 py-2.5 rounded-xl fk-btn-blue text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-60"
            >
              <Loader2 v-if="submittingBuy" class="w-3.5 h-3.5 animate-spin" />
              <span>{{ submittingBuy ? 'Please wait...' : (buyForm.convert_to_expense && canAddExpense ? 'Restock & Save Expense' : 'Mark as Bought') }}</span>
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div
      v-if="showDeleteModal"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/45 backdrop-blur-xs"
      @click.self="closeDeleteModal"
    >
      <div class="w-full max-w-sm bg-white rounded-[24px] border border-[#E6ECF0] shadow-xl overflow-hidden">
        <div class="p-5 text-center space-y-3">
          <div class="w-12 h-12 rounded-2xl bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center mx-auto">
            <Trash2 class="w-5 h-5" />
          </div>
          <h3 class="text-base font-extrabold text-slate-900">Delete Stock Item?</h3>
          <p class="text-xs text-slate-500">
            Remove <strong class="text-slate-800">{{ deletingItem?.item_name || '-' }}</strong> from the flat stock tracker?
          </p>
        </div>

        <div class="px-5 pb-5 flex items-center gap-2.5">
          <button
            type="button"
            @click="closeDeleteModal"
            class="flex-1 py-2.5 rounded-xl bg-white border border-[#E6ECF0] text-xs font-bold text-slate-700 hover:bg-slate-50 cursor-pointer"
          >
            Cancel
          </button>
          <button
            type="button"
            @click="confirmDeleteItem"
            :disabled="deleting"
            class="flex-1 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="deleting" class="w-3.5 h-3.5 animate-spin" />
            <span>{{ deleting ? 'Please wait...' : 'Delete' }}</span>
          </button>
        </div>
      </div>
    </div>
  </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import api from '@/api/axios';
import AppLayout from '@/components/layout/AppLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { formatRupee, formatDate } from '@/utils/format';
import {
  Plus,
  Search,
  Loader2,
  CheckCircle2,
  AlertTriangle,
  XCircle,
  ShoppingCart,
  ShoppingBasket,
  MessageCircle,
  PackagePlus,
  Receipt,
  Pencil,
  Trash2,
  X,
} from 'lucide-vue-next';

const authStore = useAuthStore();
const toastStore = useToastStore();

const loading = ref(false);
const savingItem = ref(false);
const submittingBuy = ref(false);
const deleting = ref(false);
const seedingDefaults = ref(false);
const whatsappLoading = ref(false);
const statusUpdatingId = ref(null);
const statusUpdatingTarget = ref(null);

const getTodayLocalDate = () => {
  const now = new Date();
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  return `${year}-${month}-${day}`;
};

const items = ref([]);
const categories = ref([]);
const members = ref([]);
const pools = ref([]);
const advances = ref([]);

const summary = reactive({
  total_items: 0,
  available_count: 0,
  running_low_count: 0,
  out_of_stock_count: 0,
  shopping_list_count: 0,
  urgent_count: 0,
  estimated_shopping_cost: 0,
});

const pagination = reactive({
  current_page: 1,
  last_page: 1,
  per_page: 10,
  total: 0,
  from: 0,
  to: 0,
});

const viewFilter = ref('all');
const stockStatusFilter = ref('0');
const priorityFilter = ref('0');
const categoryFilter = ref('0');
const searchQuery = ref('');

const selectedItemIds = ref([]);

const showItemModal = ref(false);
const editingItemId = ref(null);
const itemErrors = reactive({});
const itemForm = reactive({
  item_name: '',
  category_id: '',
  suggested_quantity: '',
  stock_status: 1,
  priority: 1,
  estimated_cost: '',
  notes: '',
});

const showBuyModal = ref(false);
const buyTargetItems = ref([]);
const billFileInput = ref(null);
const selectedBillFile = ref(null);
const buyErrors = reactive({});
const buyForm = reactive({
  convert_to_expense: true,
  paid_by: '',
  expense_date: getTodayLocalDate(),
  title: '',
  category_id: '',
  total_amount: '',
  payment_source: 1,
  payment_mode: 2,
  monthly_pool_id: '',
  cash_advance_id: '',
  split_type: 1,
  selected_user_ids: [],
  notes: '',
});

const showDeleteModal = ref(false);
const deletingItem = ref(null);

let searchTimer = null;

const hasPermission = (permission) => Boolean(authStore.isAdmin || authStore.user?.permissions?.includes(permission));
const canAddGrocery = computed(() => hasPermission('grocery add'));
const canEditGrocery = computed(() => hasPermission('grocery edit'));
const canDeleteGrocery = computed(() => hasPermission('grocery delete'));
const canToggleOrBuy = computed(() => canAddGrocery.value || canEditGrocery.value);
const canAddExpense = computed(() => hasPermission('expense add'));

const selectedItems = computed(() =>
  items.value.filter((item) => selectedItemIds.value.includes(item.id))
);

const selectedEstimatedTotal = computed(() =>
  selectedItems.value.reduce((total, item) => total + Number(item.estimated_cost || 0), 0)
);

const allPageSelected = computed(() => {
  if (items.value.length === 0) return false;
  return items.value.every((item) => selectedItemIds.value.includes(item.id));
});

const visiblePages = computed(() => {
  const total = pagination.last_page;
  const current = pagination.current_page;
  const start = Math.max(1, current - 2);
  const end = Math.min(total, start + 4);
  const pages = [];
  for (let pageNumber = Math.max(1, end - 4); pageNumber <= end; pageNumber++) {
    pages.push(pageNumber);
  }
  return pages;
});

const rowNumber = (index) => ((pagination.current_page - 1) * pagination.per_page) + index + 1;

const stockStatusBadgeClass = (stockStatus) => {
  if (stockStatus === 1) return 'bg-[#DCFCE7] text-[#15803D]';
  if (stockStatus === 2) return 'bg-amber-50 text-amber-700 border border-amber-200';
  if (stockStatus === 3) return 'bg-rose-50 text-rose-700 border border-rose-200';
  return 'bg-slate-100 text-slate-600';
};

const stockStatusDotClass = (stockStatus) => {
  if (stockStatus === 1) return 'bg-emerald-500';
  if (stockStatus === 2) return 'bg-amber-500';
  if (stockStatus === 3) return 'bg-rose-500';
  return 'bg-slate-400';
};

const clearFieldError = (errorBag, field) => {
  if (errorBag[field]) {
    delete errorBag[field];
  }
};

const resetErrors = (errorBag) => {
  Object.keys(errorBag).forEach((key) => {
    delete errorBag[key];
  });
};

const applyBackendErrors = (errorBag, error) => {
  resetErrors(errorBag);
  const validationErrors = error?.response?.data?.errors;
  if (validationErrors && typeof validationErrors === 'object') {
    Object.keys(validationErrors).forEach((key) => {
      const value = validationErrors[key];
      errorBag[key] = Array.isArray(value) ? value[0] : String(value);
    });
  }
};

const fetchItems = async (page = 1) => {
  loading.value = true;
  try {
    const response = await api.post('/grocery', {
        page,
        per_page: pagination.per_page,
        view: viewFilter.value,
        stock_status: stockStatusFilter.value,
        priority: priorityFilter.value,
        category_id: categoryFilter.value,
        search: searchQuery.value.trim(),
      });

    const data = response.data?.data || {};
    items.value = data.items || [];
    categories.value = data.categories || [];
    members.value = data.members || [];
    pools.value = data.pools || [];
    advances.value = data.advances || [];

    Object.assign(summary, {
      total_items: data.summary?.total_items ?? 0,
      available_count: data.summary?.available_count ?? 0,
      running_low_count: data.summary?.running_low_count ?? 0,
      out_of_stock_count: data.summary?.out_of_stock_count ?? 0,
      shopping_list_count: data.summary?.shopping_list_count ?? 0,
      urgent_count: data.summary?.urgent_count ?? 0,
      estimated_shopping_cost: data.summary?.estimated_shopping_cost ?? 0,
    });

    Object.assign(pagination, {
      current_page: data.pagination?.current_page ?? 1,
      last_page: data.pagination?.last_page ?? 1,
      per_page: data.pagination?.per_page ?? 10,
      total: data.pagination?.total ?? 0,
      from: data.pagination?.from ?? 0,
      to: data.pagination?.to ?? 0,
    });

    const validIds = new Set(items.value.map((item) => item.id));
    selectedItemIds.value = selectedItemIds.value.filter((id) => validIds.has(id));
  } catch (error) {
    toastStore.error(error?.response?.data?.message || 'Failed to load flat stock items.');
  } finally {
    loading.value = false;
  }
};

const handleFilterChange = () => {
  if (viewFilter.value === 'shopping_list' && stockStatusFilter.value === '1') {
    stockStatusFilter.value = '0';
  }
  fetchItems(1);
};

const debouncedSearch = () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => {
    fetchItems(1);
  }, 300);
};

const toggleSelectAllOnPage = (event) => {
  if (event.target.checked) {
    selectedItemIds.value = items.value.map((item) => item.id);
  } else {
    selectedItemIds.value = [];
  }
};

const clearSelection = () => {
  selectedItemIds.value = [];
};

const resetItemForm = () => {
  editingItemId.value = null;
  itemForm.item_name = '';
  itemForm.category_id = '';
  itemForm.suggested_quantity = '';
  itemForm.stock_status = 1;
  itemForm.priority = 1;
  itemForm.estimated_cost = '';
  itemForm.notes = '';
  savingItem.value = false;
  resetErrors(itemErrors);
};

const openCreateModal = () => {
  resetItemForm();
  showItemModal.value = true;
};

const openEditModal = (item) => {
  resetItemForm();
  editingItemId.value = item.id;
  itemForm.item_name = item.item_name === '-' ? '' : item.item_name;
  itemForm.category_id = item.category_id || '';
  itemForm.suggested_quantity = item.suggested_quantity || '';
  itemForm.stock_status = item.stock_status || 1;
  itemForm.priority = item.priority || 1;
  itemForm.estimated_cost = item.estimated_cost !== null ? String(item.estimated_cost) : '';
  itemForm.notes = item.notes || '';
  showItemModal.value = true;
};

const closeItemModal = () => {
  showItemModal.value = false;
  resetItemForm();
};

const submitItemForm = async () => {
  resetErrors(itemErrors);
  if (!itemForm.item_name.trim()) {
    itemErrors.item_name = 'Item name is required.';
    return;
  }

  savingItem.value = true;
  try {
    const payload = {
      item_name: itemForm.item_name.trim(),
      category_id: itemForm.category_id ? Number(itemForm.category_id) : null,
      suggested_quantity: itemForm.suggested_quantity.trim() || null,
      stock_status: Number(itemForm.stock_status),
      priority: Number(itemForm.priority),
      estimated_cost: itemForm.estimated_cost !== '' ? Number(itemForm.estimated_cost) : null,
      notes: itemForm.notes.trim() || null,
    };

    const response = editingItemId.value
      ? await api.post(`/grocery/update/${editingItemId.value}`, payload)
      : await api.post('/grocery/store', payload);

    toastStore.success(response.data?.message || 'Stock item saved.');
    closeItemModal();
    await fetchItems(editingItemId.value ? pagination.current_page : 1);
  } catch (error) {
    applyBackendErrors(itemErrors, error);
    toastStore.error(error?.response?.data?.message || 'Unable to save stock item.');
  } finally {
    savingItem.value = false;
  }
};

const quickChangeStockStatus = async (item, nextStatus) => {
  statusUpdatingId.value = item.id;
  statusUpdatingTarget.value = nextStatus;
  try {
    const response = await api.post(`/grocery/${item.id}/stock-status`, {
      stock_status: nextStatus,
    });
    toastStore.success(response.data?.message || 'Stock status updated.');
    await fetchItems(pagination.current_page);
  } catch (error) {
    toastStore.error(error?.response?.data?.message || 'Unable to update stock status.');
  } finally {
    statusUpdatingId.value = null;
    statusUpdatingTarget.value = null;
  }
};

const resetBuyForm = () => {
  buyTargetItems.value = [];
  selectedBillFile.value = null;
  if (billFileInput.value) {
    billFileInput.value.value = '';
  }
  buyForm.convert_to_expense = canAddExpense.value;
  buyForm.paid_by = authStore.user?.id || '';
  buyForm.expense_date = getTodayLocalDate();
  buyForm.title = '';
  buyForm.category_id = '';
  buyForm.total_amount = '';
  buyForm.payment_source = 1;
  buyForm.payment_mode = 2;
  buyForm.monthly_pool_id = '';
  buyForm.cash_advance_id = '';
  buyForm.split_type = 1;
  buyForm.selected_user_ids = [];
  buyForm.notes = '';
  submittingBuy.value = false;
  resetErrors(buyErrors);
};

const openBuyModal = (targetItems) => {
  if (!targetItems || targetItems.length === 0) return;
  resetBuyForm();
  buyTargetItems.value = targetItems;

  const estimatedSum = targetItems.reduce((sum, item) => sum + Number(item.estimated_cost || 0), 0);
  buyForm.title = targetItems.length === 1
    ? `Grocery: ${targetItems[0].item_name}`
    : `Grocery Purchase (${targetItems.length} items)`;
  buyForm.total_amount = estimatedSum > 0 ? String(Number(estimatedSum.toFixed(2))) : '';

  const firstCategory = targetItems.find((item) => item.category_id)?.category_id;
  buyForm.category_id = firstCategory || (categories.value[0]?.id ?? '');
  buyForm.selected_user_ids = members.value.map((member) => member.id);

  showBuyModal.value = true;
};

const closeBuyModal = () => {
  showBuyModal.value = false;
  resetBuyForm();
};

const handleBillFileChange = (event) => {
  clearFieldError(buyErrors, 'bill_image');
  const file = event.target.files?.[0] || null;
  if (!file) {
    selectedBillFile.value = null;
    return;
  }

  const extension = file.name.split('.').pop()?.toLowerCase() || '';
  if (extension === 'webp' || !['jpg', 'jpeg', 'png', 'gif', 'pdf'].includes(extension)) {
    buyErrors.bill_image = 'Only JPG, JPEG, PNG, GIF, or PDF files are allowed.';
    selectedBillFile.value = null;
    event.target.value = '';
    return;
  }

  if (file.size > 5 * 1024 * 1024) {
    buyErrors.bill_image = 'Attachment size must be 5 MB or less.';
    selectedBillFile.value = null;
    event.target.value = '';
    return;
  }

  selectedBillFile.value = file;
};

const submitBuyForm = async () => {
  resetErrors(buyErrors);

  if (!buyForm.paid_by) {
    buyErrors.paid_by = 'Please select who bought the items.';
    return;
  }

  if (!buyForm.expense_date) {
    buyErrors.expense_date = 'Please select the purchase date.';
    return;
  }

  if (buyForm.convert_to_expense && canAddExpense.value) {
    if (!buyForm.title.trim()) {
      buyErrors.title = 'Expense title is required.';
      return;
    }
    if (!buyForm.category_id) {
      buyErrors.category_id = 'Please select an expense category.';
      return;
    }
    if (!buyForm.total_amount || Number(buyForm.total_amount) <= 0) {
      buyErrors.total_amount = 'Enter a valid bill amount greater than zero.';
      return;
    }
    if (Number(buyForm.payment_source) === 3 && !buyForm.cash_advance_id) {
      buyErrors.cash_advance_id = 'Please select the linked cash advance.';
      return;
    }
    if (Number(buyForm.split_type) === 2 && buyForm.selected_user_ids.length === 0) {
      buyErrors.selected_user_ids = 'Select at least one flatmate to split with.';
      return;
    }
  }

  submittingBuy.value = true;
  try {
    const formData = new FormData();
    formData.append('item_ids', JSON.stringify(buyTargetItems.value.map((item) => item.id)));
    formData.append('convert_to_expense', buyForm.convert_to_expense && canAddExpense.value ? '1' : '0');
    formData.append('paid_by', String(buyForm.paid_by));
    formData.append('expense_date', buyForm.expense_date);
    formData.append('notes', buyForm.notes.trim());

    if (buyForm.convert_to_expense && canAddExpense.value) {
      formData.append('title', buyForm.title.trim());
      formData.append('category_id', String(buyForm.category_id));
      formData.append('total_amount', String(buyForm.total_amount));
      formData.append('payment_source', String(buyForm.payment_source));
      formData.append('payment_mode', String(buyForm.payment_mode));
      formData.append('split_type', String(buyForm.split_type));

      if (Number(buyForm.payment_source) === 1 && buyForm.monthly_pool_id) {
        formData.append('monthly_pool_id', String(buyForm.monthly_pool_id));
      }
      if (Number(buyForm.payment_source) === 3 && buyForm.cash_advance_id) {
        formData.append('cash_advance_id', String(buyForm.cash_advance_id));
      }
      if (Number(buyForm.split_type) === 2) {
        formData.append('selected_user_ids', JSON.stringify(buyForm.selected_user_ids));
      }
      if (selectedBillFile.value) {
        formData.append('bill_image', selectedBillFile.value);
      }
    }

    const response = await api.post('/grocery/mark-bought', formData, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });

    toastStore.success(response.data?.message || 'Items marked as bought.');
    closeBuyModal();
    clearSelection();
    await fetchItems(pagination.current_page);
  } catch (error) {
    applyBackendErrors(buyErrors, error);
    toastStore.error(error?.response?.data?.message || 'Unable to mark items as bought.');
  } finally {
    submittingBuy.value = false;
  }
};

const openDeleteModal = (item) => {
  deletingItem.value = item;
  deleting.value = false;
  showDeleteModal.value = true;
};

const closeDeleteModal = () => {
  showDeleteModal.value = false;
  deletingItem.value = null;
  deleting.value = false;
};

const confirmDeleteItem = async () => {
  if (!deletingItem.value) return;
  deleting.value = true;
  try {
    const response = await api.post(`/grocery/delete/${deletingItem.value.id}`);
    toastStore.success(response.data?.message || 'Stock item deleted.');
    closeDeleteModal();
    await fetchItems(pagination.current_page);
  } catch (error) {
    toastStore.error(error?.response?.data?.message || 'Unable to delete stock item.');
  } finally {
    deleting.value = false;
  }
};

const handleSeedDefaults = async () => {
  seedingDefaults.value = true;
  try {
    const response = await api.post('/grocery/seed-defaults');
    toastStore.success(response.data?.message || 'Default staples synced.');
    await fetchItems(1);
  } catch (error) {
    toastStore.error(error?.response?.data?.message || 'Unable to load default staples.');
  } finally {
    seedingDefaults.value = false;
  }
};

const shareWhatsappList = async () => {
  whatsappLoading.value = true;
  try {
    const response = await api.post('/grocery/whatsapp-list');
    const url = response.data?.data?.whatsapp_url || '';
    if (!url) {
      toastStore.info('Shopping list is currently empty.');
      return;
    }
    window.open(url, '_blank', 'noopener,noreferrer');
  } catch (error) {
    toastStore.error(error?.response?.data?.message || 'Unable to prepare WhatsApp list.');
  } finally {
    whatsappLoading.value = false;
  }
};

onMounted(() => {
  fetchItems(1);
});
</script>
