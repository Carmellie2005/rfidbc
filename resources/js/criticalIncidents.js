export default function registerCriticalIncidents(Alpine, fetchJsonWithCsrf) {
    Alpine.data('criticalIncidents', (url, userId, revision) => {
        const Audio = window.AudioContext || window.webkitAudioContext;
        const preference = 'incident-alarm-muted-' + userId;
        let audio;
        let lastSound = 0;
        let timer;
        let currentPoll;

        return {
            incident: null,
            count: 0,
            loading: false,
            stale: false,
            acknowledging: false,
            notice: '',
            soundOn: false,
            muted: false,
            soundUnavailable: !Audio,

            init() {
                try { this.muted = localStorage.getItem(preference) === '1'; } catch {}
                void this.refresh();
                timer = setInterval(() => this.refresh(), 10000);
            },

            destroy() {
                clearInterval(timer);
                currentPoll?.abort();
                audio?.close();
            },

            // Browsers may require a gesture before the first audible alert.
            async enableSound(test = false) {
                if (!Audio || this.soundOn || (this.muted && !test)) return;
                try {
                    audio ??= new Audio();
                    audio.onstatechange = () => { this.soundOn = !this.muted && audio?.state === 'running'; };
                    this.muted = false;
                    try { localStorage.removeItem(preference); } catch {}
                    await audio.resume();
                    this.soundOn = audio.state === 'running';
                    if (this.soundOn && (this.incident || test)) this.ring();
                } catch {
                    this.soundUnavailable = true;
                }
            },

            toggleSound() {
                if (!this.soundOn) return this.enableSound(true);
                this.muted = true;
                this.soundOn = false;
                try { localStorage.setItem(preference, '1'); } catch {}
                audio.onstatechange = null;
                void audio.close();
                audio = null;
            },

            ring() {
                if (!this.soundOn || !audio || document.hidden) return;
                lastSound = Date.now();
                [740, 988, 740].forEach((frequency, i) => {
                    const start = audio.currentTime + i * 0.3;
                    const tone = audio.createOscillator();
                    const gain = audio.createGain();
                    tone.frequency.value = frequency;
                    gain.gain.setValueAtTime(0, start);
                    gain.gain.linearRampToValueAtTime(0.15, start + 0.02);
                    gain.gain.linearRampToValueAtTime(0, start + 0.24);
                    tone.connect(gain).connect(audio.destination);
                    tone.start(start);
                    tone.stop(start + 0.25);
                });
            },

            async refresh() {
                if (document.hidden || this.loading || this.acknowledging) return;
                this.loading = true;
                const controller = new AbortController();
                currentPoll = controller;
                const timeout = setTimeout(() => controller.abort(), 9000);
                try {
                    const response = await fetch(url + '?revision=' + encodeURIComponent(revision), {
                        cache: 'no-store', headers: { Accept: 'application/json' }, signal: controller.signal,
                    });
                    if (!response.ok) throw new Error();
                    const { count, incident, updates } = await response.json();
                    if (this.acknowledging || controller.signal.aborted) return;
                    const changed = this.incident?.id !== incident?.id;
                    this.incident = incident;
                    this.count = count;
                    this.stale = false;
                    if (changed) this.notice = '';
                    if (incident && (changed || Date.now() - lastSound >= 30000)) this.ring();
                    if (updates) {
                        // Only these two escaped Blade fragments are refreshed, preserving sound and page state.
                        for (const panel of document.querySelectorAll('[data-incident-panel]')) {
                            panel.innerHTML = updates[panel.dataset.incidentPanel];
                        }
                        window.dispatchEvent(new CustomEvent('incident-updates', { detail: updates }));
                        revision = updates.revision;
                    }
                } catch {
                    if (!this.acknowledging) this.stale = true;
                } finally {
                    clearTimeout(timeout);
                    this.loading = false;
                    currentPoll = null;
                }
            },

            async acknowledge() {
                if (!this.incident || this.acknowledging) return;
                this.acknowledging = true;
                currentPoll?.abort();
                const current = this.incident;
                try {
                    const response = await fetchJsonWithCsrf(current.acknowledge, { method: 'PATCH' });
                    if (!response.ok || response.redirected) throw new Error();
                    await response.json();
                    this.incident = null;
                    this.notice = 'Incident #' + current.id + ' is under review.';
                } catch {
                    this.notice = 'Could not confirm acknowledgment. Check your connection and try again.';
                } finally {
                    this.acknowledging = false;
                    void this.refresh();
                }
            },
        };
    });
}
