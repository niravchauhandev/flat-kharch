import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import apiClient from '@/api/axios';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import {
    getOfflineExpenses,
    getOfflineExpensesFifo,
    updateOfflineExpense,
    removeOfflineExpense,
    buildExpenseFormDataFromQueued,
} from '@/utils/offlineExpenseQueue';

const detectStandalone = () => {
    if (typeof window === 'undefined') return false;
    return (
        window.matchMedia?.('(display-mode: standalone)').matches ||
        window.navigator.standalone === true
    );
};

const detectIosSafari = () => {
    if (typeof window === 'undefined') return false;
    const userAgent = window.navigator.userAgent || '';
    const isIos = /iPad|iPhone|iPod/.test(userAgent) && !window.MSStream;
    const isSafari = /Safari/.test(userAgent) && !/CriOS|FxiOS|OPiOS|EdgiOS/.test(userAgent);
    return isIos && isSafari;
};

export const usePwaStore = defineStore('pwa', () => {
    const isOnline = ref(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const deferredPrompt = ref(null);
    const isStandalone = ref(detectStandalone());
    const isIosDevice = ref(detectIosSafari());
    const showIosInstallGuide = ref(false);
    const updateAvailable = ref(false);
    const pendingExpensesCount = ref(0);
    const isSyncing = ref(false);

    let initialized = false;
    let swRegistration = null;
    let waitingWorker = null;
    let refreshingForUpdate = false;

    const canInstall = computed(() => {
        if (isStandalone.value) return false;
        return !!deferredPrompt.value || isIosDevice.value;
    });

    const refreshPendingCount = async () => {
        const authStore = useAuthStore();
        if (!authStore.user?.id) {
            pendingExpensesCount.value = 0;
            return;
        }
        const items = await getOfflineExpenses(authStore.user.id);
        pendingExpensesCount.value = items.length;
    };

    const syncPendingExpenses = async (silent = false) => {
        const authStore = useAuthStore();
        const toast = useToastStore();

        if (!authStore.token || !authStore.user?.id) return;
        if (!navigator.onLine || isSyncing.value) return;

        const queue = await getOfflineExpensesFifo(authStore.user.id);
        pendingExpensesCount.value = queue.length;
        if (queue.length === 0) return;

        isSyncing.value = true;
        let syncedCount = 0;
        let failedCount = 0;
        let stoppedByNetwork = false;

        try {
            for (const record of queue) {
                if (!navigator.onLine) {
                    stoppedByNetwork = true;
                    break;
                }

                await updateOfflineExpense(record.queue_id, {
                    sync_status: 'syncing',
                    last_error: '',
                });

                try {
                    const formData = buildExpenseFormDataFromQueued(record);
                    const response = await apiClient.post('/expenses/store', formData, {
                        headers: { 'Content-Type': 'multipart/form-data' },
                    });

                    if (response.data?.status === 'success') {
                        await removeOfflineExpense(record.queue_id);
                        syncedCount += 1;
                    } else {
                        await updateOfflineExpense(record.queue_id, {
                            sync_status: 'failed',
                            last_error: response.data?.message || 'Unable to sync expense.',
                        });
                        failedCount += 1;
                    }
                } catch (error) {
                    if (!error.response) {
                        await updateOfflineExpense(record.queue_id, {
                            sync_status: 'pending',
                            last_error: 'Waiting for internet connection.',
                        });
                        stoppedByNetwork = true;
                        break;
                    }

                    const message = error.response?.data?.message || 'Validation failed while syncing.';
                    await updateOfflineExpense(record.queue_id, {
                        sync_status: 'failed',
                        last_error: message,
                    });
                    failedCount += 1;
                }
            }
        } finally {
            isSyncing.value = false;
            await refreshPendingCount();
            window.dispatchEvent(new CustomEvent('flat-kharch:expenses-synced', {
                detail: { syncedCount, failedCount },
            }));
        }

        if (syncedCount > 0) {
            toast.success(`${syncedCount} offline ${syncedCount === 1 ? 'expense' : 'expenses'} synced.`);
        }
        if (failedCount > 0) {
            toast.warning(`${failedCount} queued ${failedCount === 1 ? 'expense needs' : 'expenses need'} review on Daily Expenses.`);
        } else if (!silent && stoppedByNetwork) {
            toast.info('Connection lost. Remaining expenses stay queued offline.');
        }
    };

    const handleOnline = () => {
        isOnline.value = true;
        const toast = useToastStore();
        if (pendingExpensesCount.value > 0) {
            toast.info('Back online. Syncing pending expenses...');
            syncPendingExpenses(false);
        }
    };

    const handleOffline = () => {
        isOnline.value = false;
    };

    const handleBeforeInstallPrompt = (event) => {
        event.preventDefault();
        deferredPrompt.value = event;
    };

    const handleAppInstalled = () => {
        deferredPrompt.value = null;
        isStandalone.value = true;
        showIosInstallGuide.value = false;
    };

    const promptInstall = async () => {
        if (deferredPrompt.value) {
            deferredPrompt.value.prompt();
            const { outcome } = await deferredPrompt.value.userChoice;
            if (outcome === 'accepted') {
                deferredPrompt.value = null;
            }
            return;
        }
        if (isIosDevice.value && !isStandalone.value) {
            showIosInstallGuide.value = true;
        }
    };

    const closeIosInstallGuide = () => {
        showIosInstallGuide.value = false;
    };

    const markUpdateReady = (worker) => {
        if (!worker) return;
        waitingWorker = worker;
        updateAvailable.value = true;
    };

    const registerServiceWorker = async () => {
        if (typeof window === 'undefined' || !('serviceWorker' in navigator)) return;

        navigator.serviceWorker.addEventListener('controllerchange', () => {
            if (!refreshingForUpdate) return;
            refreshingForUpdate = false;
            window.location.reload();
        });

        try {
            swRegistration = await navigator.serviceWorker.register('/sw.js');

            if (swRegistration.waiting && navigator.serviceWorker.controller) {
                markUpdateReady(swRegistration.waiting);
            }

            swRegistration.addEventListener('updatefound', () => {
                const installing = swRegistration.installing;
                if (!installing) return;

                installing.addEventListener('statechange', () => {
                    if (installing.state === 'installed' && navigator.serviceWorker.controller) {
                        markUpdateReady(installing);
                    }
                });
            });

            swRegistration.update().catch(() => {});
        } catch {
            return;
        }
    };

    const applyUpdate = () => {
        if (!waitingWorker) return;
        refreshingForUpdate = true;
        waitingWorker.postMessage({ type: 'SKIP_WAITING' });
    };

    const dismissUpdate = () => {
        updateAvailable.value = false;
    };

    const init = () => {
        if (initialized || typeof window === 'undefined') return;
        initialized = true;

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);
        window.addEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
        window.addEventListener('appinstalled', handleAppInstalled);
        window.addEventListener('flat-kharch:offline-queue-updated', refreshPendingCount);

        const mediaQuery = window.matchMedia?.('(display-mode: standalone)');
        if (mediaQuery?.addEventListener) {
            mediaQuery.addEventListener('change', (event) => {
                isStandalone.value = event.matches || window.navigator.standalone === true;
            });
        }

        registerServiceWorker();
        refreshPendingCount().then(() => {
            if (isOnline.value && pendingExpensesCount.value > 0) {
                syncPendingExpenses(true);
            }
        });
    };

    return {
        isOnline,
        deferredPrompt,
        isStandalone,
        isIosDevice,
        canInstall,
        showIosInstallGuide,
        updateAvailable,
        pendingExpensesCount,
        isSyncing,
        init,
        promptInstall,
        closeIosInstallGuide,
        applyUpdate,
        dismissUpdate,
        refreshPendingCount,
        syncPendingExpenses,
    };
});
