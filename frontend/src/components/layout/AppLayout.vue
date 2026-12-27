<template>
  <div class="min-h-screen bg-[#F5F7F8] text-slate-900 flex">
    <!-- Desktop Left Sidebar (lg+) -->
    <aside
      class="hidden lg:flex fixed inset-y-0 left-0 z-40 w-[264px] bg-white border-r border-[#E6ECF0] flex-col justify-between"
    >
      <div>
        <!-- Brand Header -->
        <div class="h-[72px] flex items-center gap-3 px-6 border-b border-[#E6ECF0]">
          <div class="w-10 h-10 rounded-xl bg-white p-1 flex items-center justify-center border border-[#E6ECF0] shadow-xs shrink-0">
            <BrandLogo variant="icon" :size="32" class="w-8 h-8" />
          </div>
          <div class="min-w-0">
            <div class="flex items-baseline gap-1 font-extrabold text-[17px] tracking-tight leading-none">
              <span class="text-slate-900">Flat</span>
              <span class="text-emerald-600">Kharch</span>
            </div>
            <span class="block text-[10px] text-sky-600 font-semibold tracking-wider uppercase mt-1">
              Smart Expense Hub
            </span>
          </div>
        </div>

        <!-- Navigation Links -->
        <nav class="p-4 space-y-1.5">
          <router-link
            v-for="item in sidebarLinks"
            :key="item.to"
            :to="item.to"
            class="flex items-center gap-3 px-3.5 py-2.5 rounded-2xl font-semibold text-sm transition-all duration-150"
            :class="isActive(item.to)
              ? 'bg-sky-100 text-sky-700 border border-sky-200/80 shadow-xs'
              : 'text-slate-600 hover:text-slate-900 hover:bg-slate-100/80 border border-transparent'"
          >
            <component :is="item.icon" class="w-[18px] h-[18px]" :class="isActive(item.to) ? 'text-sky-600' : 'text-slate-400'" />
            <span>{{ item.label }}</span>
            <span
              v-if="item.badge"
              class="ml-auto text-[10px] px-2 py-0.5 rounded-full font-bold"
              :class="item.badgeType === 'live'
                ? 'bg-[#DCFCE7] text-[#15803D]'
                : 'bg-slate-100 text-slate-500'"
            >
              {{ item.badge }}
            </span>
          </router-link>
        </nav>
      </div>

      <!-- User Profile Bottom Card -->
      <div class="p-4 border-t border-[#E6ECF0]">
        <div class="p-3 rounded-2xl bg-[#F5F7F8] border border-[#E6ECF0] flex items-center justify-between gap-2.5">
          <div class="flex items-center gap-2.5 min-w-0">
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-sky-400 to-sky-500 flex items-center justify-center font-bold text-white text-sm shrink-0 overflow-hidden shadow-xs">
              <img v-if="authStore.userAvatar" :src="authStore.userAvatar" class="w-full h-full object-cover" />
              <span v-else>{{ authStore.user?.name ? authStore.user.name[0].toUpperCase() : '-' }}</span>
            </div>
            <div class="min-w-0">
              <p class="text-xs font-bold text-slate-900 truncate">{{ authStore.userName }}</p>
              <span
                class="inline-block text-[10px] px-1.5 py-0.5 rounded-full font-semibold mt-0.5"
                :class="authStore.isAdmin ? 'bg-sky-100 text-sky-700' : 'bg-[#DCFCE7] text-[#15803D]'"
              >
                {{ authStore.isAdmin ? 'Admin' : 'Member' }}
              </span>
            </div>
          </div>

          <button
            @click="handleLogout"
            title="Log Out"
            class="p-2 rounded-xl text-slate-400 hover:text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer"
          >
            <LogOut class="w-4 h-4" />
          </button>
        </div>
      </div>
    </aside>

    <!-- Main Content Column -->
    <div class="flex-1 lg:pl-[264px] flex flex-col min-w-0">
      <!-- Top App Bar (Matches reference screenshot on mobile!) -->
      <header class="sticky top-0 z-30 bg-[#F5F7F8]/90 backdrop-blur-md px-4 sm:px-6 lg:px-8 pt-3 pb-2.5">
        <div class="max-w-6xl mx-auto flex items-center justify-between gap-3">
          <!-- Left: Mobile Logo / Desktop Breadcrumb -->
          <div class="flex items-center gap-2.5 min-w-0">
            <div class="flex lg:hidden items-center gap-2 shrink-0">
              <BrandLogo variant="icon" :size="32" class="w-8 h-8 rounded-lg" />
              <div class="flex items-baseline gap-1 font-extrabold text-[17px] tracking-tight leading-none">
                <span class="text-slate-900">Flat</span>
                <span class="text-emerald-600">Kharch</span>
              </div>
            </div>

            <div class="hidden lg:flex items-center gap-2 text-xs text-slate-500 font-medium">
              <span class="px-3 py-1.5 rounded-full bg-[#DCFCE7] text-[#15803D] font-semibold">
                {{ currentMonthYear }}
              </span>
            </div>
          </div>

          <!-- Right: Install PWA + Sync Status Pill + Bell -->
          <div class="flex items-center gap-2 shrink-0">
            <button
              v-if="pwaStore.canInstall"
              @click="pwaStore.promptInstall"
              class="px-3 py-1.5 rounded-full fk-btn-blue font-bold text-[11px] flex items-center gap-1.5 cursor-pointer"
            >
              <Smartphone class="w-3.5 h-3.5" />
              <span class="hidden sm:inline">Install</span>
            </button>

            <button
              v-if="pwaStore.isOnline && pwaStore.pendingExpensesCount > 0"
              type="button"
              :disabled="pwaStore.isSyncing"
              @click="pwaStore.syncPendingExpenses(false)"
              class="px-3 py-1.5 rounded-full bg-amber-50 border border-amber-200 shadow-xs text-amber-800 text-xs font-bold flex items-center gap-1.5 cursor-pointer disabled:opacity-70"
            >
              <RefreshCw class="w-3 h-3 text-amber-600" :class="pwaStore.isSyncing ? 'animate-spin' : ''" />
              <span>{{ pwaStore.isSyncing ? 'Please wait...' : `${pwaStore.pendingExpensesCount} Pending` }}</span>
            </button>

            <div
              v-else-if="!pwaStore.isOnline"
              class="px-3 py-1.5 rounded-full bg-rose-50 border border-rose-200 shadow-xs text-rose-700 text-xs font-bold flex items-center gap-1.5"
            >
              <WifiOff class="w-3.5 h-3.5 text-rose-600" />
              <span>{{ pwaStore.pendingExpensesCount > 0 ? `Offline (${pwaStore.pendingExpensesCount})` : 'Offline' }}</span>
            </div>

            <div
              v-else
              class="px-3 py-1.5 rounded-full bg-white border border-[#E6ECF0] shadow-xs text-slate-700 text-xs font-semibold flex items-center gap-1.5"
            >
              <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
              <span>Synced</span>
            </div>

            <button
              @click="toggleNotifications"
              aria-label="Notifications"
              class="w-9 h-9 rounded-xl bg-white border border-[#E6ECF0] shadow-xs flex items-center justify-center text-slate-700 hover:border-sky-200 hover:text-sky-600 transition cursor-pointer relative"
            >
              <Bell class="w-[18px] h-[18px]" />
              <span
                v-if="unreadNotifications > 0"
                class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold flex items-center justify-center shadow-xs"
              >
                {{ unreadNotifications > 9 ? '9+' : unreadNotifications }}
              </span>
            </button>
          </div>
        </div>
      </header>

      <!-- Page Content Outlet -->
      <main class="flex-1 px-4 sm:px-6 lg:px-8 pt-2 fk-main-pb max-w-6xl w-full mx-auto">
        <div
          v-if="pwaStore.updateAvailable"
          class="mb-3 px-4 py-2.5 rounded-2xl bg-sky-50 border border-sky-200 flex items-center justify-between gap-3 text-xs"
        >
          <p class="font-semibold text-sky-900">
            A new version of Flat-Kharch is ready.
          </p>
          <div class="flex items-center gap-2 shrink-0">
            <button
              type="button"
              @click="pwaStore.applyUpdate"
              class="px-3 py-1 rounded-xl fk-btn-blue text-[11px] font-bold cursor-pointer"
            >
              Refresh
            </button>
            <button
              type="button"
              @click="pwaStore.dismissUpdate"
              aria-label="Dismiss update notice"
              class="w-6 h-6 rounded-lg bg-white border border-sky-200 flex items-center justify-center text-sky-700 cursor-pointer"
            >
              <X class="w-3.5 h-3.5" />
            </button>
          </div>
        </div>

        <div
          v-if="!pwaStore.isOnline"
          class="mb-3 px-4 py-2.5 rounded-2xl bg-amber-50 border border-amber-200 flex items-center gap-2.5 text-xs text-amber-900"
        >
          <WifiOff class="w-4 h-4 text-amber-600 shrink-0" />
          <p class="font-semibold">
            You are offline. New Daily Expenses will save locally and auto-sync when internet returns; other actions need internet.
          </p>
        </div>

        <slot />
      </main>
    </div>

    <!-- Mobile / Tablet Bottom Navigation Bar (one entry per module) -->
    <nav
      aria-label="Bottom Navigation"
      class="lg:hidden fixed inset-x-0 bottom-0 z-40 bg-white/95 backdrop-blur-xl border-t border-[#E6ECF0] rounded-t-[26px] shadow-[0_-8px_30px_rgba(15,23,42,0.06)] fk-bottom-nav px-2 pt-2"
    >
      <div class="grid grid-cols-5 items-end max-w-lg mx-auto relative">
        <!-- 1. Home / Dashboard -->
        <router-link
          to="/dashboard"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/dashboard') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <Home class="w-[20px] h-[20px]" :class="isActive('/dashboard') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/dashboard') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Home
          </span>
        </router-link>

        <!-- 2. Pool -->
        <router-link
          to="/pool"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/pool') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <WalletCards class="w-[20px] h-[20px]" :class="isActive('/pool') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/pool') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Pool
          </span>
        </router-link>

        <!-- 3. Center Raised Primary Module (Daily Expenses) -->
        <router-link
          to="/expenses"
          class="flex flex-col items-center justify-end gap-1 py-1 group -mt-8 relative z-10"
        >
          <span
            class="w-[62px] h-[62px] rounded-[22px] fk-fab-halo p-1.5 flex items-center justify-center transition-transform duration-150 group-active:scale-95"
            :class="isActive('/expenses') ? 'ring-2 ring-sky-400/70' : ''"
          >
            <span class="w-full h-full rounded-[16px] fk-fab-inner flex items-center justify-center text-white">
              <Receipt class="w-6 h-6 stroke-[2.3]" />
            </span>
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/expenses') ? 'font-extrabold text-sky-700' : 'font-bold text-sky-600'"
          >
            Expenses
          </span>
        </router-link>

        <!-- 4. Cash Advances -->
        <router-link
          to="/cash-advance"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isActive('/cash-advance') ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <HandCoins class="w-[20px] h-[20px]" :class="isActive('/cash-advance') ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isActive('/cash-advance') ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            Cash
          </span>
        </router-link>

        <!-- 5. More Modules & Account Sheet -->
        <button
          @click="showMoreSheet = true"
          class="flex flex-col items-center justify-center gap-1 py-1 transition-colors cursor-pointer"
        >
          <span
            class="w-12 h-8 rounded-full flex items-center justify-center transition-all duration-200"
            :class="isMoreMenuActive ? 'bg-sky-100 text-sky-600' : 'text-slate-500'"
          >
            <LayoutGrid class="w-[20px] h-[20px]" :class="isMoreMenuActive ? 'stroke-[2.3]' : 'stroke-[1.9]'" />
          </span>
          <span
            class="text-[11px] leading-none tracking-tight"
            :class="isMoreMenuActive ? 'font-bold text-sky-600' : 'font-medium text-slate-500'"
          >
            More
          </span>
        </button>
      </div>
    </nav>

    <!-- Mobile More Modules & Account Sheet -->
    <div
      v-if="showMoreSheet"
      @click.self="showMoreSheet = false"
      class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white w-full sm:max-w-sm rounded-t-[28px] sm:rounded-[26px] p-5 pb-7 sm:pb-6 shadow-2xl border border-[#E6ECF0] fk-animate-up max-h-[85vh] overflow-y-auto">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>

        <!-- User Header -->
        <div class="flex items-center gap-3.5 p-3.5 rounded-2xl bg-gradient-to-br from-[#DCFCE7] to-[#BBF7D0]/80 border border-emerald-200/80 mb-4">
          <div class="w-12 h-12 rounded-2xl bg-white border border-emerald-200 flex items-center justify-center font-extrabold text-emerald-700 text-lg overflow-hidden shrink-0 shadow-xs">
            <img v-if="authStore.userAvatar" :src="authStore.userAvatar" class="w-full h-full object-cover" />
            <span v-else>{{ authStore.user?.name ? authStore.user.name[0].toUpperCase() : '-' }}</span>
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-sm font-extrabold text-[#064E3B] truncate">{{ authStore.userName }}</p>
            <p class="text-xs text-[#15803D] truncate">{{ authStore.user?.email || authStore.user?.phone || '-' }}</p>
          </div>
          <span class="px-2.5 py-1 rounded-full bg-white text-[10px] font-bold text-[#065F46] shrink-0">
            {{ authStore.isAdmin ? 'Admin' : 'Member' }}
          </span>
        </div>

        <p class="px-1 pb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
          More Modules
        </p>

        <div class="space-y-1.5">
          <router-link
            v-for="item in moreMenuLinks"
            :key="item.to"
            :to="item.to"
            @click="showMoreSheet = false"
            class="w-full flex items-center justify-between px-3.5 py-3 rounded-2xl text-sm font-semibold transition"
            :class="isActive(item.to)
              ? 'bg-sky-50 text-sky-700 border border-sky-200/80'
              : 'hover:bg-[#F5F7F8] text-slate-800 border border-transparent'"
          >
            <span class="flex items-center gap-3">
              <span
                class="w-9 h-9 rounded-xl flex items-center justify-center"
                :class="isActive(item.to) ? 'bg-sky-100 text-sky-600' : 'bg-slate-100 text-slate-600'"
              >
                <component :is="item.icon" class="w-4 h-4" />
              </span>
              {{ item.label }}
            </span>
            <ChevronRight class="w-4 h-4 text-slate-400" />
          </router-link>

          <button
            v-if="pwaStore.canInstall"
            @click="triggerInstallFromSheet"
            class="w-full flex items-center justify-between px-3.5 py-3 rounded-2xl hover:bg-sky-50 text-sm font-semibold text-sky-700 transition cursor-pointer"
          >
            <span class="flex items-center gap-3">
              <span class="w-9 h-9 rounded-xl bg-sky-100 text-sky-600 flex items-center justify-center">
                <Smartphone class="w-4 h-4" />
              </span>
              Install Mobile App
            </span>
            <ChevronRight class="w-4 h-4 text-sky-500" />
          </button>
        </div>

        <div class="pt-4 mt-3 border-t border-[#E6ECF0]">
          <button
            @click="handleLogout"
            class="w-full py-3 rounded-2xl bg-rose-50 hover:bg-rose-100 border border-rose-200/80 text-rose-600 font-bold text-sm flex items-center justify-center gap-2 transition cursor-pointer"
          >
            <LogOut class="w-4 h-4" />
            <span>Log Out</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Notifications Popover / Sheet -->
    <div
      v-if="showNotifications"
      @click.self="showNotifications = false"
      class="fixed inset-0 z-50 bg-slate-900/40 backdrop-blur-[2px] flex items-end sm:items-start sm:justify-end p-0 sm:p-4 sm:pt-16"
    >
      <div class="bg-white w-full sm:max-w-sm rounded-t-[28px] sm:rounded-[22px] p-5 shadow-2xl border border-[#E6ECF0] fk-animate-up max-h-[80vh] flex flex-col">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between gap-2 mb-3.5">
          <div class="flex items-center gap-2">
            <h3 class="text-sm font-extrabold text-slate-900">Notifications</h3>
            <span
              v-if="unreadNotifications > 0"
              class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-600 text-[10px] font-bold"
            >
              {{ unreadNotifications }} unread
            </span>
          </div>

          <div class="flex items-center gap-1.5">
            <button
              v-if="unreadNotifications > 0"
              :disabled="markingAllRead"
              @click="markAllNotificationsRead"
              class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 text-[11px] font-bold cursor-pointer disabled:opacity-60"
            >
              {{ markingAllRead ? 'Please wait...' : 'Mark all read' }}
            </button>
            <button @click="showNotifications = false" class="w-7 h-7 rounded-lg bg-slate-100 flex items-center justify-center text-slate-500 cursor-pointer">
              <X class="w-4 h-4" />
            </button>
          </div>
        </div>

        <!-- Push Notification Banner inside Notifications Sheet -->
        <div
          v-if="pwaStore.pushConfigured && (pwaStore.pushSupported || pwaStore.pushIosNeedsInstall)"
          class="mb-3 p-3 rounded-2xl border flex items-center justify-between gap-2.5 text-xs"
          :class="pwaStore.pushEnabled
            ? 'bg-emerald-50/80 border-emerald-200'
            : (pwaStore.pushPermission === 'denied' ? 'bg-rose-50/80 border-rose-200' : 'bg-sky-50/80 border-sky-200')"
        >
          <div class="flex items-center gap-2.5 min-w-0">
            <span
              class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0"
              :class="pwaStore.pushEnabled
                ? 'bg-emerald-100 text-emerald-600'
                : (pwaStore.pushPermission === 'denied' ? 'bg-rose-100 text-rose-600' : 'bg-sky-100 text-sky-600')"
            >
              <BellRing v-if="pwaStore.pushEnabled" class="w-4 h-4" />
              <BellOff v-else class="w-4 h-4" />
            </span>
            <div class="min-w-0">
              <p class="font-bold text-slate-900 truncate">
                {{ pwaStore.pushEnabled
                  ? 'Push Alerts Active'
                  : (pwaStore.pushPermission === 'denied' ? 'Push Alerts Blocked' : 'Turn On Push Alerts') }}
              </p>
              <p class="text-[11px] text-slate-600 leading-snug">
                {{ pwaStore.pushEnabled
                  ? 'Instant sound alerts on this device.'
                  : (pwaStore.pushIosNeedsInstall
                    ? 'Add to Home Screen on iPhone first.'
                    : (pwaStore.pushPermission === 'denied'
                      ? 'Allow notifications in browser settings.'
                      : 'Get instant alerts when a member adds an expense.')) }}
              </p>
            </div>
          </div>

          <button
            v-if="pwaStore.pushPermission !== 'denied'"
            type="button"
            :disabled="pwaStore.pushBusy"
            @click="togglePushFromUi"
            class="px-3 py-1.5 rounded-xl text-[11px] font-bold shrink-0 cursor-pointer disabled:opacity-60"
            :class="pwaStore.pushEnabled
              ? 'bg-white border border-emerald-200 text-emerald-700 hover:bg-emerald-50'
              : 'fk-btn-blue'"
          >
            {{ pwaStore.pushBusy ? 'Please wait...' : (pwaStore.pushEnabled ? 'Turn Off' : 'Enable') }}
          </button>
        </div>

        <div v-if="notificationsLoading" class="py-8 text-center text-xs text-slate-500 font-medium">
          Loading notifications...
        </div>

        <div v-else-if="notifications.length === 0" class="py-8 text-center text-xs text-slate-500 font-medium">
          No reminders right now.
        </div>

        <div v-else class="space-y-2 text-xs overflow-y-auto pr-0.5">
          <button
            v-for="item in notifications"
            :key="item.id"
            type="button"
            @click="openNotification(item)"
            class="w-full text-left p-3 rounded-2xl border transition cursor-pointer flex items-start gap-2.5"
            :class="Number(item.read_status) === 1
              ? ([3, 6].includes(Number(item.notification_type))
                ? 'bg-rose-50 border-rose-200/80'
                : 'bg-[#F0F9FF] border-sky-200/80')
              : 'bg-[#F8FAFC] border-[#E6ECF0] opacity-75'"
          >
            <span
              class="w-2 h-2 rounded-full mt-1.5 shrink-0"
              :class="Number(item.read_status) === 1
                ? ([3, 6].includes(Number(item.notification_type)) ? 'bg-rose-500' : 'bg-sky-500')
                : 'bg-slate-300'"
            ></span>
            <div class="min-w-0 flex-1">
              <p class="font-bold text-slate-900">{{ item.title }}</p>
              <p class="text-slate-600 mt-0.5 leading-relaxed">{{ item.message }}</p>
              <span class="inline-block mt-1 text-[10px] font-bold text-slate-400">
                {{ item.notification_type_label }}
              </span>
            </div>
          </button>
        </div>
      </div>
    </div>
    <!-- iOS Add to Home Screen Guide -->
    <div
      v-if="pwaStore.showIosInstallGuide"
      @click.self="pwaStore.closeIosInstallGuide"
      class="fixed inset-0 z-[70] bg-slate-900/50 backdrop-blur-[2px] flex items-end sm:items-center justify-center p-0 sm:p-4"
    >
      <div class="bg-white w-full sm:max-w-sm rounded-t-[28px] sm:rounded-[24px] p-5 sm:p-6 shadow-2xl border border-[#E6ECF0] fk-animate-up">
        <div class="w-10 h-1 rounded-full bg-slate-200 mx-auto mb-4 sm:hidden"></div>
        <div class="flex items-center justify-between mb-3">
          <h3 class="text-base font-extrabold text-slate-900">Install on iPhone / iPad</h3>
          <button
            type="button"
            @click="pwaStore.closeIosInstallGuide"
            aria-label="Close install guide"
            class="w-8 h-8 rounded-xl bg-[#F5F7F8] flex items-center justify-center text-slate-500 cursor-pointer"
          >
            <X class="w-4 h-4" />
          </button>
        </div>
        <ol class="space-y-2.5 text-xs text-slate-700 font-medium list-decimal list-inside leading-relaxed">
          <li>Tap the <strong>Share</strong> icon in Safari toolbar.</li>
          <li>Scroll down and tap <strong>Add to Home Screen</strong>.</li>
          <li>Tap <strong>Add</strong> at the top right corner.</li>
        </ol>
        <button
          type="button"
          @click="pwaStore.closeIosInstallGuide"
          class="mt-5 w-full py-2.5 rounded-2xl fk-btn-blue text-xs font-bold cursor-pointer"
        >
          Got it
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { usePwaStore } from '@/stores/pwa';
import apiClient from '@/api/axios';
import BrandLogo from '@/components/common/BrandLogo.vue';
import {
  Home,
  LayoutDashboard,
  LayoutGrid,
  Users,
  Receipt,
  WalletCards,
  HandCoins,
  UtensilsCrossed,
  ListChecks,
  FileSpreadsheet,
  ShoppingCart,
  PlaneTakeoff,
  ScrollText,
  FileBarChart2,
  LogOut,
  Bell,
  BellRing,
  BellOff,
  X,
  Smartphone,
  ChevronRight,
  WifiOff,
  RefreshCw,
} from 'lucide-vue-next';

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const pwaStore = usePwaStore();

const showMoreSheet = ref(false);
const showNotifications = ref(false);
const notifications = ref([]);
const unreadNotifications = ref(0);
const notificationsLoading = ref(false);
const markingAllRead = ref(false);
const currentMonthYear = new Date().toLocaleString('en-US', { month: 'long', year: 'numeric' });
let notificationPollTimer = null;

const sidebarLinks = [
  { to: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { to: '/pool', label: 'Monthly Pool', icon: WalletCards },
  { to: '/cash-advance', label: 'Cash Advances', icon: HandCoins },
  { to: '/expenses', label: 'Daily Expenses', icon: Receipt },
  { to: '/meal-poll', label: 'Meal Poll', icon: UtensilsCrossed },
  { to: '/chores', label: 'Chore Wheel', icon: ListChecks },
  { to: '/fixed-bills', label: 'Fixed Bills', icon: FileSpreadsheet },
  { to: '/grocery', label: 'Grocery & Stock', icon: ShoppingCart },
  { to: '/leave', label: 'Away Mode', icon: PlaneTakeoff },
  { to: '/room-rules', label: 'Room Rules', icon: ScrollText },
  { to: '/reports', label: 'Reports', icon: FileBarChart2 },
  { to: '/members', label: 'Flat Members', icon: Users },
];

// Only modules not already in the mobile bottom bar live inside the More sheet
const moreMenuLinks = [
  { to: '/meal-poll', label: 'Meal Poll', icon: UtensilsCrossed },
  { to: '/chores', label: 'Chore Wheel', icon: ListChecks },
  { to: '/fixed-bills', label: 'Fixed Bills', icon: FileSpreadsheet },
  { to: '/grocery', label: 'Grocery & Stock', icon: ShoppingCart },
  { to: '/leave', label: 'Away Mode', icon: PlaneTakeoff },
  { to: '/room-rules', label: 'Room Rules', icon: ScrollText },
  { to: '/reports', label: 'Reports', icon: FileBarChart2 },
  { to: '/members', label: 'Flat Members', icon: Users },
];

const isActive = (path) => route.path === path;
const isMoreMenuActive = computed(() => showMoreSheet.value || moreMenuLinks.some((item) => route.path === item.to));

const handleLogout = async () => {
  showMoreSheet.value = false;
  await authStore.logout();
  router.push('/login');
};

const triggerInstallFromSheet = async () => {
  showMoreSheet.value = false;
  await pwaStore.promptInstall();
};

const togglePushFromUi = async () => {
  if (pwaStore.pushEnabled) {
    await pwaStore.disablePushNotifications();
  } else {
    await pwaStore.enablePushNotifications();
  }
};

const fetchNotifications = async (showSpinner = false) => {
  if (!authStore.token || !pwaStore.isOnline) return;
  if (showSpinner) notificationsLoading.value = true;
  try {
    const response = await apiClient.post('/notifications', { limit: 15 });
    if (response.data?.status === 'success') {
      notifications.value = response.data.data.notifications || [];
      unreadNotifications.value = Number(response.data.data.unread_count || 0);
    }
  } catch (err) {
  } finally {
    if (showSpinner) notificationsLoading.value = false;
  }
};

const toggleNotifications = async () => {
  showNotifications.value = true;
  await fetchNotifications(notifications.value.length === 0);
};

const openNotification = async (item) => {
  if (Number(item.read_status) === 1) {
    try {
      await apiClient.post(`/notifications/${item.id}/read`);
      item.read_status = 2;
      unreadNotifications.value = Math.max(0, unreadNotifications.value - 1);
    } catch (err) {
    }
  }
  showNotifications.value = false;
  if (item.action_url) {
    router.push(item.action_url);
  }
};

const markAllNotificationsRead = async () => {
  markingAllRead.value = true;
  try {
    await apiClient.post('/notifications/read-all');
    notifications.value = notifications.value.map((item) => ({
      ...item,
      read_status: 2,
    }));
    unreadNotifications.value = 0;
  } finally {
    markingAllRead.value = false;
  }
};

const onNotificationsUpdated = () => fetchNotifications(false);

onMounted(() => {
  window.addEventListener('flat-kharch:notifications-updated', onNotificationsUpdated);
  pwaStore.refreshPendingCount();
  fetchNotifications(false);
  notificationPollTimer = setInterval(() => fetchNotifications(false), 60000);
});

onUnmounted(() => {
  window.removeEventListener('flat-kharch:notifications-updated', onNotificationsUpdated);
  clearInterval(notificationPollTimer);
});
</script>
