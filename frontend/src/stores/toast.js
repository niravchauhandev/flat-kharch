import { defineStore } from 'pinia';
import { ref } from 'vue';

let nextToastId = 1;
const timers = new Map();

export const useToastStore = defineStore('toast', () => {
    const items = ref([]);

    const remove = (id) => {
        if (timers.has(id)) {
            clearTimeout(timers.get(id));
            timers.delete(id);
        }
        items.value = items.value.filter((item) => item.id !== id);
    };

    const scheduleDismiss = (id, duration) => {
        if (!duration || duration <= 0) return;
        const timer = setTimeout(() => remove(id), duration);
        timers.set(id, timer);
    };

    const show = ({ type = 'success', title = '', message = '', duration } = {}) => {
        if (!message) return null;

        const defaultTitles = {
            success: 'Success',
            error: 'Error',
            warning: 'Warning',
            info: 'Info',
        };

        const defaultDuration = type === 'error' || type === 'warning' ? 4500 : 3500;
        const finalDuration = duration ?? defaultDuration;
        const id = nextToastId++;

        items.value.push({
            id,
            type,
            title: title || defaultTitles[type] || 'Notice',
            message,
            duration: finalDuration,
        });

        if (items.value.length > 4) {
            remove(items.value[0].id);
        }

        scheduleDismiss(id, finalDuration);
        return id;
    };

    const pause = (id) => {
        if (timers.has(id)) {
            clearTimeout(timers.get(id));
            timers.delete(id);
        }
    };

    const resume = (id) => {
        const target = items.value.find((item) => item.id === id);
        if (target && !timers.has(id)) {
            scheduleDismiss(id, Math.min(target.duration, 2500));
        }
    };

    const success = (message, title = 'Success', duration) =>
        show({ type: 'success', title, message, duration });

    const error = (message, title = 'Error', duration) =>
        show({ type: 'error', title, message, duration });

    const warning = (message, title = 'Warning', duration) =>
        show({ type: 'warning', title, message, duration });

    const info = (message, title = 'Info', duration) =>
        show({ type: 'info', title, message, duration });

    return {
        items,
        show,
        remove,
        pause,
        resume,
        success,
        error,
        warning,
        info,
    };
});
