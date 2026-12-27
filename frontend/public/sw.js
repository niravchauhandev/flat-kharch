const CACHE_VERSION = 'v7';
const SHELL_CACHE = `flat-kharch-shell-${CACHE_VERSION}`;
const RUNTIME_CACHE = `flat-kharch-runtime-${CACHE_VERSION}`;
const MAX_RUNTIME_ENTRIES = 60;

const STATIC_SHELL_ASSETS = [
  '/',
  '/manifest.json',
  '/flat-kharch-logo.png',
  '/flat-kharch-icon.png',
  '/favicon.ico',
  '/pwa-icons/icon-192x192.png',
  '/pwa-icons/icon-512x512.png',
];

const isSameOriginAsset = (url) => {
  return (
    url.pathname.startsWith('/assets/') ||
    url.pathname.startsWith('/build/') ||
    url.pathname.startsWith('/pwa-icons/') ||
    url.pathname.startsWith('/icons/') ||
    /\.(?:js|css|png|jpg|jpeg|gif|svg|ico|woff2?)$/i.test(url.pathname)
  );
};

const trimCache = async (cacheName, maxItems) => {
  const cache = await caches.open(cacheName);
  const keys = await cache.keys();
  if (keys.length <= maxItems) return;
  const overflow = keys.length - maxItems;
  await Promise.all(keys.slice(0, overflow).map((request) => cache.delete(request)));
};

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(SHELL_CACHE).then((cache) => {
      return Promise.allSettled(
        STATIC_SHELL_ASSETS.map((asset) => cache.add(asset))
      );
    })
  );

  // Activate immediately only on first install; keep waiting on upgrades so the UI can prompt the user
  if (!self.registration.active) {
    self.skipWaiting();
  }
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) => {
      return Promise.all(
        keys
          .filter((key) => key !== SHELL_CACHE && key !== RUNTIME_CACHE)
          .map((key) => caches.delete(key))
      );
    })
  );
  self.clients.claim();
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

self.addEventListener('push', (event) => {
  let payload = {};
  if (event.data) {
    try {
      payload = event.data.json();
    } catch {
      payload = { notification: { title: 'Flat Kharch', body: event.data.text() } };
    }
  }

  const notificationPayload = payload.notification || {};
  const data = payload.data || {};
  const title = notificationPayload.title || data.title || 'Flat Kharch';
  const body = notificationPayload.body || data.body || 'You have a new update in Flat Kharch.';
  const actionUrl = data.action_url || payload.fcmOptions?.link || '/dashboard';
  const tag = notificationPayload.tag || data.tag || `flat-kharch-${data.type || 'general'}`;
  const icon = notificationPayload.icon || '/pwa-icons/icon-192x192.png';
  const badge = notificationPayload.badge || '/pwa-icons/icon-192x192.png';

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      const hasFocusedClient = windowClients.some((client) => client.focused && client.visibilityState === 'visible');

      // Notify open tabs so the in-app bell badge updates immediately
      windowClients.forEach((client) => {
        client.postMessage({
          type: 'FLAT_KHARCH_PUSH',
          payload: {
            title,
            body,
            action_url: actionUrl,
            tag,
            data,
            in_foreground: hasFocusedClient,
          },
        });
      });

      // Avoid duplicate OS banner if user is actively looking at the app
      if (hasFocusedClient) {
        return null;
      }

      return self.registration.showNotification(title, {
        body,
        icon,
        badge,
        tag,
        renotify: true,
        silent: false,
        vibrate: [200, 100, 200],
        data: {
          action_url: actionUrl,
        },
      });
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const rawTarget = event.notification?.data?.action_url || '/dashboard';
  const targetUrl = new URL(rawTarget, self.location.origin).href;

  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((windowClients) => {
      for (const client of windowClients) {
        if (client.url.startsWith(self.location.origin) && 'focus' in client) {
          client.focus();
          if ('navigate' in client) {
            return client.navigate(targetUrl).catch(() => {});
          }
          return null;
        }
      }

      if (self.clients.openWindow) {
        return self.clients.openWindow(targetUrl);
      }
      return null;
    })
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const requestUrl = new URL(request.url);

  if (
    request.method !== 'GET' ||
    requestUrl.origin !== self.location.origin ||
    requestUrl.pathname.startsWith('/api') ||
    requestUrl.pathname.startsWith('/uploads')
  ) {
    return;
  }

  // Always check network first for navigation so deploys deliver fresh HTML shells
  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          if (response && response.status === 200 && response.type === 'basic') {
            const copy = response.clone();
            caches.open(SHELL_CACHE).then((cache) => cache.put('/', copy));
          }
          return response;
        })
        .catch(() => caches.match('/'))
    );
    return;
  }

  // Stale-while-revalidate for static assets and hashed JS/CSS bundles
  if (isSameOriginAsset(requestUrl)) {
    event.respondWith(
      caches.match(request).then((cached) => {
        const networkFetch = fetch(request)
          .then((response) => {
            if (response && response.status === 200 && response.type === 'basic') {
              const copy = response.clone();
              caches.open(RUNTIME_CACHE).then((cache) => {
                cache.put(request, copy);
                trimCache(RUNTIME_CACHE, MAX_RUNTIME_ENTRIES);
              });
            }
            return response;
          })
          .catch(() => cached);

        return cached || networkFetch;
      })
    );
    return;
  }

  event.respondWith(
    fetch(request).catch(() => caches.match(request))
  );
});
