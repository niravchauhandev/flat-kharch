import { initializeApp, getApps, getApp } from 'firebase/app';
import { getMessaging, getToken, deleteToken, isSupported } from 'firebase/messaging';

const STORAGE_TOKEN_KEY = 'flat_kharch_fcm_token';
const STORAGE_DISABLED_KEY = 'flat_kharch_push_muted';

export const getFirebaseWebConfig = () => {
    const apiKey = (import.meta.env.VITE_FIREBASE_API_KEY || '').trim();
    const authDomain = (import.meta.env.VITE_FIREBASE_AUTH_DOMAIN || '').trim();
    const projectId = (import.meta.env.VITE_FIREBASE_PROJECT_ID || '').trim();
    const storageBucket = (import.meta.env.VITE_FIREBASE_STORAGE_BUCKET || '').trim();
    const messagingSenderId = (import.meta.env.VITE_FIREBASE_MESSAGING_SENDER_ID || '').trim();
    const appId = (import.meta.env.VITE_FIREBASE_APP_ID || '').trim();
    const vapidKey = (import.meta.env.VITE_FIREBASE_VAPID_KEY || '').trim();

    return {
        apiKey,
        authDomain,
        projectId,
        storageBucket,
        messagingSenderId,
        appId,
        vapidKey,
    };
};

export const isFirebaseWebConfigured = () => {
    const firebaseConfig = getFirebaseWebConfig();
    return Boolean(
        firebaseConfig.apiKey &&
        firebaseConfig.projectId &&
        firebaseConfig.messagingSenderId &&
        firebaseConfig.appId &&
        firebaseConfig.vapidKey
    );
};

export const detectDeviceType = () => {
    if (typeof navigator === 'undefined') return 1;
    const userAgent = navigator.userAgent || '';
    if (/iPad|iPhone|iPod/.test(userAgent) && !window.MSStream) return 3;
    if (/Android/i.test(userAgent)) return 2;
    return 1;
};

export const detectDeviceName = () => {
    if (typeof navigator === 'undefined') return '-';
    const userAgent = navigator.userAgent || '';
    let operatingSystem = '';
    if (/iPhone/.test(userAgent)) operatingSystem = 'iPhone';
    else if (/iPad/.test(userAgent)) operatingSystem = 'iPad';
    else if (/Android/i.test(userAgent)) operatingSystem = 'Android';
    else if (/Windows/i.test(userAgent)) operatingSystem = 'Windows';
    else if (/Macintosh|Mac OS X/i.test(userAgent)) operatingSystem = 'Mac';
    else if (/Linux/i.test(userAgent)) operatingSystem = 'Linux';

    let browserName = '';
    if (/Edg\//i.test(userAgent)) browserName = 'Edge';
    else if (/CriOS|Chrome\//i.test(userAgent)) browserName = 'Chrome';
    else if (/FxiOS|Firefox\//i.test(userAgent)) browserName = 'Firefox';
    else if (/Safari\//i.test(userAgent)) browserName = 'Safari';

    const label = [operatingSystem, browserName].filter(Boolean).join(' ').trim();
    return label ? label.slice(0, 120) : '-';
};

export const isIosNeedsHomeScreen = () => {
    if (typeof window === 'undefined') return false;
    const userAgent = window.navigator.userAgent || '';
    const isIos = /iPad|iPhone|iPod/.test(userAgent) && !window.MSStream;
    const isStandalone =
        window.matchMedia?.('(display-mode: standalone)').matches ||
        window.navigator.standalone === true;
    return isIos && !isStandalone;
};

export const isPushBrowserSupported = async () => {
    if (typeof window === 'undefined') return false;
    if (!('Notification' in window) || !('serviceWorker' in navigator) || !('PushManager' in window)) {
        return false;
    }
    try {
        return await isSupported();
    } catch {
        return false;
    }
};

export const getSavedFcmToken = () => {
    try {
        return localStorage.getItem(STORAGE_TOKEN_KEY) || '';
    } catch {
        return '';
    }
};

export const setSavedFcmToken = (token) => {
    try {
        if (token) {
            localStorage.setItem(STORAGE_TOKEN_KEY, token);
        } else {
            localStorage.removeItem(STORAGE_TOKEN_KEY);
        }
    } catch {
        return;
    }
};

export const isPushMutedByUser = () => {
    try {
        return localStorage.getItem(STORAGE_DISABLED_KEY) === '1';
    } catch {
        return false;
    }
};

export const setPushMutedByUser = (muted) => {
    try {
        if (muted) {
            localStorage.setItem(STORAGE_DISABLED_KEY, '1');
        } else {
            localStorage.removeItem(STORAGE_DISABLED_KEY);
        }
    } catch {
        return;
    }
};

const getOrInitMessaging = () => {
    const firebaseConfig = getFirebaseWebConfig();
    const firebaseApp = getApps().length > 0 ? getApp() : initializeApp({
        apiKey: firebaseConfig.apiKey,
        authDomain: firebaseConfig.authDomain,
        projectId: firebaseConfig.projectId,
        storageBucket: firebaseConfig.storageBucket,
        messagingSenderId: firebaseConfig.messagingSenderId,
        appId: firebaseConfig.appId,
    });
    return { messaging: getMessaging(firebaseApp), vapidKey: firebaseConfig.vapidKey };
};

export const obtainFcmToken = async (swRegistration = null) => {
    if (!isFirebaseWebConfigured()) {
        throw new Error('Firebase push settings are not configured yet.');
    }

    const registration = swRegistration || (await navigator.serviceWorker.ready);
    const { messaging, vapidKey } = getOrInitMessaging();

    const token = await getToken(messaging, {
        vapidKey,
        serviceWorkerRegistration: registration,
    });

    if (!token) {
        throw new Error('Could not generate push notification token.');
    }

    setSavedFcmToken(token);
    return token;
};

export const revokeLocalFcmToken = async () => {
    try {
        if (isFirebaseWebConfigured()) {
            const { messaging } = getOrInitMessaging();
            await deleteToken(messaging).catch(() => {});
        }
    } catch {
        return;
    } finally {
        setSavedFcmToken('');
    }
};

export const playNotificationChime = () => {
    try {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (!AudioContextClass) return;

        const audioContext = new AudioContextClass();
        const startTime = audioContext.currentTime;

        const notes = [
            { frequency: 659.25, offset: 0, duration: 0.14 },
            { frequency: 880.0, offset: 0.11, duration: 0.22 },
        ];

        notes.forEach((note) => {
            const oscillator = audioContext.createOscillator();
            const gainNode = audioContext.createGain();

            oscillator.type = 'sine';
            oscillator.frequency.setValueAtTime(note.frequency, startTime + note.offset);

            gainNode.gain.setValueAtTime(0.0001, startTime + note.offset);
            gainNode.gain.exponentialRampToValueAtTime(0.12, startTime + note.offset + 0.02);
            gainNode.gain.exponentialRampToValueAtTime(0.0001, startTime + note.offset + note.duration);

            oscillator.connect(gainNode);
            gainNode.connect(audioContext.destination);

            oscillator.start(startTime + note.offset);
            oscillator.stop(startTime + note.offset + note.duration + 0.02);
        });

        setTimeout(() => {
            audioContext.close().catch(() => {});
        }, 600);
    } catch {
        return;
    }
};
