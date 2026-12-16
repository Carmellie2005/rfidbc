const sync = window.PatrolSync;
const owner = document.querySelector('[data-patrol-owner]')?.dataset.patrolOwner;
const supported = Boolean(owner && sync && window.isSecureContext && window.crypto?.subtle && 'indexedDB' in window);

// On browsers without Background Sync, reopening any guard page can finish an upload.
if (supported && !document.getElementById('patrol-record-form')) {
    const resume = () => {
        if (navigator.onLine) void sync.flush(owner);
    };
    window.addEventListener('online', resume);
    window.addEventListener('pageshow', resume);
}

export default function patrolOffline(fetchJsonWithCsrf) {
    return {
        online: navigator.onLine,
        polling: false,
        offlineAvailable: supported,
        signingKey: '',
        receipt: null,
        preparing: false,
        queuedIds: [],
        lastSubmittedId: null,
        syncBusy: false,
        syncMessage: '',
        saveError: '',
        retryTimer: null,

        async initOffline() {
            if (!supported) return;
            try {
                this.queuedIds = await sync.pending(owner);
                if (this.queuedIds.includes(Number(this.patrolLogId))) {
                    this.resetPatrol('This checkpoint is already saved on this device.');
                }
                this.signingKey = (await sync.keysFor(owner)).publicKey;
            } catch {
                this.offlineAvailable = false;
                this.syncMessage = 'Device storage is unavailable. Keep this page online to submit.';
                return;
            }

            this.retryTimer = setInterval(() => {
                if (this.online && !document.hidden) this.resumePatrols();
            }, 60000);
            this.onWorkerMessage = event => this.workerUpdate(event);
            navigator.serviceWorker?.addEventListener('message', this.onWorkerMessage);
            this.resumePatrols();
        },

        destroy() {
            clearInterval(this.pollingTimer);
            clearInterval(this.retryTimer);
            if (this.onWorkerMessage) navigator.serviceWorker?.removeEventListener('message', this.onWorkerMessage);
            this.stopCamera();
        },

        ownsReceipt(receipt) {
            return sync.ownerOf(receipt.scan) === owner;
        },

        resumePatrols() {
            this.online = navigator.onLine;
            if (!this.online || !this.signingKey) return;
            if (this.pendingScan && !this.receipt) void this.preparePatrol();
            if (this.queuedIds.length) void this.syncPatrols();
        },

        // Polls include the key and receive a receipt in the same response. A scan
        // already present in the initial HTML needs this one-time request.
        async preparePatrol() {
            if (this.preparing || !this.signingKey || !this.patrolLogId) return;
            const id = Number(this.patrolLogId);
            this.preparing = true;
            try {
                const response = await fetchJsonWithCsrf('/patrol/offline/prepare', {
                    method: 'POST', body: JSON.stringify({ patrol_log_id: id, public_key: this.signingKey }),
                });
                if (!response.ok) throw new Error();
                const receipt = await response.json();
                if (Number(this.patrolLogId) === id && receipt.scan.id === id && this.ownsReceipt(receipt)) {
                    this.receipt = receipt;
                    this.saveError = '';
                }
            } catch {
                this.saveError = 'Reconnect to prepare this checkpoint for offline use.';
            } finally {
                this.preparing = false;
            }
        },

        async savePatrol(form) {
            this.saveError = '';
            if (!this.receipt) {
                this.saveError = 'Keep this form open and reconnect to finish preparing the scan.';
                this.resumePatrols();
                return;
            }
            this.submittingPatrol = true;
            this.stopCamera();
            try {
                await sync.enqueue(owner, this.receipt, form);
            } catch (error) {
                this.saveError = error?.name === 'ConstraintError'
                    ? 'This scan is already saved on this device. Reopen the page to sync it.'
                    : 'Patrol could not be saved. Keep this form open, check device storage and retry.';
                this.submittingPatrol = false;
                return;
            }

            const id = this.receipt.scan.id;
            this.lastSubmittedId = id;
            this.queuedIds = [...this.queuedIds, id];
            this.incidentEvidence = this.incidentEvidence.filter(item => !this.incidentEvidenceSelected(item.id));
            this.syncMessage = 'Saved on this device. The supervisor will receive it after sync.';
            this.resetPatrol('Waiting for your next ESP32 checkpoint scan.');
            this.submittingPatrol = false;
            this.$nextTick(() => this.$refs.syncStatus?.scrollIntoView({ block: 'nearest' }));
            void sync.schedule(owner);
            if (navigator.onLine) void this.syncPatrols();
        },

        async syncPatrols(manual = false) {
            if (this.syncBusy || !this.online || !supported) return;
            this.syncBusy = true;
            try {
                const result = await sync.flush(owner, manual);
                await this.updateSyncStatus(result);
                if (result.retry) void sync.schedule(owner);
            } finally {
                this.syncBusy = false;
            }
        },

        workerUpdate(event) {
            const data = event.data;
            if (data?.type === 'patrol-sync' && data.owner === owner) {
                void this.updateSyncStatus(data.result);
            }
        },

        async updateSyncStatus(result) {
            const previous = this.queuedIds.length;
            this.queuedIds = await sync.pending(owner);
            if (this.queuedIds.length) {
                if (result.message) {
                    this.syncMessage = result.id ? 'Scan #' + result.id + ' · ' + result.message : result.message;
                }
            } else if (previous) {
                this.syncMessage = 'All saved patrols synced successfully.';
                void this.loadIncidentEvidence();
            }
        },
    };
}
