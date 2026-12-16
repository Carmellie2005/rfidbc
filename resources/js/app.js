import './bootstrap';

import Alpine from 'alpinejs';
import registerSos from './sos';
import patrolOffline from './patrolOffline';
import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

window.Alpine = Alpine;
window.Chart = Chart;

const LOCALHOST_HOSTNAMES = ['localhost', '127.0.0.1', '[::1]', '::1'];

function imageFromDataUrl(dataUrl) {
    return new Promise((resolve, reject) => {
        const image = new Image();

        image.onload = () => resolve(image);
        image.onerror = () => reject(new Error('The captured image could not be read.'));
        image.src = dataUrl;
    });
}

function isLocalhostHostname(hostname = window.location.hostname) {
    return LOCALHOST_HOSTNAMES.includes(hostname);
}

function canUseLiveCameraPreview() {
    return Boolean(window.isSecureContext || isLocalhostHostname());
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';
}

function updateCsrfToken(token) {
    if (! token) {
        return;
    }

    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
    document.querySelectorAll('input[name="_token"]').forEach((input) => {
        input.value = token;
    });
}

async function refreshCsrfToken(refreshUrl = '/csrf-token') {
    let response;

    try {
        response = await fetch(refreshUrl, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
    } catch (error) {
        return false;
    }

    const data = await response.json().catch(() => ({}));

    if (! response.ok || ! data.token) {
        return false;
    }

    updateCsrfToken(data.token);

    return true;
}

function csrfJsonHeaders() {
    const headers = {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const token = csrfToken();

    if (token) {
        headers['X-CSRF-TOKEN'] = token;
    }

    return headers;
}

function cameraAccessMessage(error = null, insecureFallbackMessage = null, permissionFallbackMessage = null) {
    const name = error?.name || '';

    if (! canUseLiveCameraPreview()) {
        return insecureFallbackMessage || 'Live camera preview needs HTTPS on phones. Open this system through HTTPS and try again.';
    }

    if (['NotAllowedError', 'PermissionDeniedError', 'SecurityError'].includes(name)) {
        return permissionFallbackMessage || 'Camera permission was blocked. Allow camera access in the browser settings, then try again.';
    }

    if (['NotFoundError', 'DevicesNotFoundError'].includes(name)) {
        return 'No camera was found on this device.';
    }

    if (['NotReadableError', 'TrackStartError'].includes(name)) {
        return 'The camera is already being used by another app.';
    }

    return error?.message || 'Camera permission was denied or unavailable.';
}

function cameraTorchCapable(stream) {
    const [track] = stream?.getVideoTracks?.() || [];
    const capabilities = track?.getCapabilities?.() || {};

    return Boolean(capabilities.torch);
}

async function setCameraTorch(stream, enabled) {
    const [track] = stream?.getVideoTracks?.() || [];

    if (! track || typeof track.applyConstraints !== 'function' || ! cameraTorchCapable(stream)) {
        return false;
    }

    try {
        await track.applyConstraints({ advanced: [{ torch: Boolean(enabled) }] });

        return true;
    } catch (error) {
        return false;
    }
}

async function dataUrlFromImageFile(file, options = {}) {
    const { maxSize = 1280, quality = 0.82 } = options;

    if (! file || (file.type && ! file.type.startsWith('image/'))) {
        throw new Error('Choose a valid image file.');
    }

    const source = await new Promise((resolve, reject) => {
        const reader = new FileReader();

        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(new Error('The selected image could not be read.'));
        reader.readAsDataURL(file);
    });

    const image = await imageFromDataUrl(source);
    const width = image.naturalWidth || image.width;
    const height = image.naturalHeight || image.height;
    const scale = Math.min(1, maxSize / Math.max(width, height));
    const canvas = document.createElement('canvas');

    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));

    const context = canvas.getContext('2d');

    if (! context) {
        throw new Error('The selected image could not be prepared.');
    }

    context.drawImage(image, 0, 0, canvas.width, canvas.height);

    return canvas.toDataURL('image/jpeg', quality);
}

function compressedImageName(name) {
    const cleanName = String(name || 'patrol-photo').trim() || 'patrol-photo';
    const withoutExtension = cleanName.replace(/\.[^.]+$/, '');

    return `${withoutExtension || 'patrol-photo'}.jpg`;
}

async function compressedImageFile(file, options = {}) {
    if (! file || (file.type && ! file.type.startsWith('image/'))) {
        return file;
    }

    try {
        const dataUrl = await dataUrlFromImageFile(file, {
            maxSize: 1280,
            quality: 0.72,
            ...options,
        });
        const response = await fetch(dataUrl);
        const blob = await response.blob();

        if (! blob?.size || typeof File === 'undefined') {
            return file;
        }

        return new File([blob], compressedImageName(file.name), {
            type: 'image/jpeg',
            lastModified: file.lastModified || Date.now(),
        });
    } catch (error) {
        return file;
    }
}

async function stampedIncidentImageFile(file, capturedAt, coords, options = {}) {
    if (! file || (file.type && ! file.type.startsWith('image/'))) {
        throw new Error('Choose a valid incident photo.');
    }

    const source = await new Promise((resolve, reject) => {
        const reader = new FileReader();

        reader.onload = () => resolve(reader.result);
        reader.onerror = () => reject(new Error('The incident photo could not be read.'));
        reader.readAsDataURL(file);
    });
    const image = await imageFromDataUrl(source);
    const maxSize = options.maxSize || 1280;
    const width = image.naturalWidth || image.width;
    const height = image.naturalHeight || image.height;
    const scale = Math.min(1, maxSize / Math.max(width, height));
    const canvas = document.createElement('canvas');

    canvas.width = Math.max(1, Math.round(width * scale));
    canvas.height = Math.max(1, Math.round(height * scale));

    const context = canvas.getContext('2d');

    if (! context) {
        throw new Error('The incident photo could not be prepared.');
    }

    context.drawImage(image, 0, 0, canvas.width, canvas.height);

    const latitude = Number(coords?.latitude);
    const longitude = Number(coords?.longitude);
    const accuracy = Number(coords?.accuracy);
    const stampDate = capturedAt instanceof Date ? capturedAt : new Date(capturedAt);
    const timeLabel = Number.isNaN(stampDate.getTime())
        ? String(capturedAt || 'Time unavailable')
        : stampDate.toLocaleString('en-US', {
            month: 'short',
            day: '2-digit',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            second: '2-digit',
            hour12: true,
        });
    const gpsLabel = Number.isFinite(latitude) && Number.isFinite(longitude)
        ? `${latitude.toFixed(6)}, ${longitude.toFixed(6)}`
        : 'GPS unavailable';
    const accuracyLabel = Number.isFinite(accuracy) && accuracy > 0
        ? `Accuracy: +/- ${Math.round(accuracy)}m`
        : '';
    const fontSize = Math.max(16, Math.round(canvas.width * 0.023));
    const padding = Math.max(12, Math.round(canvas.width * 0.02));
    const lineHeight = Math.round(fontSize * 1.35);
    const lines = [
        'INCIDENT EVIDENCE',
        `Time: ${timeLabel}`,
        `GPS: ${gpsLabel}`,
        ...(accuracyLabel ? [accuracyLabel] : []),
    ];
    const boxHeight = (lineHeight * lines.length) + (padding * 2);
    const boxTop = Math.max(0, canvas.height - boxHeight);

    context.fillStyle = 'rgba(15, 23, 42, 0.82)';
    context.fillRect(0, boxTop, canvas.width, boxHeight);
    context.fillStyle = '#ffffff';
    context.font = `600 ${fontSize}px Arial, sans-serif`;
    context.textBaseline = 'top';

    lines.forEach((line, index) => {
        context.fillText(line, padding, boxTop + padding + (index * lineHeight));
    });

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', options.quality || 0.8));

    if (! blob?.size || typeof File === 'undefined') {
        throw new Error('The stamped incident photo could not be prepared.');
    }

    return new File([blob], compressedImageName(file.name), {
        type: 'image/jpeg',
        lastModified: file.lastModified || Date.now(),
    });
}

async function replaceInputImagesWithCompressedCopies(input, options = {}) {
    if (! input?.files?.length || typeof DataTransfer === 'undefined') {
        return false;
    }

    const transfer = new DataTransfer();

    for (const file of Array.from(input.files)) {
        transfer.items.add(await compressedImageFile(file, options));
    }

    input.files = transfer.files;

    return true;
}

let deferredPwaInstallPrompt = null;
let serviceWorkerRegistrationPromise = null;
const pwaInstallPromptListeners = new Set();

function isPwaInstalled() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;
}

function canRegisterServiceWorker() {
    return 'serviceWorker' in navigator
        && (window.isSecureContext || isLocalhostHostname());
}

function registerServiceWorker() {
    if (! canRegisterServiceWorker()) {
        return Promise.resolve(null);
    }

    if (! serviceWorkerRegistrationPromise) {
        serviceWorkerRegistrationPromise = navigator.serviceWorker.register('/sw.js')
            .then((registration) => {
                registration.update?.();

                return registration;
            })
            .catch(() => null);
    }

    return serviceWorkerRegistrationPromise;
}

async function fetchJsonWithCsrf(url, options = {}, retried = false) {
    const isFormDataBody = typeof FormData !== 'undefined' && options.body instanceof FormData;
    const requestHeaders = isFormDataBody
        ? {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        }
        : csrfJsonHeaders();
    const token = csrfToken();

    if (token) {
        requestHeaders['X-CSRF-TOKEN'] = token;
    }

    const response = await fetch(url, {
        credentials: 'same-origin',
        ...options,
        headers: {
            ...requestHeaders,
            ...(options.headers || {}),
        },
    });

    if (response.status === 419 && ! retried && await refreshCsrfToken()) {
        return fetchJsonWithCsrf(url, options, true);
    }

    return response;
}

Alpine.data('presenceHeartbeat', (config = {}) => ({
    intervalId: null,

    init() {
        this.send();
        this.intervalId = window.setInterval(() => this.send(), config.intervalMs || 60000);
    },

    destroy() {
        if (this.intervalId) {
            window.clearInterval(this.intervalId);
        }
    },

    async send() {
        if (! config.url) {
            return;
        }

        try {
            await fetchJsonWithCsrf(config.url, {
                method: 'POST',
                body: JSON.stringify({}),
            });
        } catch (error) {
            // A temporary network failure should not interrupt the guard interface.
        }
    },
}));

function base64UrlToUint8Array(base64UrlString) {
    const padding = '='.repeat((4 - (base64UrlString.length % 4)) % 4);
    const base64 = `${base64UrlString}${padding}`.replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);

    return Uint8Array.from([...rawData].map((character) => character.charCodeAt(0)));
}

function uint8ArrayToBase64Url(array) {
    const binary = [...array].map((byte) => String.fromCharCode(byte)).join('');

    return window.btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
}

function subscriptionUsesPublicKey(subscription, publicKey) {
    const applicationServerKey = subscription?.options?.applicationServerKey;

    if (! applicationServerKey) {
        return true;
    }

    return uint8ArrayToBase64Url(new Uint8Array(applicationServerKey)) === publicKey;
}

function canUseWebPush() {
    return Boolean(
        canRegisterServiceWorker()
        && 'Notification' in window
        && 'PushManager' in window
    );
}

function notifyPwaInstallPromptListeners() {
    pwaInstallPromptListeners.forEach((listener) => listener(deferredPwaInstallPrompt));
}

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredPwaInstallPrompt = event;
    notifyPwaInstallPromptListeners();
});

window.addEventListener('appinstalled', () => {
    deferredPwaInstallPrompt = null;
    notifyPwaInstallPromptListeners();
});

if (canRegisterServiceWorker()) {
    window.addEventListener('load', () => {
        registerServiceWorker();
    });
}

Alpine.data('pwaInstallPrompt', (config = {}) => ({
    appName: config.appName || 'SLSU BC Patrol',
    startUrl: config.startUrl || '/',
    deferredPrompt: null,
    canInstall: false,
    installed: false,
    checkingInstall: true,
    serviceWorkerReady: false,
    installState: 'idle',
    installModalOpen: false,
    message: '',
    promptListener: null,
    installConfirmationTimer: null,

    init() {
        this.installed = isPwaInstalled();
        this.syncInstallPrompt();

        this.promptListener = () => {
            this.syncInstallPrompt();
        };

        pwaInstallPromptListeners.add(this.promptListener);

        registerServiceWorker().then((registration) => {
            this.serviceWorkerReady = Boolean(registration || navigator.serviceWorker?.controller);
            this.checkingInstall = false;
        });

        setTimeout(() => {
            this.checkingInstall = false;
        }, 3000);

        window.addEventListener('appinstalled', () => {
            this.clearInstallConfirmationTimer();
            this.installed = true;
            this.canInstall = false;
            this.deferredPrompt = null;
            this.installState = 'installed';
            this.installModalOpen = true;
            this.message = `${this.appName} installed successfully.`;
        });
    },

    destroy() {
        if (this.promptListener) {
            pwaInstallPromptListeners.delete(this.promptListener);
        }

        this.clearInstallConfirmationTimer();
    },

    clearInstallConfirmationTimer() {
        if (! this.installConfirmationTimer) {
            return;
        }

        clearTimeout(this.installConfirmationTimer);
        this.installConfirmationTimer = null;
    },

    syncInstallPrompt() {
        this.deferredPrompt = deferredPwaInstallPrompt;
        this.canInstall = Boolean(this.deferredPrompt) && ! this.installed;

        if (this.canInstall) {
            this.message = '';
        }
    },

    isBusy() {
        return ['preparing', 'prompting', 'installing'].includes(this.installState);
    },

    isLocalhost() {
        return isLocalhostHostname();
    },

    canDismissInstallModal() {
        return this.installModalOpen && ! ['preparing', 'prompting'].includes(this.installState);
    },

    closeInstallModal() {
        if (! this.canDismissInstallModal()) {
            return;
        }

        this.installModalOpen = false;
    },

    installModalTitle() {
        if (this.installState === 'preparing') {
            return 'Preparing install';
        }

        if (this.installState === 'prompting') {
            return 'Confirm installation';
        }

        if (this.installState === 'installing') {
            return 'Installing in browser';
        }

        if (this.installState === 'installed') {
            return 'Installed successfully';
        }

        if (this.message === 'Installation was cancelled. No app was installed.') {
            return 'Installation cancelled';
        }

        return 'Install not available';
    },

    installModalMessage() {
        if (this.installState === 'preparing') {
            return 'Preparing the app for installation.';
        }

        if (this.installState === 'prompting') {
            return 'Confirm the install request in your browser.';
        }

        if (this.installState === 'installing') {
            return 'Finish the browser install popup. The success message will appear after the browser confirms the app was installed.';
        }

        if (this.installState === 'installed') {
            return `${this.appName} is ready. Open the app login to continue.`;
        }

        return this.message || this.unavailableMessage();
    },

    isIos() {
        return /iphone|ipad|ipod/i.test(window.navigator.userAgent);
    },

    unavailableMessage() {
        if (this.isIos()) {
            return 'On iPhone, use Share then Add to Home Screen.';
        }

        if (! window.isSecureContext && ! this.isLocalhost()) {
            return 'Install needs HTTPS. Local Wi-Fi IP testing can still use the browser menu then Add to Home screen.';
        }

        if (this.checkingInstall || ! this.serviceWorkerReady) {
            return 'Preparing install. Wait a few seconds, then tap Install Now again.';
        }

        return 'Use Chrome or Edge, then open the browser menu and choose Install app or Add to Home screen.';
    },

    installLabel() {
        if (this.installState === 'preparing' || (this.checkingInstall && ! this.canInstall)) {
            return 'Preparing Install';
        }

        if (this.installState === 'prompting') {
            return 'Confirm Install';
        }

        if (this.installState === 'installing') {
            return 'Installing...';
        }

        if (this.installed || this.installState === 'installed') {
            return 'Open App';
        }

        return 'Install Now';
    },

    openApp() {
        window.location.href = this.startUrl;
    },

    installOrOpen() {
        if (this.installed || this.installState === 'installed') {
            this.openApp();
            return;
        }

        this.install();
    },

    async install() {
        if (this.isBusy()) {
            return;
        }

        this.installModalOpen = true;

        if (this.installed || this.installState === 'installed') {
            this.installState = 'installed';
            this.message = `${this.appName} is ready.`;
            return;
        }

        this.installState = 'preparing';
        this.message = 'Preparing install...';
        await registerServiceWorker();

        this.installed = isPwaInstalled();
        this.syncInstallPrompt();

        if (this.installed) {
            this.installState = 'installed';
            this.message = `${this.appName} is ready.`;
            return;
        }

        if (! this.deferredPrompt) {
            this.installState = 'idle';
            this.message = this.unavailableMessage();
            return;
        }

        const prompt = this.deferredPrompt;

        this.installState = 'prompting';
        this.message = 'Confirm the install request in your browser.';

        try {
            prompt.prompt();
        } catch {
            this.installState = 'idle';
            this.message = this.unavailableMessage();
            return;
        }

        const choice = await prompt.userChoice.catch(() => ({ outcome: 'dismissed' }));

        this.clearInstallConfirmationTimer();

        if (choice.outcome === 'accepted') {
            this.installState = 'installing';
            this.message = `Waiting for your browser to confirm ${this.appName} was installed.`;
            this.installConfirmationTimer = setTimeout(() => {
                if (this.installed || this.installState !== 'installing') {
                    return;
                }

                this.installState = 'idle';
                this.message = 'Install request was accepted. If the browser is still showing the install popup, finish it there. The app will show as installed once the browser confirms.';
                this.installConfirmationTimer = null;
            }, 10000);
        } else {
            this.installState = 'idle';
            this.message = 'Installation was cancelled. No app was installed.';
        }

        if (deferredPwaInstallPrompt === prompt) {
            deferredPwaInstallPrompt = null;
            notifyPwaInstallPromptListeners();
        }

        this.deferredPrompt = null;
        this.canInstall = false;

        this.installed = isPwaInstalled();
    },
}));

Alpine.data('guardTutorial', (config = {}) => ({
    open: false,
    currentStep: 0,
    completing: false,
    error: '',
    completeUrl: config.completeUrl || '',
    autoOpen: config.autoOpen || false,
    steps: [
        {
            title: 'Welcome, Guard',
            heading: 'Your account is ready',
            body: 'After changing your password, you can start using the patrol system with your own secure login.',
        },
        {
            title: 'Step 1',
            heading: 'Scan the RFID checkpoint',
            body: 'Go to the patrol area and wait for the ESP32 checkpoint scan to appear in the system.',
        },
        {
            title: 'Step 2',
            heading: 'Take the area selfie',
            body: 'Capture a clear area selfie at the checkpoint. Allow location access when asked so the record can include GPS details.',
        },
        {
            title: 'Step 3',
            heading: 'Complete the checklist',
            body: 'Check the assigned area and answer the checklist before submitting the patrol record.',
        },
        {
            title: 'Incident reports',
            heading: 'Report issues when needed',
            body: 'If you notice damage, safety concerns, or unusual activity, attach an incident report before submitting.',
        },
        {
            title: 'You are ready',
            heading: 'Good luck and stay safe',
            body: 'You can now begin patrol monitoring. Follow each step carefully and submit accurate records.',
        },
    ],

    boot() {
        if (this.autoOpen) {
            this.$nextTick(() => this.openTutorial());
        }
    },

    openTutorial() {
        this.error = '';
        this.currentStep = 0;
        this.open = true;
    },

    currentStepData() {
        return this.steps[this.currentStep] || this.steps[0];
    },

    isLastStep() {
        return this.currentStep >= this.steps.length - 1;
    },

    progressWidth() {
        return `${((this.currentStep + 1) / this.steps.length) * 100}%`;
    },

    previous() {
        if (this.currentStep > 0 && ! this.completing) {
            this.currentStep -= 1;
        }
    },

    next() {
        if (this.isLastStep()) {
            this.complete();
            return;
        }

        this.currentStep += 1;
    },

    async complete() {
        if (this.completing) {
            return;
        }

        this.completing = true;
        this.error = '';

        try {
            if (this.completeUrl) {
                const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

                const response = await fetch(this.completeUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (! response.ok) {
                    throw new Error('Unable to save tutorial progress.');
                }
            }

            this.open = false;
            this.autoOpen = false;
            this.currentStep = 0;
        } catch (error) {
            this.error = 'Could not save tutorial progress. Please tap Done again.';
        } finally {
            this.completing = false;
        }
    },
}));


Alpine.data('patrolScan', (config = {}) => ({
    ...patrolOffline(fetchJsonWithCsrf),
    incident: config.incident || false,
    incidentImageCount: 0,
    incidentImageError: '',
    incidentFormError: '',
    incidentImagePreviews: [],
    incidentEvidence: [],
    incidentEvidenceLoading: false,
    incidentEvidenceBusy: false,
    incidentEvidenceMessage: '',
    incidentEvidenceError: '',
    selectedIncidentEvidenceIds: [],
    imageCompressionBusy: false,
    imageCompressionMessage: '',
    checklistItems: config.checklistItems || [],
    incidentDefaultPriorities: config.incidentDefaultPriorities || {},
    incidentDefaultPriority: config.incidentDefaultPriority || 'normal',
    pendingScan: config.pendingScan || null,
    pendingScanUrl: config.pendingScanUrl,
    cancelScanUrl: config.cancelScanUrl,
    csrfRefreshUrl: config.csrfRefreshUrl || '/csrf-token',
    guardName: config.guardName || '',
    guardEmployeeNo: config.guardEmployeeNo || '',
    patrolLogId: config.patrolLogId || '',
    scanMessage: config.scanMessage || 'Waiting for your ESP32 checkpoint scan.',
    areaSelfieCapture: config.areaSelfieCapture || '',
    areaSelfieCapturedAt: config.areaSelfieCapturedAt || '',
    areaSelfieLatitude: config.areaSelfieLatitude || '',
    areaSelfieLongitude: config.areaSelfieLongitude || '',
    areaSelfieAccuracy: config.areaSelfieAccuracy || '',
    incidentEvidenceUrl: config.incidentEvidenceUrl || '',
    incidentEvidenceStoreUrl: config.incidentEvidenceStoreUrl || '',
    areaSelfieError: '',
    areaSelfieMessage: '',
    areaSelfieLocationBusy: false,
    areaSelfieCameraOpen: false,
    areaSelfieLastPosition: null,
    areaSelfieUnmirrorFrontCamera: true,
    pollingTimer: null,
    cancelScanModalOpen: false,
    cancellingScan: false,
    cancelScanError: '',
    checklistModalOpen: config.openChecklist || false,
    incidentModalOpen: config.openIncident || false,
    cameraOpen: false,
    cameraStream: null,
    cameraError: '',
    cameraOpening: false,
    verificationMessage: '',
    submittingPatrol: false,

    async boot() {
        this.verificationMessage = 'Scan RFID, take the required area selfie, then complete the patrol checklist.';
        this.loadIncidentEvidence();
        await this.initOffline();

        if (this.incidentModalOpen) {
            this.checklistModalOpen = false;
            this.$nextTick(() => this.focusIncidentForm());
        } else if (this.pendingScan && this.areaSelfieComplete()) {
            this.checklistModalOpen = true;
            this.scanMessage = 'Area selfie captured. Complete the checklist.';
            this.$nextTick(() => document.getElementById('doors_checked_normal')?.focus());
        } else if (this.pendingScan) {
            this.scanMessage = 'RFID accepted. Take the required area selfie.';
        } else if (! this.pendingScan) {
            this.startPolling();
        }
    },

    hasAreaSelfieValue(value) {
        return value !== null && value !== undefined && String(value).trim() !== '';
    },

    areaSelfieComplete() {
        return Boolean(this.areaSelfieCapture)
            && this.hasAreaSelfieValue(this.areaSelfieCapturedAt)
            && this.hasAreaSelfieValue(this.areaSelfieLatitude)
            && this.hasAreaSelfieValue(this.areaSelfieLongitude);
    },

    areaSelfieLocationLabel() {
        return this.pendingScan?.checkpoint?.location
            || this.pendingScan?.checkpoint?.name
            || this.pendingScan?.checkpoint?.code
            || this.pendingScan?.checkpoint_code
            || 'Checkpoint area';
    },

    areaSelfieCapturedLabel() {
        if (! this.areaSelfieCapturedAt) {
            return 'Not captured yet';
        }

        const date = new Date(this.areaSelfieCapturedAt);

        if (Number.isNaN(date.getTime())) {
            return this.areaSelfieCapturedAt;
        }

        return this.formatAreaSelfieStampTime(date);
    },

    areaSelfieGpsLabel() {
        if (! this.hasAreaSelfieValue(this.areaSelfieLatitude) || ! this.hasAreaSelfieValue(this.areaSelfieLongitude)) {
            return 'GPS not recorded yet';
        }

        const latitude = Number(this.areaSelfieLatitude);
        const longitude = Number(this.areaSelfieLongitude);
        const accuracy = Number(this.areaSelfieAccuracy);
        const gps = `${latitude.toFixed(6)}, ${longitude.toFixed(6)}`;

        return Number.isFinite(accuracy) && accuracy > 0
            ? `${gps} (+/- ${Math.round(accuracy)}m)`
            : gps;
    },

    areaSelfieStampPreview() {
        return [
            `Name: ${this.pendingScan?.guard?.name || this.guardName || 'Guard'}`,
            `Location: ${this.areaSelfieLocationLabel()}`,
            `Time: ${this.formatAreaSelfieStampTime(new Date())}`,
            'GPS: capturing on photo',
        ].join(' | ');
    },

    formatAreaSelfieStampTime(date) {
        return date.toLocaleString('en-US', {
            month: 'short',
            day: '2-digit',
            year: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true,
        });
    },

    async openAreaSelfieCamera() {
        if (this.cameraOpening || this.submittingPatrol) {
            return;
        }

        if (! this.pendingScan) {
            this.areaSelfieError = 'Scan your RFID card at the checkpoint reader first.';
            return;
        }

        if (! canUseLiveCameraPreview()) {
            this.areaSelfieError = cameraAccessMessage(
                null,
                'Live camera preview needs HTTPS on phones. Open this system through HTTPS and try again.',
            );
            return;
        }

        if (! navigator.mediaDevices || ! navigator.mediaDevices.getUserMedia) {
            this.areaSelfieError = 'Live camera preview is not available in this browser.';
            return;
        }

        this.areaSelfieError = '';
        this.cameraError = '';
        this.cameraOpening = true;
        this.areaSelfieLocationBusy = true;
        this.areaSelfieMessage = 'Allow location access so GPS can be stamped on the photo.';

        try {
            this.areaSelfieLastPosition = await this.getAreaSelfiePosition({
                maximumAge: 30000,
                timeout: 10000,
            });
            this.areaSelfieLocationBusy = false;
            this.areaSelfieCameraOpen = true;
            this.areaSelfieMessage = 'Opening camera...';
            this.stopCamera();
            this.cameraStream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: 'user',
                    width: { ideal: 1280 },
                    height: { ideal: 1280 },
                },
                audio: false,
            });
            this.cameraOpen = true;

            await new Promise((resolve) => this.$nextTick(resolve));
            const video = this.$refs.areaSelfieVideo;

            if (video) {
                video.srcObject = this.cameraStream;
                await video.play().catch(() => null);
            }

            this.areaSelfieMessage = 'Camera ready. Include your face and checkpoint area in the frame.';
        } catch (error) {
            this.cameraError = error?.code
                ? ''
                : cameraAccessMessage(
                    error,
                    'Live camera preview needs HTTPS on phones. Open this system through HTTPS and try again.',
                    'Camera permission was blocked. Allow camera access in the browser settings, then try again.',
                );
            this.areaSelfieError = error?.code ? this.areaSelfieLocationErrorMessage(error) : '';
            this.areaSelfieMessage = '';
            this.areaSelfieCameraOpen = false;
        } finally {
            this.cameraOpening = false;
            this.areaSelfieLocationBusy = false;
        }
    },

    closeAreaSelfieCamera() {
        if (this.cameraOpening || this.areaSelfieLocationBusy) {
            return;
        }

        this.areaSelfieCameraOpen = false;
        this.stopCamera();
    },

    getAreaSelfiePosition(options = {}) {
        return new Promise((resolve, reject) => {
            if (! navigator.geolocation) {
                reject(new Error('GPS location is not available in this browser.'));
                return;
            }

            navigator.geolocation.getCurrentPosition(resolve, reject, {
                enableHighAccuracy: true,
                timeout: 12000,
                maximumAge: 0,
                ...options,
            });
        });
    },

    areaSelfieLocationErrorMessage(error) {
        if (error?.code === 1) {
            return 'Location permission was denied. Tap the lock or site settings icon in your browser, allow Location for this site, then press Take Photo again.';
        }

        if (error?.code === 2) {
            return 'GPS location is unavailable. Turn on phone location services, then press Take Photo again.';
        }

        if (error?.code === 3) {
            return 'GPS took too long to respond. Move where the phone can detect location, then try again.';
        }

        return error?.message || 'GPS is required before capturing the area selfie.';
    },

    async captureAreaSelfie() {
        if (this.areaSelfieLocationBusy || this.submittingPatrol) {
            return;
        }

        const video = this.$refs.areaSelfieVideo;
        const canvas = this.$refs.areaSelfieCanvas;

        if (! video || ! video.videoWidth || ! video.videoHeight || ! canvas) {
            this.cameraError = 'Open the camera before capturing the area selfie.';
            return;
        }

        this.areaSelfieError = '';
        this.cameraError = '';
        this.areaSelfieLocationBusy = true;
        this.areaSelfieMessage = 'Getting GPS before stamping the photo...';

        try {
            const position = await this.getAreaSelfiePosition({
                maximumAge: 15000,
                timeout: 10000,
            }).catch((error) => {
                if (this.areaSelfieLastPosition) {
                    return this.areaSelfieLastPosition;
                }

                throw error;
            });
            this.areaSelfieLastPosition = position;
            const capturedAt = new Date();
            const maxWidth = 1024;
            const scale = Math.min(1, maxWidth / video.videoWidth);
            const width = Math.round(video.videoWidth * scale);
            const height = Math.round(video.videoHeight * scale);
            const context = canvas.getContext('2d');

            if (! context) {
                throw new Error('Camera capture is not available in this browser.');
            }

            canvas.width = width;
            canvas.height = height;

            if (this.areaSelfieUnmirrorFrontCamera) {
                context.translate(width, 0);
                context.scale(-1, 1);
            }

            context.drawImage(video, 0, 0, width, height);
            context.setTransform(1, 0, 0, 1, 0, 0);
            this.drawAreaSelfieStamp(context, width, height, capturedAt, position.coords);

            this.areaSelfieCapture = canvas.toDataURL('image/jpeg', 0.76);
            this.areaSelfieCapturedAt = capturedAt.toISOString();
            this.areaSelfieLatitude = Number(position.coords.latitude).toFixed(7);
            this.areaSelfieLongitude = Number(position.coords.longitude).toFixed(7);
            this.areaSelfieAccuracy = Number.isFinite(Number(position.coords.accuracy))
                ? Number(position.coords.accuracy).toFixed(2)
                : '';
            this.areaSelfieMessage = 'Area selfie captured. Continue to checklist.';
            this.scanMessage = 'Area selfie captured. Complete the checklist.';
            this.areaSelfieCameraOpen = false;
            this.stopCamera();
        } catch (error) {
            this.areaSelfieError = this.areaSelfieLocationErrorMessage(error);
            this.areaSelfieMessage = '';
        } finally {
            this.areaSelfieLocationBusy = false;
        }
    },

    drawAreaSelfieStamp(context, width, height, capturedAt, coords) {
        const fontSize = Math.max(18, Math.round(width * 0.026));
        const padding = Math.round(width * 0.024);
        const lineHeight = Math.round(fontSize * 1.45);
        const lines = [
            `Name: ${this.pendingScan?.guard?.name || this.guardName || 'Guard'}`,
            `Location: ${this.areaSelfieLocationLabel()}`,
            `Time: ${this.formatAreaSelfieStampTime(capturedAt)}`,
            `GPS: ${Number(coords.latitude).toFixed(6)}, ${Number(coords.longitude).toFixed(6)}`,
        ];
        const boxHeight = (lineHeight * lines.length) + (padding * 2);
        const boxTop = Math.max(0, height - boxHeight);

        context.fillStyle = 'rgba(15, 23, 42, 0.78)';
        context.fillRect(0, boxTop, width, boxHeight);
        context.fillStyle = '#ffffff';
        context.font = `600 ${fontSize}px Arial, sans-serif`;
        context.textBaseline = 'top';

        lines.forEach((line, index) => {
            context.fillText(
                this.fitStampText(context, line, width - (padding * 2)),
                padding,
                boxTop + padding + (index * lineHeight),
            );
        });
    },

    fitStampText(context, text, maxWidth) {
        if (context.measureText(text).width <= maxWidth) {
            return text;
        }

        let shortened = text;

        while (shortened.length > 12 && context.measureText(`${shortened}...`).width > maxWidth) {
            shortened = shortened.slice(0, -1);
        }

        return `${shortened}...`;
    },

    clearAreaSelfieFields() {
        this.areaSelfieCapture = '';
        this.areaSelfieCapturedAt = '';
        this.areaSelfieLatitude = '';
        this.areaSelfieLongitude = '';
        this.areaSelfieAccuracy = '';
        this.areaSelfieError = '';
        this.areaSelfieMessage = '';
        this.areaSelfieLastPosition = null;
    },

    clearAreaSelfie() {
        this.clearAreaSelfieFields();
        this.scanMessage = this.pendingScan
            ? 'RFID accepted. Take the required area selfie.'
            : 'Waiting for your ESP32 checkpoint scan.';
        this.areaSelfieCameraOpen = false;
        this.stopCamera();
    },

    startPolling() {
        clearInterval(this.pollingTimer);
        this.fetchPendingScan();
        this.pollingTimer = setInterval(() => this.fetchPendingScan(), 3000);
    },

    async fetchPendingScan() {
        if (this.pendingScan || !this.online || this.polling) {
            return;
        }

        this.polling = true;
        try {
            const response = await fetch(this.pendingScanUrl, {
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(this.signingKey ? { 'X-Patrol-Key': this.signingKey } : {}),
                },
            });

            if (! response.ok) {
                return;
            }

            const data = await response.json();

            if (data.pending && data.patrol_log) {
                if (this.lastSubmittedId === data.patrol_log.id || this.queuedIds.includes(data.patrol_log.id)) return;
                if (data.receipt && !this.ownsReceipt(data.receipt)) return;
                this.receipt = data.receipt;
                this.pendingScan = data.patrol_log;
                this.patrolLogId = data.patrol_log.id;
                this.scanMessage = this.areaSelfieComplete()
                    ? 'Area selfie captured. Complete the checklist.'
                    : 'RFID accepted. Take the required area selfie.';
                clearInterval(this.pollingTimer);

                if (this.areaSelfieComplete()) {
                    this.checklistModalOpen = true;
                    this.$nextTick(() => document.getElementById('doors_checked_normal')?.focus());
                }
            } else if (data.message) {
                this.scanMessage = data.message;
            }
        } catch (error) {
            this.scanMessage = 'Waiting for RFID scan. Check Wi-Fi if this takes too long.';
        } finally {
            this.polling = false;
        }
    },

    continueToChecklist() {
        if (this.submittingPatrol) {
            return;
        }

        if (! this.areaSelfieComplete()) {
            this.areaSelfieError = 'Take the required area selfie with GPS before opening the checklist.';
            return;
        }

        this.areaSelfieError = '';
        this.checklistModalOpen = true;
        this.incidentModalOpen = false;
        this.$nextTick(() => document.getElementById('doors_checked_normal')?.focus());
    },

    openCancelScanModal() {
        if (! this.pendingScan || this.submittingPatrol || this.cancellingScan) {
            return;
        }

        this.cancelScanError = '';
        this.cancelScanModalOpen = true;
    },

    closeCancelScanModal() {
        if (this.cancellingScan) {
            return;
        }

        this.cancelScanModalOpen = false;
        this.cancelScanError = '';
    },

    async cancelPendingScan() {
        if (! this.patrolLogId || this.cancellingScan) {
            return;
        }

        this.cancellingScan = true;
        this.cancelScanError = '';

        try {
            const body = JSON.stringify({ patrol_log_id: this.patrolLogId });
            let response = await fetch(this.cancelScanUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: csrfJsonHeaders(),
                body,
            });

            if (response.status === 419 && await refreshCsrfToken(this.csrfRefreshUrl)) {
                response = await fetch(this.cancelScanUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: csrfJsonHeaders(),
                    body,
                });
            }

            const data = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(data.message || 'The pending scan could not be cancelled.');
            }

            this.resetPatrol(data.message || 'Pending scan cancelled. Scan your RFID again when ready.');
        } catch (error) {
            this.cancelScanError = error?.message || 'The pending scan could not be cancelled.';
        } finally {
            this.cancellingScan = false;
        }
    },

    resetPatrol(message) {
        this.stopCamera();
        this.receipt = null;
        this.saveError = '';
        document.querySelectorAll('input[name^="checklist_statuses["]').forEach(input => { input.checked = false; });
        this.clearAreaSelfieFields();
        this.clearIncidentReport();
        this.pendingScan = null;
        this.patrolLogId = '';
        this.scanMessage = message;
        this.verificationMessage = '';
        this.areaSelfieCameraOpen = false;
        this.checklistModalOpen = false;
        this.incidentModalOpen = false;
        this.cancelScanModalOpen = false;
        this.cancelScanError = '';

        if (this.pollingTimer) {
            clearInterval(this.pollingTimer);
            this.pollingTimer = null;
        }

        this.startPolling();
    },

    validateChecklistCompletion() {
        const missingItems = this.checklistItems
            .filter((item) => ! document.querySelector(`input[name="checklist_statuses[${item.field}]"]:checked`))
            .map((item) => item.label);

        if (missingItems.length > 0) {
            this.verificationMessage = `Please check all patrol checklist items before submitting: ${missingItems.join(', ')}.`;
            return false;
        }

        this.verificationMessage = '';
        return true;
    },

    focusIncidentForm() {
        if (this.$refs.incidentDescription && ! this.$refs.incidentDescription.value.trim()) {
            this.$refs.incidentDescription.focus();
            return;
        }

        this.$refs.incidentCategory?.focus();
    },

    openIncidentModal() {
        if (this.submittingPatrol) {
            return;
        }

        this.incident = true;
        this.incidentModalOpen = true;
        this.checklistModalOpen = false;
        this.$nextTick(() => this.focusIncidentForm());
    },

    closeIncidentModal() {
        if (this.submittingPatrol) {
            return;
        }

        this.incidentModalOpen = false;
        this.checklistModalOpen = true;
        this.$nextTick(() => document.getElementById('doors_checked_normal')?.focus());
    },

    async loadIncidentEvidence() {
        if (! this.incidentEvidenceUrl || this.incidentEvidenceLoading) {
            return;
        }

        this.incidentEvidenceLoading = true;

        try {
            const response = await fetchJsonWithCsrf(this.incidentEvidenceUrl, {
                method: 'GET',
            });
            const payload = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(payload.message || 'Saved incident evidence could not be loaded.');
            }

            this.incidentEvidence = Array.isArray(payload.evidence) ? payload.evidence : [];
        } catch (error) {
            this.incidentEvidenceError = error?.message || 'Saved incident evidence could not be loaded.';
        } finally {
            this.incidentEvidenceLoading = false;
        }
    },

    incidentEvidenceSelected(id) {
        return this.selectedIncidentEvidenceIds.includes(Number(id));
    },

    incidentEvidenceGpsLabel(evidence) {
        const latitude = Number(evidence?.latitude);
        const longitude = Number(evidence?.longitude);
        const accuracy = Number(evidence?.accuracy);

        if (! Number.isFinite(latitude) || ! Number.isFinite(longitude)) {
            return 'GPS unavailable';
        }

        const suffix = Number.isFinite(accuracy) && accuracy > 0
            ? ` (+/- ${Math.round(accuracy)}m)`
            : '';

        return `${latitude.toFixed(6)}, ${longitude.toFixed(6)}${suffix}`;
    },

    toggleIncidentEvidence(id) {
        const evidenceId = Number(id);

        if (! evidenceId) {
            return;
        }

        if (this.incidentEvidenceSelected(evidenceId)) {
            this.selectedIncidentEvidenceIds = this.selectedIncidentEvidenceIds.filter((selectedId) => selectedId !== evidenceId);
            this.incidentImageError = '';
            this.updateIncidentImageCount();
            return;
        }

        const currentPhotoCount = this.incidentFileCount('incidentCameraImages');

        if (currentPhotoCount + this.selectedIncidentEvidenceIds.length >= 3) {
            this.incidentImageError = 'Please attach up to 3 incident photos only.';
            return;
        }

        this.selectedIncidentEvidenceIds = [...this.selectedIncidentEvidenceIds, evidenceId];
        this.incidentImageError = '';
        this.updateIncidentImageCount();
    },

    async saveIncidentEvidence(event) {
        const input = event?.target;
        const file = input?.files?.[0];

        if (! input || ! file) {
            return false;
        }

        input.value = '';

        if (file.type && ! file.type.startsWith('image/')) {
            this.incidentEvidenceError = 'Choose a valid incident evidence photo.';
            return false;
        }

        this.incidentEvidenceBusy = true;
        this.incidentEvidenceMessage = '';
        this.incidentEvidenceError = '';
        const capturedAt = new Date();

        try {
            const position = await this.getAreaSelfiePosition({
                maximumAge: 0,
                timeout: 12000,
            });
            const preparedFile = await stampedIncidentImageFile(file, capturedAt, position.coords, {
                maxSize: 1600,
                quality: 0.8,
            });
            const formData = new FormData();

            formData.append('image', preparedFile, preparedFile.name || file.name || 'incident-evidence.jpg');
            formData.append('captured_at', capturedAt.toISOString());
            formData.append('latitude', Number(position.coords.latitude).toFixed(7));
            formData.append('longitude', Number(position.coords.longitude).toFixed(7));

            if (Number.isFinite(Number(position.coords.accuracy))) {
                formData.append('accuracy', Number(position.coords.accuracy).toFixed(2));
            }

            const response = await fetchJsonWithCsrf(this.incidentEvidenceStoreUrl, {
                method: 'POST',
                body: formData,
            });
            const payload = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(payload.message || 'Incident evidence could not be saved.');
            }

            if (payload.evidence) {
                this.incidentEvidence = [payload.evidence, ...this.incidentEvidence.filter((item) => item.id !== payload.evidence.id)];

                if (this.incident && ! this.incidentEvidenceSelected(payload.evidence.id)) {
                    this.toggleIncidentEvidence(payload.evidence.id);
                }
            }

            this.incidentEvidenceMessage = 'Evidence saved with its capture time and GPS. Attach it from the incident report when ready.';
        } catch (error) {
            this.incidentEvidenceError = error?.code
                ? this.areaSelfieLocationErrorMessage(error)
                : (error?.message || 'Incident evidence could not be saved.');
        } finally {
            this.incidentEvidenceBusy = false;
        }

        return true;
    },

    handleIncidentToggle(event) {
        if (event?.target?.checked) {
            this.openIncidentModal();
            return;
        }

        this.clearIncidentReport();
    },

    clearIncidentReport() {
        this.incident = false;
        this.incidentModalOpen = false;
        this.incidentFormError = '';
        this.incidentImageError = '';
        this.incidentImageCount = 0;
        this.selectedIncidentEvidenceIds = [];
        this.clearIncidentImagePreviews();

        if (this.$refs.incidentCameraImages) {
            this.$refs.incidentCameraImages.value = '';
        }

        if (this.$refs.incidentCameraCapture) {
            this.$refs.incidentCameraCapture.value = '';
        }

        if (this.$refs.incidentDescription) {
            this.$refs.incidentDescription.value = '';
        }

        if (this.$refs.incidentCategory) {
            this.$refs.incidentCategory.selectedIndex = 0;
        }

        if (this.$refs.incidentPriority) {
            this.$refs.incidentPriority.value = this.incidentPriorityForCategory(this.$refs.incidentCategory?.value);
        }
    },

    incidentPriorityForCategory(category) {
        return this.incidentDefaultPriorities[category] || this.incidentDefaultPriority || 'normal';
    },

    syncIncidentPriorityFromCategory() {
        if (! this.$refs.incidentPriority) {
            return;
        }

        this.$refs.incidentPriority.value = this.incidentPriorityForCategory(this.$refs.incidentCategory?.value);
    },

    incidentSummary() {
        if (! this.incident) {
            return 'No incident report will be attached.';
        }

        if (this.incidentImageCount > 0) {
            return `${this.incidentImageCount} image${this.incidentImageCount === 1 ? '' : 's'} selected for the incident report.`;
        }

        return 'Incident details are started. Add the required image before submitting.';
    },

    incidentDetailsComplete() {
        if (! this.incident) {
            this.incidentFormError = '';
            return true;
        }

        const category = this.$refs.incidentCategory?.value || '';
        const description = this.$refs.incidentDescription?.value?.trim() || '';

        if (description.length > 3000) {
            this.incidentFormError = 'Use 3,000 characters or fewer for the incident description.';
            return false;
        }

        if (! category || ! description) {
            this.incidentFormError = 'Complete the incident category and description before submitting.';
            return false;
        }

        this.incidentFormError = '';
        return true;
    },

    incidentFileCount(refName) {
        return this.$refs[refName]?.files?.length || 0;
    },

    incidentFiles() {
        return Array.from(this.$refs.incidentCameraImages?.files || []);
    },

    assignFilesToInput(input, files) {
        if (! input || typeof DataTransfer === 'undefined') {
            return false;
        }

        const transfer = new DataTransfer();

        files.slice(0, 3).forEach((file) => transfer.items.add(file));
        input.files = transfer.files;

        return true;
    },

    async addIncidentCameraImage(event) {
        const input = event?.target;

        if (! input) {
            return false;
        }

        const file = input.files?.[0];

        if (! file) {
            return this.updateIncidentImageCount();
        }

        if (file.type && ! file.type.startsWith('image/')) {
            input.value = '';
            this.incidentImageError = 'Choose a valid incident photo.';
            return false;
        }

        this.imageCompressionBusy = true;
        this.imageCompressionMessage = 'Getting GPS and stamping the incident photo...';

        let preparedFile;

        try {
            const position = await this.getAreaSelfiePosition({
                maximumAge: 0,
                timeout: 12000,
            });
            preparedFile = await stampedIncidentImageFile(file, new Date(), position.coords, {
                maxSize: 1280,
                quality: 0.8,
            });
        } catch (error) {
            input.value = '';
            this.incidentImageError = error?.code
                ? this.areaSelfieLocationErrorMessage(error)
                : (error?.message || 'The incident photo could not be stamped with GPS and time.');
            this.imageCompressionBusy = false;
            this.imageCompressionMessage = '';
            return false;
        } finally {
            this.imageCompressionBusy = false;
            this.imageCompressionMessage = '';
        }

        const cameraInput = this.$refs.incidentCameraImages;
        const currentCameraFiles = Array.from(cameraInput?.files || []);
        const nextCameraFiles = [...currentCameraFiles, preparedFile];
        const total = nextCameraFiles.length + this.selectedIncidentEvidenceIds.length;

        if (total > 3) {
            input.value = '';
            this.incidentImageError = 'Please take up to 3 incident photos only.';
            this.updateIncidentImageCount();
            return false;
        }

        if (! this.assignFilesToInput(cameraInput, nextCameraFiles)) {
            input.value = '';
            this.incidentImageError = 'This browser could not keep multiple camera photos. Please take the photos again.';
            this.updateIncidentImageCount();
            return false;
        }

        input.value = '';
        this.incidentImageError = '';

        return this.updateIncidentImageCount();
    },

    clearIncidentImagePreviews() {
        this.incidentImagePreviews.forEach((preview) => {
            if (preview.url) {
                URL.revokeObjectURL(preview.url);
            }
        });

        this.incidentImagePreviews = [];
    },

    refreshIncidentImagePreviews() {
        this.clearIncidentImagePreviews();

        this.incidentImagePreviews = this.incidentFiles()
            .filter((file) => ! file.type || file.type.startsWith('image/'))
            .slice(0, 3)
            .map((file, index) => ({
                id: `${file.name}-${file.size}-${file.lastModified}-${index}`,
                name: file.name,
                url: URL.createObjectURL(file),
            }));
    },

    updateIncidentImageCount(event = null) {
        let cameraCount = this.incidentFileCount('incidentCameraImages');
        let total = cameraCount + this.selectedIncidentEvidenceIds.length;

        if (total > 3 && event?.target) {
            event.target.value = '';
            cameraCount = this.incidentFileCount('incidentCameraImages');
            total = cameraCount;
            this.incidentImageError = 'Please take up to 3 incident photos only.';
            this.incidentImageCount = total;
            this.refreshIncidentImagePreviews();

            return false;
        }

        this.incidentImageCount = total;
        this.refreshIncidentImagePreviews();
        this.incidentFormError = '';

        if (this.incident && total < 2) {
            this.incidentImageError = `Please attach at least ${2 - total} more incident photo${2 - total === 1 ? '' : 's'} before submitting the incident report.`;

            return false;
        }

        this.incidentImageError = '';

        return true;
    },

    stopCamera() {
        if (this.cameraStream) {
            void setCameraTorch(this.cameraStream, false);
            this.cameraStream.getTracks().forEach((track) => track.stop());
            if (this.$refs.areaSelfieVideo) this.$refs.areaSelfieVideo.srcObject = null;
            this.cameraStream = null;
        }

        this.cameraOpen = false;
    },

    handleSubmit(event) {
        if (this.submittingPatrol) {
            event.preventDefault();
            return;
        }
        if (this.imageCompressionBusy) {
            event.preventDefault();
            this.verificationMessage = 'Please wait while photos are being prepared.';
            return;
        }

        if (! this.patrolLogId || ! this.areaSelfieComplete()) {
            event.preventDefault();
            this.areaSelfieError = this.patrolLogId
                ? 'Take the required area selfie with GPS before submitting.'
                : 'Wait for an RFID scan before submitting.';
            this.checklistModalOpen = false;
            return;
        }

        if (Number(this.areaSelfieAccuracy) > 10000) {
            event.preventDefault();
            this.saveError = 'GPS accuracy is too low. Review the scan and retake the photo.';
            return;
        }

        if (! this.validateChecklistCompletion()) {
            event.preventDefault();
            this.saveError = this.verificationMessage;
            this.checklistModalOpen = true;
            return;
        }

        if (this.incident) {
            const incidentDetailsComplete = this.incidentDetailsComplete();
            const incidentImagesValid = this.updateIncidentImageCount();

            if (! incidentDetailsComplete || ! incidentImagesValid) {
                event.preventDefault();
                this.openIncidentModal();
                return;
            }
        }

        if (this.offlineAvailable || !navigator.onLine) {
            event.preventDefault();
            if (!this.offlineAvailable) {
                this.saveError = 'Offline saving is unavailable on this device. Reconnect and submit again.';
                return;
            }
            void this.savePatrol(event.target);
            return;
        }

        this.submittingPatrol = true;
        this.verificationMessage = 'Submitting patrol record...';
        this.stopCamera();
    },
}));

Alpine.data('guardManagementPage', (config = {}) => ({
    createModalOpen: Boolean(config.createModalOpen),
    editModalOpen: Boolean(config.editModalOpen),
    editGuardId: config.editGuardId ? String(config.editGuardId) : '',
    deleteModalOpen: false,
    deleteGuardAction: '',
    deleteGuardName: '',
    resetPasswordModalOpen: Boolean(config.resetPasswordModalOpen),
    resetPasswordAction: config.resetPasswordAction || '',
    resetPasswordGuardId: config.resetPasswordGuardId ? String(config.resetPasswordGuardId) : '',
    resetPasswordGuardName: config.resetPasswordGuardName || '',
    recordModalOpen: false,
    recordLoading: false,
    recordError: '',
    selectedGuard: null,
    recordStats: {},
    recordPatrols: [],
    recordPatrolPagination: {},
    recordPatrolLoading: false,
    recordIncidents: [],
    recordFaceAttempts: [],
    recordRecordsUrl: '',
    resizeHandler: null,
    rfidEnrollmentLatestUrl: config.rfidEnrollmentLatestUrl || '',
    rfidEnrollmentInputId: '',
    rfidEnrollmentStartedAt: '',
    rfidEnrollmentAfterId: '',
    rfidEnrollmentMessage: '',
    rfidEnrollmentConflictInputId: '',
    rfidEnrollmentConflictMessage: '',
    rfidEnrollmentBusy: false,
    rfidEnrollmentTimer: null,
    rfidEnrollmentTimeoutTimer: null,

    init() {
        this.resizeHandler = () => this.updateBodyScrollLock();
        window.addEventListener('resize', this.resizeHandler);

        this.updateBodyScrollLock();

        if (this.createModalOpen) {
            this.$nextTick(() => this.$refs.createGuardFirstField?.focus());
        }

        if (this.editModalOpen && this.editGuardId) {
            this.$nextTick(() => this.focusEditGuardField());
        }

        if (this.resetPasswordModalOpen) {
            this.$nextTick(() => this.$refs.resetPasswordFirstField?.focus());
        }
    },

    destroy() {
        if (this.resizeHandler) {
            window.removeEventListener('resize', this.resizeHandler);
        }

        this.stopRfidEnrollment();
        document.body.classList.remove('overflow-y-hidden');
    },

    sidePanelOpen() {
        return this.createModalOpen || this.editModalOpen;
    },

    isCompactPanelViewport() {
        return window.matchMedia('(max-width: 1023px)').matches;
    },

    closeSidePanel() {
        this.createModalOpen = false;
        this.editModalOpen = false;
        this.editGuardId = '';
        this.stopRfidEnrollment();
        this.updateBodyScrollLock();
    },

    openCreateGuardModal() {
        this.editModalOpen = false;
        this.editGuardId = '';
        this.deleteModalOpen = false;
        this.resetPasswordModalOpen = false;
        this.recordModalOpen = false;
        this.stopRfidEnrollment();
        this.createModalOpen = true;
        this.updateBodyScrollLock();
        this.$nextTick(() => this.$refs.createGuardFirstField?.focus());
    },

    closeCreateGuardModal() {
        this.createModalOpen = false;
        this.stopRfidEnrollment();
        this.updateBodyScrollLock();
    },

    openEditGuardModal(guardId) {
        this.createModalOpen = false;
        this.recordModalOpen = false;
        this.deleteModalOpen = false;
        this.resetPasswordModalOpen = false;
        this.stopRfidEnrollment();
        this.editGuardId = String(guardId || '');
        this.editModalOpen = Boolean(this.editGuardId);
        this.updateBodyScrollLock();
        this.$nextTick(() => this.focusEditGuardField());
    },

    closeEditGuardModal() {
        this.editModalOpen = false;
        this.editGuardId = '';
        this.stopRfidEnrollment();
        this.updateBodyScrollLock();
    },

    focusEditGuardField() {
        if (! this.editGuardId) {
            return;
        }

        document.querySelector(`[data-edit-guard-first-field="${this.editGuardId}"]`)?.focus();
    },

    openDeleteGuardModal(action, name) {
        this.createModalOpen = false;
        this.editModalOpen = false;
        this.editGuardId = '';
        this.recordModalOpen = false;
        this.resetPasswordModalOpen = false;
        this.stopRfidEnrollment();
        this.deleteGuardAction = action || '';
        this.deleteGuardName = name || 'this guard';
        this.deleteModalOpen = true;
        this.updateBodyScrollLock();
        this.$nextTick(() => this.$refs.deleteGuardCancelButton?.focus());
    },

    closeDeleteGuardModal() {
        this.deleteModalOpen = false;
        this.deleteGuardAction = '';
        this.deleteGuardName = '';
        this.updateBodyScrollLock();
    },

    openResetPasswordModal(action, name, guardId = '') {
        this.createModalOpen = false;
        this.editModalOpen = false;
        this.editGuardId = '';
        this.deleteModalOpen = false;
        this.recordModalOpen = false;
        this.stopRfidEnrollment();
        this.resetPasswordAction = action || '';
        this.resetPasswordGuardName = name || 'this guard';
        this.resetPasswordGuardId = String(guardId || '');
        this.resetPasswordModalOpen = true;
        this.updateBodyScrollLock();
        this.$nextTick(() => this.$refs.resetPasswordFirstField?.focus());
    },

    closeResetPasswordModal() {
        this.resetPasswordModalOpen = false;
        this.resetPasswordAction = '';
        this.resetPasswordGuardName = '';
        this.resetPasswordGuardId = '';
        this.updateBodyScrollLock();
    },

    resetPasswordFormContext() {
        return this.resetPasswordGuardId ? `reset-password-${this.resetPasswordGuardId}` : 'reset-password';
    },

    submitDeleteGuard() {
        if (! this.deleteGuardAction) {
            return;
        }

        this.$refs.deleteGuardForm?.submit();
    },

    async openGuardRecord(url) {
        if (! url) {
            return;
        }

        this.createModalOpen = false;
        this.editModalOpen = false;
        this.editGuardId = '';
        this.deleteModalOpen = false;
        this.resetPasswordModalOpen = false;
        this.recordModalOpen = true;
        this.recordLoading = true;
        this.recordError = '';
        this.recordRecordsUrl = url;
        this.selectedGuard = null;
        this.recordStats = {};
        this.recordPatrols = [];
        this.recordPatrolPagination = {};
        this.recordPatrolLoading = false;
        this.recordIncidents = [];
        this.recordFaceAttempts = [];
        this.stopRfidEnrollment();
        this.updateBodyScrollLock();

        try {
            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const data = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(data.message || 'Guard records could not be loaded.');
            }

            this.selectedGuard = data.guard || null;
            this.recordStats = data.stats || {};
            this.recordPatrols = data.patrol_logs || [];
            this.recordPatrolPagination = data.patrol_pagination || {};
            this.recordIncidents = data.incidents || [];
            this.recordFaceAttempts = data.face_attempts || [];
            this.$nextTick(() => this.$refs.recordCloseButton?.focus());
        } catch (error) {
            this.recordError = error.message || 'Guard records could not be loaded.';
        } finally {
            this.recordLoading = false;
        }
    },

    async loadGuardRecordPatrolPage(page) {
        const targetPage = Number(page || 1);

        if (! this.recordRecordsUrl || this.recordPatrolLoading || ! Number.isFinite(targetPage) || targetPage < 1) {
            return;
        }

        this.recordPatrolLoading = true;
        this.recordError = '';

        try {
            const url = new URL(this.recordRecordsUrl, window.location.origin);
            url.searchParams.set('patrol_page', String(targetPage));

            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const data = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(data.message || 'Patrol scan records could not be loaded.');
            }

            this.selectedGuard = data.guard || this.selectedGuard;
            this.recordStats = data.stats || this.recordStats;
            this.recordPatrols = data.patrol_logs || [];
            this.recordPatrolPagination = data.patrol_pagination || {};
            this.recordIncidents = data.incidents || this.recordIncidents;
        } catch (error) {
            this.recordError = error.message || 'Patrol scan records could not be loaded.';
        } finally {
            this.recordPatrolLoading = false;
        }
    },

    closeGuardRecord() {
        this.recordModalOpen = false;
        this.updateBodyScrollLock();
    },

    async startRfidEnrollment(inputId) {
        if (! this.rfidEnrollmentLatestUrl || ! inputId) {
            this.rfidEnrollmentMessage = 'RFID enrollment is unavailable right now.';
            return;
        }

        this.stopRfidEnrollment();
        this.rfidEnrollmentInputId = inputId;
        this.rfidEnrollmentStartedAt = new Date(Date.now() - 15000).toISOString();
        this.rfidEnrollmentAfterId = '';
        this.clearRfidEnrollmentConflict(inputId);
        this.rfidEnrollmentMessage = 'Preparing enrollment reader...';
        this.rfidEnrollmentBusy = true;

        try {
            const url = new URL(this.rfidEnrollmentLatestUrl, window.location.origin);
            url.searchParams.set('prepare', '1');

            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const data = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(data.message || 'RFID enrollment reader could not be prepared.');
            }

            this.rfidEnrollmentAfterId = Number.isFinite(Number(data.latest_id))
                ? String(Number(data.latest_id))
                : '';
            this.rfidEnrollmentStartedAt = data.server_time || this.rfidEnrollmentStartedAt;
            this.rfidEnrollmentMessage = 'Waiting for card tap on enrollment reader...';

            this.pollRfidEnrollment();
            this.rfidEnrollmentTimer = window.setInterval(() => this.pollRfidEnrollment(), 1200);
            this.rfidEnrollmentTimeoutTimer = window.setTimeout(() => {
                if (this.rfidEnrollmentBusy && this.rfidEnrollmentInputId === inputId) {
                    this.rfidEnrollmentBusy = false;
                    this.clearRfidEnrollmentTimers();
                    this.rfidEnrollmentMessage = 'No card captured. Tap Scan Card to try again.';
                }
            }, 45000);
        } catch {
            this.rfidEnrollmentBusy = false;
            this.clearRfidEnrollmentTimers();
            this.rfidEnrollmentMessage = 'Could not check the enrollment reader right now.';
        }
    },

    async pollRfidEnrollment() {
        if (! this.rfidEnrollmentBusy || ! this.rfidEnrollmentInputId) {
            return;
        }

        try {
            const url = new URL(this.rfidEnrollmentLatestUrl, window.location.origin);
            if (this.rfidEnrollmentAfterId !== '') {
                url.searchParams.set('after_id', this.rfidEnrollmentAfterId);
            } else {
                url.searchParams.set('since', this.rfidEnrollmentStartedAt);
            }

            const response = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            const data = await response.json().catch(() => ({}));

            if (! response.ok) {
                throw new Error(data.message || 'RFID enrollment scan could not be checked.');
            }

            if (data.rfid_uid) {
                this.applyRfidEnrollmentUid(data.rfid_uid, data.device_uid, data.assigned_guard || null);
            }
        } catch {
            this.rfidEnrollmentBusy = false;
            this.clearRfidEnrollmentTimers();
            this.rfidEnrollmentMessage = 'Could not check the enrollment reader right now.';
        }
    },

    applyRfidEnrollmentUid(rfidUid, deviceUid = null, assignedGuard = null) {
        const input = document.getElementById(this.rfidEnrollmentInputId);
        const assignedGuardId = assignedGuard?.id ? String(assignedGuard.id) : '';
        const currentGuardId = input?.dataset.currentGuardId ? String(input.dataset.currentGuardId) : '';
        const hasAssignedGuardConflict = assignedGuardId && assignedGuardId !== currentGuardId;

        if (input) {
            input.value = rfidUid;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
            input.focus();
        }

        this.rfidEnrollmentBusy = false;
        this.clearRfidEnrollmentTimers();

        if (hasAssignedGuardConflict) {
            const guardLabel = [assignedGuard.name, assignedGuard.employee_no ? `(${assignedGuard.employee_no})` : '']
                .filter(Boolean)
                .join(' ');

            this.rfidEnrollmentConflictInputId = this.rfidEnrollmentInputId;
            this.rfidEnrollmentConflictMessage = `This RFID card is already assigned to ${guardLabel}. Please use another card or update that guard profile.`;
        } else {
            this.clearRfidEnrollmentConflict(this.rfidEnrollmentInputId);
        }

        this.rfidEnrollmentMessage = deviceUid
            ? `Captured ${rfidUid} from ${deviceUid}.`
            : `Captured ${rfidUid}.`;
    },

    stopRfidEnrollment() {
        this.clearRfidEnrollmentTimers();
        this.rfidEnrollmentBusy = false;
        this.rfidEnrollmentInputId = '';
        this.rfidEnrollmentStartedAt = '';
        this.rfidEnrollmentAfterId = '';
        this.rfidEnrollmentMessage = '';
        this.clearRfidEnrollmentConflict();
    },

    clearRfidEnrollmentTimers() {
        if (this.rfidEnrollmentTimer) {
            window.clearInterval(this.rfidEnrollmentTimer);
            this.rfidEnrollmentTimer = null;
        }

        if (this.rfidEnrollmentTimeoutTimer) {
            window.clearTimeout(this.rfidEnrollmentTimeoutTimer);
            this.rfidEnrollmentTimeoutTimer = null;
        }
    },

    isRfidEnrollmentActive(inputId) {
        return this.rfidEnrollmentBusy && this.rfidEnrollmentInputId === inputId;
    },

    rfidEnrollmentStatus(inputId) {
        return this.rfidEnrollmentInputId === inputId ? this.rfidEnrollmentMessage : '';
    },

    clearRfidEnrollmentConflict(inputId = null) {
        if (inputId && this.rfidEnrollmentConflictInputId && this.rfidEnrollmentConflictInputId !== inputId) {
            return;
        }

        this.rfidEnrollmentConflictInputId = '';
        this.rfidEnrollmentConflictMessage = '';
    },

    rfidEnrollmentConflict(inputId) {
        return this.rfidEnrollmentConflictInputId === inputId ? this.rfidEnrollmentConflictMessage : '';
    },

    hasRfidEnrollmentConflictFor(inputId) {
        return this.rfidEnrollmentConflictInputId === inputId && Boolean(this.rfidEnrollmentConflictMessage);
    },

    updateBodyScrollLock() {
        document.body.classList.toggle(
            'overflow-y-hidden',
            this.recordModalOpen
                || this.deleteModalOpen
                || this.resetPasswordModalOpen
                || (this.isCompactPanelViewport() && this.sidePanelOpen()),
        );
    },

    guardRecordSubtitle() {
        if (! this.selectedGuard) {
            return '';
        }

        return [
            this.selectedGuard.employee_no || 'No employee number',
            this.selectedGuard.rfid_uid || 'No RFID UID',
        ].join(' / ');
    },

    recordPatrolShowingLabel() {
        const pagination = this.recordPatrolPagination || {};
        const total = Number(pagination.total || 0);

        if (! total) {
            return 'No patrol scans to display';
        }

        return `Showing ${pagination.from || 1} to ${pagination.to || total} of ${total} patrol scans`;
    },

    badgeClass(value) {
        const status = String(value || '').toLowerCase();

        if (['active', 'valid', 'verified', 'completed', 'resolved'].includes(status)) {
            return 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/35 dark:text-emerald-200 dark:ring-emerald-400/45';
        }

        if (['pending', 'pending_face', 'pending_selfie', 'pending_checklist', 'open', 'in_progress'].includes(status)) {
            return 'bg-blue-50 text-blue-700 ring-blue-200 dark:bg-blue-950/35 dark:text-blue-200 dark:ring-blue-400/45';
        }

        if (['suspicious', 'profile_incomplete', 'medium', 'high'].includes(status)) {
            return 'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/35 dark:text-amber-200 dark:ring-amber-400/45';
        }

        if (['failed', 'invalid', 'critical'].includes(status)) {
            return 'bg-red-50 text-red-700 ring-red-200 dark:bg-red-950/35 dark:text-red-200 dark:ring-red-400/45';
        }

        return 'bg-slate-50 text-slate-600 ring-slate-200 dark:bg-slate-950/50 dark:text-slate-200 dark:ring-slate-500/60';
    },
}));

Alpine.data('checkpointManagementPage', (config = {}) => ({
    createModalOpen: Boolean(config.createModalOpen),
    editModalOpen: Boolean(config.editModalOpen),
    editCheckpointId: config.editCheckpointId ? String(config.editCheckpointId) : '',
    deleteModalOpen: false,
    deleteCheckpointAction: '',
    deleteCheckpointName: '',
    resizeHandler: null,

    init() {
        this.resizeHandler = () => this.updateBodyScrollLock();
        window.addEventListener('resize', this.resizeHandler);

        this.updateBodyScrollLock();

        if (this.createModalOpen) {
            this.$nextTick(() => this.$refs.createCheckpointFirstField?.focus());
        }

        if (this.editModalOpen && this.editCheckpointId) {
            this.$nextTick(() => this.focusEditCheckpointField());
        }
    },

    destroy() {
        if (this.resizeHandler) {
            window.removeEventListener('resize', this.resizeHandler);
        }

        document.body.classList.remove('overflow-y-hidden');
    },

    sidePanelOpen() {
        return this.createModalOpen || this.editModalOpen;
    },

    isCompactPanelViewport() {
        return window.matchMedia('(max-width: 1023px)').matches;
    },

    openCreateCheckpointModal() {
        this.editModalOpen = false;
        this.editCheckpointId = '';
        this.deleteModalOpen = false;
        this.createModalOpen = true;
        this.updateBodyScrollLock();
        this.$nextTick(() => this.$refs.createCheckpointFirstField?.focus());
    },

    closeCreateCheckpointModal() {
        this.createModalOpen = false;
        this.updateBodyScrollLock();
    },

    openEditCheckpointModal(checkpointId) {
        this.createModalOpen = false;
        this.deleteModalOpen = false;
        this.editCheckpointId = String(checkpointId || '');
        this.editModalOpen = Boolean(this.editCheckpointId);
        this.updateBodyScrollLock();
        this.$nextTick(() => this.focusEditCheckpointField());
    },

    closeEditCheckpointModal() {
        this.editModalOpen = false;
        this.editCheckpointId = '';
        this.updateBodyScrollLock();
    },

    focusEditCheckpointField() {
        if (! this.editCheckpointId) {
            return;
        }

        document.querySelector(`[data-edit-checkpoint-first-field="${this.editCheckpointId}"]`)?.focus();
    },

    openDeleteCheckpointModal(action, name) {
        this.createModalOpen = false;
        this.editModalOpen = false;
        this.editCheckpointId = '';
        this.deleteCheckpointAction = action || '';
        this.deleteCheckpointName = name || 'this checkpoint';
        this.deleteModalOpen = true;
        this.updateBodyScrollLock();
        this.$nextTick(() => this.$refs.deleteCheckpointCancelButton?.focus());
    },

    closeDeleteCheckpointModal() {
        this.deleteModalOpen = false;
        this.deleteCheckpointAction = '';
        this.deleteCheckpointName = '';
        this.updateBodyScrollLock();
    },

    updateBodyScrollLock() {
        document.body.classList.toggle(
            'overflow-y-hidden',
            this.deleteModalOpen || (this.isCompactPanelViewport() && this.sidePanelOpen()),
        );
    },
}));

Alpine.data('dashboardCharts', (analytics) => ({
    charts: [],

    render() {
        this.destroy();

        this.$nextTick(() => {
            this.createPatrolTrendChart();
            this.createIncidentPriorityChart();
            this.createCheckpointActivityChart();
            this.createPatrolCoverageChart();
        });
    },

    destroy() {
        this.charts.forEach((chart) => chart.destroy());
        this.charts = [];
    },

    chartTextColor() {
        return document.documentElement.classList.contains('dark') ? '#cbd5e1' : '#475569';
    },

    gridColor() {
        return document.documentElement.classList.contains('dark') ? '#1e293b' : '#dbeafe';
    },

    isCompactChart() {
        return window.matchMedia('(max-width: 640px)').matches;
    },

    baseOptions({ legend = false } = {}) {
        const compact = this.isCompactChart();

        return {
            responsive: true,
            maintainAspectRatio: false,
            resizeDelay: 100,
            animation: false,
            layout: {
                padding: compact ? 0 : 4,
            },
            plugins: {
                legend: {
                    display: legend,
                    position: compact ? 'bottom' : 'top',
                    labels: {
                        color: this.chartTextColor(),
                        boxWidth: compact ? 10 : 12,
                        boxHeight: compact ? 10 : 12,
                        padding: compact ? 10 : 12,
                        usePointStyle: true,
                        font: {
                            family: 'Poppins',
                            size: compact ? 10 : 12,
                        },
                    },
                },
                tooltip: {
                    backgroundColor: '#0f172a',
                    padding: 12,
                    titleFont: {
                        family: 'Poppins',
                    },
                    bodyFont: {
                        family: 'Poppins',
                    },
                },
            },
        };
    },

    axisOptions() {
        const compact = this.isCompactChart();

        return {
            x: {
                grid: {
                    color: this.gridColor(),
                },
                ticks: {
                    autoSkip: true,
                    color: this.chartTextColor(),
                    maxRotation: 0,
                    maxTicksLimit: compact ? 4 : 8,
                    font: {
                        family: 'Poppins',
                        size: compact ? 10 : 12,
                    },
                },
            },
            y: {
                beginAtZero: true,
                precision: 0,
                grid: {
                    color: this.gridColor(),
                },
                ticks: {
                    color: this.chartTextColor(),
                    maxTicksLimit: compact ? 5 : 8,
                    stepSize: 1,
                    font: {
                        family: 'Poppins',
                        size: compact ? 10 : 12,
                    },
                },
            },
        };
    },

    createPatrolTrendChart() {
        if (! this.$refs.patrolTrendChart) {
            return;
        }

        this.charts.push(new Chart(this.$refs.patrolTrendChart, {
            type: 'line',
            data: {
                labels: analytics.patrolTrend.labels,
                datasets: [{
                    label: 'Patrol scans',
                    data: analytics.patrolTrend.data,
                    borderColor: '#1d4ed8',
                    backgroundColor: 'rgba(37, 99, 235, 0.12)',
                    pointBackgroundColor: '#1d4ed8',
                    pointBorderColor: '#ffffff',
                    pointRadius: 4,
                    tension: 0.35,
                    fill: true,
                }],
            },
            options: {
                ...this.baseOptions(),
                scales: this.axisOptions(),
            },
        }));
    },

    createIncidentPriorityChart() {
        if (! this.$refs.incidentPriorityChart) {
            return;
        }

        this.charts.push(new Chart(this.$refs.incidentPriorityChart, {
            type: 'bar',
            data: {
                labels: analytics.incidentPriority.labels,
                datasets: [{
                    label: 'Incidents',
                    data: analytics.incidentPriority.data,
                    backgroundColor: ['#60a5fa', '#2563eb', '#f59e0b', '#dc2626'],
                    borderRadius: 6,
                }],
            },
            options: {
                ...this.baseOptions(),
                scales: this.axisOptions(),
            },
        }));
    },

    createCheckpointActivityChart() {
        if (! this.$refs.checkpointActivityChart) {
            return;
        }

        this.charts.push(new Chart(this.$refs.checkpointActivityChart, {
            type: 'bar',
            data: {
                labels: analytics.checkpointActivity.labels,
                datasets: [{
                    label: 'Valid patrols',
                    data: analytics.checkpointActivity.data,
                    backgroundColor: '#2563eb',
                    borderRadius: 6,
                }],
            },
            options: {
                ...this.baseOptions(),
                indexAxis: 'y',
                scales: this.axisOptions(),
            },
        }));
    },

    createPatrolCoverageChart() {
        if (! this.$refs.patrolCoverageChart) {
            return;
        }

        const options = this.baseOptions({ legend: true });
        options.plugins.legend.position = this.isCompactChart() ? 'bottom' : 'right';

        const centerTextColor = this.chartTextColor();
        const patrolCoverageCenterText = {
            id: 'patrolCoverageCenterText',
            afterDraw(chart) {
                const chartData = analytics.patrolCoverage.data || [];
                const scanned = Number(chartData[0] || 0);
                const total = chartData.reduce((sum, value) => sum + Number(value || 0), 0);
                const center = chart.getDatasetMeta(0).data?.[0];

                if (! center || total === 0) {
                    return;
                }

                const { ctx } = chart;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = centerTextColor;
                ctx.font = '600 24px Poppins, sans-serif';
                ctx.fillText(`${scanned}/${total}`, center.x, center.y - 7);
                ctx.fillStyle = centerTextColor;
                ctx.font = '500 11px Poppins, sans-serif';
                ctx.fillText('visited', center.x, center.y + 14);
                ctx.restore();
            },
        };

        this.charts.push(new Chart(this.$refs.patrolCoverageChart, {
            type: 'doughnut',
            data: {
                labels: analytics.patrolCoverage.labels,
                datasets: [{
                    data: analytics.patrolCoverage.data,
                    backgroundColor: ['#2563eb', '#cbd5e1'],
                    borderColor: document.documentElement.classList.contains('dark') ? '#020617' : '#ffffff',
                    borderWidth: 3,
                }],
            },
            options: {
                ...options,
                cutout: '62%',
            },
            plugins: [patrolCoverageCenterText],
        }));
    },
}));

Alpine.data('webPushManager', (config = {}) => ({
    supported: false,
    enabled: false,
    busy: false,
    message: 'Enable browser alerts for new patrols and incident reports.',

    async init() {
        this.supported = Boolean(config.publicKey) && canUseWebPush();

        if (! this.supported) {
            this.message = 'Push notifications need HTTPS and a supported browser.';

            return;
        }

        if (Notification.permission === 'denied') {
            this.message = 'Push notifications are blocked in this browser.';

            return;
        }

        const registration = await registerServiceWorker();
        const subscription = await registration?.pushManager?.getSubscription();

        this.enabled = Boolean(subscription && subscriptionUsesPublicKey(subscription, config.publicKey));
        this.message = subscription && ! this.enabled
            ? 'Refresh push notifications for this browser.'
            : this.enabled
                ? 'Push notifications are enabled on this browser.'
                : 'Enable browser alerts for new patrols and incident reports.';
    },

    buttonLabel() {
        if (this.busy) {
            return 'Saving...';
        }

        if (! this.supported) {
            return 'Unavailable';
        }

        return this.enabled ? 'Enabled' : 'Enable Push';
    },

    async enable() {
        if (! this.supported || this.busy || this.enabled) {
            return;
        }

        this.busy = true;
        this.message = 'Waiting for browser permission...';

        try {
            const permission = Notification.permission === 'granted'
                ? 'granted'
                : await Notification.requestPermission();

            if (permission !== 'granted') {
                this.message = 'Push notifications were not allowed.';

                return;
            }

            const registration = await registerServiceWorker();

            if (! registration?.pushManager) {
                throw new Error('Push manager is not available.');
            }

            let subscription = await registration.pushManager.getSubscription();

            if (subscription && ! subscriptionUsesPublicKey(subscription, config.publicKey)) {
                await this.deleteStoredSubscription(subscription);
                await subscription.unsubscribe();
                subscription = null;
            }

            if (! subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: base64UrlToUint8Array(config.publicKey),
                });
            }

            await this.saveSubscription(subscription);

            this.enabled = true;
            this.message = 'Push notifications are enabled on this browser.';
        } catch (error) {
            this.message = 'Push notifications could not be enabled.';
        } finally {
            this.busy = false;
        }
    },

    async saveSubscription(subscription) {
        const payload = subscription.toJSON();
        payload.contentEncoding = 'aes128gcm';

        const response = await fetchJsonWithCsrf(config.subscribeUrl, {
            method: 'POST',
            body: JSON.stringify(payload),
        });

        if (! response.ok) {
            throw new Error('Push subscription could not be saved.');
        }
    },

    async deleteStoredSubscription(subscription) {
        if (! config.unsubscribeUrl || ! subscription?.endpoint) {
            return;
        }

        await fetchJsonWithCsrf(config.unsubscribeUrl, {
            method: 'DELETE',
            body: JSON.stringify({ endpoint: subscription.endpoint }),
        }).catch(() => null);
    },
}));

registerSos(Alpine, fetchJsonWithCsrf);
Alpine.start();
