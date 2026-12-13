/*
 * Service Worker تطبيق المنظومة.
 *
 * ⚠️ لا يخزّن أي صفحة ولا أي أصل: كل طلب يذهب للسيرفر كما هو، فلا يرى المستخدم نسخةً قديمة أبداً.
 * الشيء الوحيد المخزَّن صفحة «لا يوجد اتصال»، تُعرض حين يفشل فتح صفحة لانقطاع الشبكة.
 *
 * ⚠️ لا يمسّ إلا تنقّل GET (فتح صفحة). طلبات Livewire (fetch/POST) والتنزيلات والنماذج تمرّ بلا تدخّل.
 *
 * مفتاح الإيقاف: لو لزم تعطيله من كل الأجهزة، استبدل هذا الملف بـ:
 *   self.addEventListener('install', () => self.skipWaiting());
 *   self.addEventListener('activate', () => self.registration.unregister());
 */
const CACHE = 'rern-offline-v1';
const OFFLINE_URL = '/offline.html';

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE)
            .then((cache) => cache.addAll([OFFLINE_URL, '/icons/icon-192.png']))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    const request = event.request;

    if (request.mode !== 'navigate' || request.method !== 'GET') {
        return;
    }

    event.respondWith(
        fetch(request).catch(() => caches.match(OFFLINE_URL))
    );
});

/*
 * إشعارات الموبايل (Web Push) — المحتوى من السيرفر (PushSender::payload): {title, body, url, tag}.
 * ⚠️ كل push يُعرض إشعاراً (userVisibleOnly) — وإلا عرض المتصفح إشعاراً عاماً من عنده.
 * الـtag نفسه يحلّ محلّ الإشعار السابق عن الموضوع نفسه لا يتراكم.
 */
self.addEventListener('push', (event) => {
    let data = {};
    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { body: event.data ? event.data.text() : '' };
    }

    const title = data.title || 'الشهر العقاري';

    // رقم غير المقروء على أيقونة التطبيق المثبَّت (حيث يدعمه المتصفح)
    const badge = Number.isInteger(data.unread) && 'setAppBadge' in self.navigator
        ? self.navigator.setAppBadge(data.unread).catch(() => {})
        : Promise.resolve();

    event.waitUntil(
        badge.then(() => self.registration.showNotification(title, {
            body: data.body || '',
            icon: '/icons/icon-192.png',
            badge: '/icons/icon-192.png',
            tag: data.tag || undefined,
            renotify: !!data.tag,
            dir: 'rtl',
            lang: 'ar',
            data: { url: data.url || '/notifications' },
        }))
    );
});

// الضغط على الإشعار: نافذة التطبيق المفتوحة تنتقل إلى الرابط، وإلا تُفتح نافذة جديدة
self.addEventListener('notificationclick', (event) => {
    event.notification.close();

    const url = new URL((event.notification.data && event.notification.data.url) || '/notifications', self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
            const win = wins.find((w) => new URL(w.url).origin === self.location.origin);

            if (win) {
                return win.focus().then((w) => (w || win).navigate(url));
            }

            return self.clients.openWindow(url);
        })
    );
});
