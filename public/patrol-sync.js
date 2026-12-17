// Shared by the guard page and the service worker. Only submitted patrols enter this queue.
self.PatrolSync = (() => {
    const tag = 'patrol-sync-v1/';
    const encoder = new TextEncoder();
    const algorithm = 'RSASSA-PKCS1-v1_5';
    const ownerOf = ({ user_id, guard_id }) => user_id + '/' + guard_id;
    const base64 = bytes => btoa(String.fromCharCode(...new Uint8Array(bytes)));
    const digest = async bytes => Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256', bytes)))
        .map(byte => byte.toString(16).padStart(2, '0')).join('');
    let database;

    function open() {
        if (!database) {
            database = new Promise((resolve, reject) => {
                const request = indexedDB.open('slsubc-patrol', 1);
                request.onupgradeneeded = () => {
                    request.result.createObjectStore('keys');
                    request.result.createObjectStore('pending');
                };
                request.onsuccess = () => resolve(request.result);
                request.onerror = () => reject(request.error);
            });
        }
        return database;
    }

    // Resolve writes only after commit, including quota checks.
    async function transaction(store, mode, operation) {
        const db = await open();
        return new Promise((resolve, reject) => {
            const tx = db.transaction(store, mode);
            const request = operation(tx.objectStore(store));
            tx.oncomplete = () => resolve(request.result);
            tx.onabort = () => reject(tx.error);
        });
    }

    const read = (store, key) => transaction(store, 'readonly', s => s.get(key));
    const remove = key => transaction('pending', 'readwrite', s => s.delete(key));

    async function pending(owner) {
        const prefix = owner + '/';
        const keys = await transaction('pending', 'readonly', s =>
            s.getAllKeys(IDBKeyRange.bound(prefix, prefix + '\uffff')));
        return keys.map(key => Number(key.slice(prefix.length))).sort((a, b) => a - b);
    }

    async function keysFor(owner) {
        const existing = await read('keys', owner);
        if (existing) return existing;

        const pair = await crypto.subtle.generateKey({
            name: algorithm, hash: 'SHA-256', modulusLength: 2048, publicExponent: new Uint8Array([1, 0, 1]),
        }, false, ['sign', 'verify']);
        const keys = {
            publicKey: base64(await crypto.subtle.exportKey('spki', pair.publicKey)),
            privateKey: pair.privateKey,
            encryption: await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']),
        };

        try {
            await transaction('keys', 'readwrite', s => s.add(keys, owner));
        } catch (error) {
            // Another tab may have finished provisioning this account first.
            if (error.name !== 'ConstraintError') throw error;
        }
        return read('keys', owner);
    }

    async function encrypt(key, bytes) {
        const iv = crypto.getRandomValues(new Uint8Array(12));
        const data = await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, key, bytes);
        return { iv, data };
    }

    function decrypt(key, { iv, data }) {
        return crypto.subtle.decrypt({ name: 'AES-GCM', iv }, key, data);
    }

    async function enqueue(owner, receipt, form) {
        const { scan, ticket } = receipt;
        const values = new FormData(form);
        if (ownerOf(scan) !== owner || Number(values.get('patrol_log_id')) !== scan.id) {
            throw new Error('The checkpoint changed. Reopen the scan.');
        }
        const keys = await read('keys', owner);
        const fields = { checklist_statuses: {} };
        const photos = [];
        const images = [];

        for (const [name, value] of values) {
            const item = name.match(/^checklist_statuses\[(\w+)\]$/);
            const capture = name.match(/^incident_photo_captures\[([0-2])\]\[(captured_at|latitude|longitude)\]$/);
            if (capture) {
                fields.incident_photo_captures ??= {};
                const entry = fields.incident_photo_captures[capture[1]] ??= {};
                entry[capture[2]] = value;
            } else if (item) {
                fields.checklist_statuses[item[1]] = value;
            } else if (name === 'incident_camera_images[]' && value.size) {
                const bytes = await value.arrayBuffer();
                photos.push({ name: value.name, sha256: await digest(bytes) });
                images.push(await encrypt(keys.encryption, bytes));
            } else if (name === 'incident_evidence_ids[]') {
                (fields.incident_evidence_ids ??= []).push(value);
            } else if (typeof value === 'string' && /^(area_selfie_|incident_|has_incident$)/.test(name)) {
                fields[name] = value.trim() || null;
            }
        }

        const payload = encoder.encode(JSON.stringify({ scan, ticket, saved_at: new Date().toISOString(), fields, photos }));
        const signature = base64(await crypto.subtle.sign(algorithm, keys.privateKey, payload));
        const sealed = await encrypt(keys.encryption, payload);
        await transaction('pending', 'readwrite', s =>
            s.add({ sealed, signature, images }, owner + '/' + scan.id));
    }

    async function unpack(owner, id, record) {
        const { encryption } = await read('keys', owner);
        const bytes = await decrypt(encryption, record.sealed);
        const payload = new TextDecoder().decode(bytes);
        const { scan, photos } = JSON.parse(payload);
        if (ownerOf(scan) !== owner || scan.id !== id) throw new Error('Checkpoint mismatch');

        const body = new FormData();
        body.set('payload', payload);
        body.set('signature', record.signature);
        for (const [index, image] of record.images.entries()) {
            body.append('photos[]', new Blob([await decrypt(encryption, image)]), photos[index].name);
        }
        return { body, hash: await digest(bytes) };
    }

    async function send(path, options = {}) {
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 45000);
        try {
            const response = await fetch('/patrol/offline/' + path, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error', signal: controller.signal,
                ...options, headers: { Accept: 'application/json', ...options.headers },
            });
            if (response.status >= 500 || response.status === 429) throw new Error('Retry later');
            return { status: response.status, data: await response.json() };
        } finally {
            clearTimeout(timeout);
        }
    }

    // Keep a rejected record for review. Only an explicit retry should send it again.
    function pause(key) {
        return transaction('pending', 'readwrite', store => {
            const request = store.get(key);
            request.onsuccess = () => {
                if (request.result) store.put({ ...request.result, paused: true }, key);
            };
            return request;
        });
    }

    async function upload(owner, manual) {
        const ids = await pending(owner);
        if (!ids.length) return {};
        const session = await send('session');
        const signIn = { message: 'Sign in again with the same guard account to sync saved patrols.' };
        if (session.status !== 200 || ownerOf(session.data) !== owner || !session.data.token) return signIn;

        let rejected = {};
        for (const id of ids) {
            const key = owner + '/' + id;
            const record = await read('pending', key);
            if (!record) continue;
            if (record.paused && !manual) {
                rejected = { id, message: 'Sync paused. Try Sync Now or contact your supervisor.' };
                continue;
            }
            let packet;
            try {
                packet = await unpack(owner, id, record);
            } catch {
                await pause(key);
                rejected = { id, message: 'This device could not read the saved patrol. Contact your supervisor.' };
                continue;
            }
            const { status, data } = await send('sync', {
                method: 'POST', headers: { 'X-CSRF-TOKEN': session.data.token }, body: packet.body,
            });
            if (status === 401 || status === 419) return signIn;
            if (status >= 400) {
                await pause(key);
                rejected = { id, message: data.message || 'Server rejected this patrol. Contact your supervisor.' };
                continue;
            }
            if (data.patrol_log_id !== id || data.digest !== packet.hash) throw new Error('Missing upload receipt');
            await remove(key);
        }
        return rejected;
    }

    async function flush(owner, manual = false) {
        try {
            return await (navigator.locks
                ? navigator.locks.request(tag + owner, () => upload(owner, manual))
                : upload(owner, manual));
        } catch {
            return { retry: true, message: 'Waiting for a server connection. Saved patrols will retry automatically.' };
        }
    }

    async function schedule(owner) {
        try {
            const registration = await navigator.serviceWorker?.ready;
            await registration?.sync?.register(tag + owner);
        } catch {
            // Page load, online, focus and manual retry also work without Background Sync.
        }
    }

    return { tag, ownerOf, pending, keysFor, enqueue, flush, schedule };
})();
