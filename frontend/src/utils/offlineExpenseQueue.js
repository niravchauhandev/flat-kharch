const DB_NAME = 'flat_kharch_offline';
const DB_VERSION = 1;
const STORE_NAME = 'pending_expenses';
const META_KEY_PREFIX = 'flat_kharch_expense_meta_';

const isIndexedDbAvailable = () => typeof window !== 'undefined' && 'indexedDB' in window;

const openQueueDb = () => {
    return new Promise((resolve, reject) => {
        if (!isIndexedDbAvailable()) {
            reject(new Error('IndexedDB is unavailable.'));
            return;
        }

        const request = window.indexedDB.open(DB_NAME, DB_VERSION);

        request.onupgradeneeded = () => {
            const database = request.result;
            if (!database.objectStoreNames.contains(STORE_NAME)) {
                const store = database.createObjectStore(STORE_NAME, { keyPath: 'queue_id' });
                store.createIndex('user_id', 'user_id', { unique: false });
            }
        };

        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error || new Error('Unable to open offline storage.'));
    });
};

const runTransaction = async (mode, callback) => {
    const database = await openQueueDb();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, mode);
        const store = transaction.objectStore(STORE_NAME);
        let result;

        try {
            result = callback(store);
        } catch (error) {
            database.close();
            reject(error);
            return;
        }

        transaction.oncomplete = () => {
            database.close();
            resolve(result);
        };
        transaction.onerror = () => {
            database.close();
            reject(transaction.error || new Error('Offline storage operation failed.'));
        };
    });
};

const buildQueueId = () => `OFF-${Date.now()}-${Math.random().toString(36).slice(2, 8).toUpperCase()}`;

const ALLOWED_RECEIPT_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'pdf'];

const assertAllowedReceipt = (fileName, mimeType) => {
    const extension = String(fileName || '').split('.').pop().toLowerCase();
    const normalizedMime = String(mimeType || '').toLowerCase();
    if (extension === 'webp' || normalizedMime === 'image/webp' || !ALLOWED_RECEIPT_EXTENSIONS.includes(extension)) {
        throw new Error('Allowed file types: jpg, jpeg, png, gif, pdf.');
    }
};

export async function enqueueOfflineExpense({ userId, payload, display, billFile }) {
    if (billFile) {
        assertAllowedReceipt(billFile.name, billFile.type);
    }

    const record = {
        queue_id: buildQueueId(),
        user_id: Number(userId || 0),
        payload: { ...payload },
        display: {
            category_name: display?.category_name || '-',
            category_icon: display?.category_icon || '',
            payer_name: display?.payer_name || '-',
            payment_source_label: display?.payment_source_label || '-',
            payment_mode_label: display?.payment_mode_label || '-',
        },
        bill_blob: billFile ? billFile.slice(0, billFile.size, billFile.type) : null,
        bill_name: billFile ? billFile.name : '',
        bill_type: billFile ? billFile.type : '',
        created_at: new Date().toISOString(),
        sync_status: 'pending',
        last_error: '',
    };

    await runTransaction('readwrite', (store) => {
        store.put(record);
    });

    return record;
}

export async function getOfflineExpenses(userId) {
    if (!isIndexedDbAvailable() || !userId) return [];

    try {
        const database = await openQueueDb();
        return await new Promise((resolve, reject) => {
            const transaction = database.transaction(STORE_NAME, 'readonly');
            const store = transaction.objectStore(STORE_NAME);
            const request = store.getAll();

            request.onsuccess = () => {
                const items = (request.result || [])
                    .filter((item) => Number(item.user_id) === Number(userId))
                    .sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime());
                database.close();
                resolve(items);
            };
            request.onerror = () => {
                database.close();
                reject(request.error);
            };
        });
    } catch {
        return [];
    }
}

export async function getOfflineExpensesFifo(userId) {
    const items = await getOfflineExpenses(userId);
    return items.slice().reverse();
}

export async function updateOfflineExpense(queueId, changes) {
    if (!isIndexedDbAvailable() || !queueId) return;

    const database = await openQueueDb();
    return new Promise((resolve, reject) => {
        const transaction = database.transaction(STORE_NAME, 'readwrite');
        const store = transaction.objectStore(STORE_NAME);
        const getRequest = store.get(queueId);

        getRequest.onsuccess = () => {
            if (!getRequest.result) return;
            store.put({
                ...getRequest.result,
                ...changes,
            });
        };

        transaction.oncomplete = () => {
            database.close();
            resolve();
        };
        transaction.onerror = () => {
            database.close();
            reject(transaction.error);
        };
    });
}

export async function removeOfflineExpense(queueId) {
    if (!isIndexedDbAvailable() || !queueId) return;
    await runTransaction('readwrite', (store) => {
        store.delete(queueId);
    });
}

export async function clearOfflineExpensesForUser(userId) {
    if (!isIndexedDbAvailable() || !userId) return;

    const items = await getOfflineExpenses(userId);
    if (items.length === 0) return;

    await runTransaction('readwrite', (store) => {
        items.forEach((item) => store.delete(item.queue_id));
    });
}

export function buildExpenseFormDataFromQueued(record) {
    const payload = record.payload || {};
    const formData = new FormData();

    formData.append('title', String(payload.title || '').trim());
    formData.append('category_id', payload.category_id || '');
    formData.append('total_amount', payload.total_amount || '');
    formData.append('paid_by', payload.paid_by || '');
    formData.append('expense_date', payload.expense_date || '');
    formData.append('payment_source', payload.payment_source || '1');
    formData.append('payment_mode', payload.payment_mode || '1');
    formData.append('split_type', payload.split_type || '1');
    formData.append('monthly_pool_id', payload.monthly_pool_id || '');

    if (Number(payload.payment_source) === 3 && payload.cash_advance_id) {
        formData.append('cash_advance_id', payload.cash_advance_id);
    }

    formData.append('notes', String(payload.notes || '').trim());

    const splitType = Number(payload.split_type || 1);
    if (splitType === 2 && Array.isArray(payload.split_member_ids)) {
        formData.append('split_member_ids', JSON.stringify(payload.split_member_ids));
    } else if (splitType === 3 && Array.isArray(payload.custom_splits)) {
        formData.append('custom_splits', JSON.stringify(payload.custom_splits));
    }

    if (record.bill_blob && record.bill_name) {
        assertAllowedReceipt(record.bill_name, record.bill_type || record.bill_blob.type);
        const file = new File([record.bill_blob], record.bill_name, {
            type: record.bill_type || record.bill_blob.type || 'application/octet-stream',
        });
        formData.append('bill_image', file);
    }

    return formData;
}

export function saveExpenseMetaCache(userId, meta) {
    if (!userId) return;
    try {
        localStorage.setItem(`${META_KEY_PREFIX}${userId}`, JSON.stringify(meta));
    } catch {
        return;
    }
}

export function loadExpenseMetaCache(userId) {
    if (!userId) return null;
    try {
        const raw = localStorage.getItem(`${META_KEY_PREFIX}${userId}`);
        return raw ? JSON.parse(raw) : null;
    } catch {
        return null;
    }
}

export function clearExpenseMetaCache(userId) {
    if (!userId) return;
    try {
        localStorage.removeItem(`${META_KEY_PREFIX}${userId}`);
    } catch {
        return;
    }
}
