export default function registerSos(Alpine, fetchJsonWithCsrf) {
    async function request(url, body) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetchJsonWithCsrf(url, {
                cache: 'no-store',
                signal: controller.signal,
                ...(body ? { method: 'POST', body: JSON.stringify(body) } : {}),
            });
            if (!response.ok) throw new Error(String(response.status));
            return await response.json();
        } finally {
            clearTimeout(timeout);
        }
    }

    Alpine.data('guardSos', ({ sendUrl, statusUrl, guardId }) => ({
        alert: null,
        requestId: '',
        holding: false,
        sending: false,
        checking: false,
        failed: '',
        stale: false,
        location: '',
        category: '',
        saving: false,
        categoryError: false,

        init() {
            // Keep only the retry identifier on this tab. Coordinates stay out of storage.
            try { this.requestId = sessionStorage.getItem('sos-' + guardId) || ''; } catch {}
            this.refresh();
            this.poll = setInterval(() => {
                if (!document.hidden && this.requestId) this.refresh();
            }, 5000);
        },

        destroy() {
            this.cancel();
            clearInterval(this.poll);
        },

        remember(id) {
            this.requestId = id;
            try {
                if (id) sessionStorage.setItem('sos-' + guardId, id);
                else sessionStorage.removeItem('sos-' + guardId);
            } catch {}
        },

        open() {
            if (!this.$refs.panel.open) this.$refs.panel.showModal();
        },

        begin(event) {
            if (event.repeat || this.holding || this.sending || this.alert || this.failed) return;
            if (event.type === 'pointerdown') {
                if (!event.isPrimary || event.button !== 0) return;
                event.currentTarget.setPointerCapture(event.pointerId);
            }
            this.holding = true;
            this.timer = setTimeout(() => {
                this.holding = false;
                this.open();
                this.send();
            }, 2000);
        },

        cancel() {
            clearTimeout(this.timer);
            this.holding = false;
        },

        checkHold(event) {
            if (!this.holding || !event.currentTarget.hasPointerCapture(event.pointerId)) return;
            const box = event.currentTarget.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right
                || event.clientY < box.top || event.clientY > box.bottom) {
                this.cancel();
                event.currentTarget.releasePointerCapture(event.pointerId);
            }
        },

        async send() {
            if (this.sending || this.alert) return;
            this.sending = true;
            this.failed = '';
            if (!this.requestId) {
                const bytes = crypto.getRandomValues(new Uint8Array(16));
                this.remember(Array.from(bytes, b => b.toString(16).padStart(2, '0')).join(''));
            }
            try {
                const { alert } = await request(sendUrl, { request_id: this.requestId });
                this.accept(alert);
            } catch (error) {
                this.failed = ['401', '403', '419'].includes(error.message)
                    ? 'SOS not sent. Check your sign-in and guard account.'
                    : 'Delivery unconfirmed. Check your connection and retry.';
            } finally {
                this.sending = false;
            }
            // Treat location as a separate update, even if the browser denies permission.
            if (this.alert && this.alert.status !== 'resolved' && !this.alert.located) this.locate();
        },

        accept(alert) {
            this.cancel();
            this.failed = '';
            this.stale = false;
            this.alert = alert;
            this.remember(alert.status === 'resolved' ? '' : alert.request_id);
            if (!this.saving && !this.categoryError) this.category = alert.category || '';
            if (alert.located) this.location = 'shared';
            if (alert.status === 'resolved' && !this.$refs.panel.open) this.close();
        },

        async refresh() {
            if (this.checking || this.sending || this.alert?.status === 'resolved') return;
            const id = this.requestId;
            this.checking = true;
            try {
                const data = await request(statusUrl + (id ? '?request_id=' + id : ''));
                if (this.requestId !== id || this.sending) return;
                this.stale = false;
                if (data.alert) {
                    const lateReceipt = this.failed && !this.alert;
                    this.accept(data.alert);
                    if (lateReceipt && this.alert && !this.alert.located) this.locate();
                }
                else if (id && !this.alert) this.failed = 'Delivery unconfirmed. Retry or contact security directly.';
            } catch {
                this.stale = true;
                if (id && !this.alert) this.failed = 'Delivery unconfirmed. Check your connection and retry.';
            } finally {
                this.checking = false;
            }
        },

        locate() {
            const alert = this.alert;
            if (!navigator.geolocation || !window.isSecureContext) {
                this.location = 'unavailable';
                return;
            }
            this.location = 'finding';
            const failed = () => {
                if (this.alert?.id === alert.id) this.location = 'unavailable';
            };
            const share = async ({ coords }) => {
                if (this.alert?.id !== alert.id || this.alert.status === 'resolved') return;
                try {
                    await request(alert.details_url, {
                        latitude: coords.latitude, longitude: coords.longitude, accuracy_m: coords.accuracy,
                    });
                    if (this.alert?.id === alert.id) this.location = 'shared';
                } catch { failed(); }
            };
            try {
                navigator.geolocation.getCurrentPosition(share, failed, {
                    enableHighAccuracy: true, timeout: 10000, maximumAge: 0,
                });
            } catch { failed(); }
        },

        async saveCategory() {
            if (!this.category || this.saving) return;
            this.saving = true;
            this.categoryError = false;
            try {
                const { alert } = await request(this.alert.details_url, { category: this.category });
                this.alert.category = alert.category;
            } catch {
                this.categoryError = true;
            } finally {
                this.saving = false;
            }
        },

        close() {
            this.cancel();
            if (this.alert?.status === 'resolved') {
                this.alert = null;
                this.location = this.category = '';
                this.categoryError = false;
            }
        },

        get label() {
            if (this.holding) return 'Keep holding';
            if (this.sending) return 'Sending SOS…';
            if (this.failed) return 'Check SOS';
            return { pending: 'SOS sent', acknowledged: 'Acknowledged', resolved: 'Resolved' }[this.alert?.status] || 'Hold 2s';
        },
    }));

    Alpine.data('sosMonitor', (url, initial = null) => ({
        alerts: initial || [],
        count: 0,
        stale: false,
        loading: false,
        historyChanged: false,
        init() {
            if (initial === null) this.refresh();
            this.poll = setInterval(() => {
                if (!document.hidden) this.refresh();
            }, 5000);
        },
        destroy() { clearInterval(this.poll); },
        async refresh() {
            if (this.loading) return;
            this.loading = true;
            try {
                const data = await request(url);
                if (initial === null) {
                    this.count = data.count;
                } else {
                    if (this.alerts.some(old => !data.alerts.some(item => item.id === old.id))) {
                        this.historyChanged = true;
                    }
                    this.alerts = data.alerts;
                }
                this.stale = false;
            } catch {
                this.stale = true;
            } finally {
                this.loading = false;
            }
        },
    }));
}
