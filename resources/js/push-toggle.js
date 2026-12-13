/**
 * «تفعيل الإشعارات على هذا الجهاز» في قائمة الجرس (إشعارات الموبايل — Web Push).
 *
 * الحالات: off (يعرض زرّ التفعيل) · on (زرّ الإيقاف) · denied (محظورة من إعدادات المتصفح) ·
 * ios (آيفون خارج التطبيق المثبَّت: Safari لا يسمح بالإشعارات إلا من الشاشة الرئيسية) · unsupported (لا يظهر شيء).
 *
 * ⚠️ الجهاز قد يكون مشتركاً في المتصفح وغير مسجَّل في السيرفر (الخروج يحذف تسجيله ثم دخولٌ جديد):
 *    `data-registered` = جلسة السيرفر تعرف هذا الجهاز، وإلا يُعاد إرسال الاشتراك القائم بصمت.
 * ⚠️ التسجيل فوري إن وُجد window.Alpine وإلا عند alpine:init (نفس قاعدة attendance-grid).
 */
function base64UrlToUint8(value) {
    const padded = (value + '='.repeat((4 - (value.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(padded);
    return Uint8Array.from(raw, (c) => c.charCodeAt(0));
}

function registerPushToggle() {
    window.Alpine.data('pushToggle', () => ({
        state: 'unsupported',
        busy: false,
        failed: false,

        init() {
            const el = this.$el;
            this.key = el.dataset.key || '';
            this.subscribeUrl = el.dataset.subscribe;
            this.unsubscribeUrl = el.dataset.unsubscribe;
            this.csrf = el.dataset.csrf;

            const supported = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
            const ua = window.navigator.userAgent;
            const isIos = /iPad|iPhone|iPod/.test(ua) || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
            const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

            if (!this.key) {
                return;
            }

            if (isIos && !standalone) {
                this.state = 'ios';
                return;
            }

            if (!supported) {
                return;
            }

            if (Notification.permission === 'denied') {
                this.state = 'denied';
                return;
            }

            this.state = 'off';

            navigator.serviceWorker.ready
                .then((reg) => reg.pushManager.getSubscription())
                .then((sub) => {
                    if (!sub || Notification.permission !== 'granted') {
                        return;
                    }

                    this.state = 'on';

                    if (el.dataset.registered !== '1') {
                        this.send('POST', this.subscribeUrl, this.body(sub)).catch(() => {});
                    }
                })
                .catch(() => {});
        },

        body(sub) {
            const json = sub.toJSON();
            const encodings = window.PushManager.supportedContentEncodings || ['aesgcm'];

            return {
                endpoint: json.endpoint,
                keys: json.keys,
                contentEncoding: encodings.includes('aes128gcm') ? 'aes128gcm' : 'aesgcm',
            };
        },

        send(method, url, payload) {
            return fetch(url, {
                method,
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': this.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            }).then((res) => {
                if (!res.ok) {
                    throw new Error('push ' + res.status);
                }
                return res;
            });
        },

        async enable() {
            this.busy = true;
            this.failed = false;

            try {
                const permission = await Notification.requestPermission();

                if (permission !== 'granted') {
                    this.state = permission === 'denied' ? 'denied' : 'off';
                    return;
                }

                const reg = await navigator.serviceWorker.ready;
                let sub = await reg.pushManager.getSubscription();

                if (!sub) {
                    sub = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: base64UrlToUint8(this.key),
                    });
                }

                await this.send('POST', this.subscribeUrl, this.body(sub));
                this.state = 'on';
            } catch (e) {
                this.failed = true;
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            this.failed = false;

            try {
                const reg = await navigator.serviceWorker.ready;
                const sub = await reg.pushManager.getSubscription();

                if (sub) {
                    const endpoint = sub.endpoint;
                    await sub.unsubscribe();
                    await this.send('DELETE', this.unsubscribeUrl, { endpoint }).catch(() => {});
                }

                this.state = 'off';
            } catch (e) {
                this.failed = true;
            } finally {
                this.busy = false;
            }
        },
    }));
}

if (window.Alpine) {
    registerPushToggle();
} else {
    document.addEventListener('alpine:init', registerPushToggle);
}
