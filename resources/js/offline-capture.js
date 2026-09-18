import { captureQueue } from './capture-queue';

const uuid = () => (crypto.randomUUID ? crypto.randomUUID() : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0;
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
}));

// "YYYY-MM-DDTHH:mm" wall-clock time in the port's time zone, whatever the device's zone is.
function localNow(timeZone) {
    const parts = Object.fromEntries(new Intl.DateTimeFormat('en-CA', {
        timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
    }).formatToParts(new Date()).map((p) => [p.type, p.value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
}

export function offlineCapture(config) {
    const emptyLoad = () => ({ vessel: '', vehicle: '', carrier: '', driver: '', gross: '', tare: '', net: '', unit: '', ticket_number: '', seals: '', measured_at: '' });
    const emptyArrival = () => ({ leg: '', gross: '', tare: '', net: '', unit: '', ticket_number: '', measured_at: '' });

    return {
        online: navigator.onLine,
        syncing: false,
        authProblem: false,
        boot: null,
        items: [],
        load: emptyLoad(),
        arrival: emptyArrival(),
        notice: '',

        async init() {
            window.addEventListener('online', () => { this.online = true; this.sync(); });
            window.addEventListener('offline', () => { this.online = false; });
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('/sw.js').catch(() => {});
            }
            await this.refreshBootstrap();
            await this.reload();
            this.resetForms();
            setInterval(() => this.sync(), 20000);
            this.sync();
        },

        get pending() { return this.items.filter((i) => i.status === 'pending').length; },
        get failed() { return this.items.filter((i) => i.status === 'failed'); },
        get synced() { return this.items.filter((i) => i.status === 'synced').length; },

        // Trucks that can receive an arrival: in transit on the server plus loads captured on this device.
        get openLegs() {
            const arrived = new Set(this.items.filter((i) => i.kind === 'arrival').map((i) => i.payload.leg || i.payload.leg_client_uuid));
            const server = (this.boot?.in_transit || []).map((l) => ({ key: l.id, clientUuid: l.client_uuid, label: `${l.vehicle} #${l.sequence}` }));
            const local = this.items.filter((i) => i.kind === 'load').map((i) => ({ key: i.id, clientUuid: i.id, label: `${i.payload.vehicle} · ${config.messages.onDevice}` }));
            const seen = new Set();
            return [...server, ...local].filter((l) => {
                const k = l.clientUuid || l.key;
                if (seen.has(k) || arrived.has(l.key) || arrived.has(l.clientUuid)) return false;
                seen.add(k);
                return true;
            });
        },

        async refreshBootstrap() {
            try {
                const response = await fetch(config.bootstrapUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (response.status === 401 || response.status === 419) { this.authProblem = true; return; }
                if (!response.ok) throw new Error(String(response.status));
                this.boot = await response.json();
                localStorage.setItem(`capture-boot:${config.operation}`, JSON.stringify(this.boot));
            } catch {
                const cached = localStorage.getItem(`capture-boot:${config.operation}`);
                this.boot = cached ? JSON.parse(cached) : null;
            }
        },

        async reload() {
            this.items = await captureQueue.forOperation(config.operation);
        },

        resetForms() {
            const unit = this.boot?.default_unit || 't';
            const tz = this.boot?.operation?.timezone || config.timezone;
            // One ship on the operation needs no choosing; the field only appears when there are two.
            const vessels = this.boot?.vessels || [];
            this.load = { ...emptyLoad(), unit, measured_at: localNow(tz), vessel: vessels.length === 1 ? vessels[0].id : '' };
            this.arrival = { ...emptyArrival(), unit, measured_at: localNow(tz) };
        },

        get vessels() { return this.boot?.vessels || []; },

        async queueLoad() {
            if (!this.load.vehicle || (!this.load.net && !(this.load.gross && this.load.tare))) {
                this.notice = config.messages.incomplete;
                return;
            }
            if (this.vessels.length > 1 && !this.load.vessel) {
                this.notice = config.messages.vesselRequired;
                return;
            }
            const id = uuid();
            await captureQueue.put({ id, operation: config.operation, kind: 'load', status: 'pending', error: null, createdAt: new Date().toISOString(), payload: { ...this.load, client_uuid: id } });
            this.notice = config.messages.queued;
            this.resetForms();
            await this.reload();
            this.sync();
        },

        async queueArrival() {
            const leg = this.openLegs.find((l) => l.key === this.arrival.leg);
            if (!leg || (!this.arrival.net && !(this.arrival.gross && this.arrival.tare))) {
                this.notice = config.messages.incomplete;
                return;
            }
            const id = uuid();
            const reference = leg.key === leg.clientUuid ? { leg_client_uuid: leg.clientUuid } : { leg: leg.key };
            const { leg: _ignored, ...fields } = this.arrival;
            await captureQueue.put({ id, operation: config.operation, kind: 'arrival', status: 'pending', error: null, createdAt: new Date().toISOString(), label: leg.label.split(' · ')[0], payload: { ...fields, ...reference, client_uuid: id } });
            this.notice = config.messages.queued;
            this.resetForms();
            await this.reload();
            this.sync();
        },

        openLegLabel(item) {
            return item.label || '';
        },

        async discard(item) {
            await captureQueue.remove(item.id);
            await this.reload();
        },

        async retry(item) {
            await captureQueue.put({ ...item, status: 'pending', error: null });
            await this.reload();
            this.sync();
        },

        async sync() {
            if (this.syncing || !navigator.onLine) return;
            this.syncing = true;
            try {
                // Loads first so arrivals referring to them by client UUID find their leg.
                const queue = (await captureQueue.forOperation(config.operation)).filter((i) => i.status === 'pending')
                    .sort((a, b) => (a.kind === b.kind ? a.createdAt.localeCompare(b.createdAt) : a.kind === 'load' ? -1 : 1));
                if (queue.length > 0) {
                    await this.refreshBootstrap();
                }
                for (const item of queue) {
                    const load = item.payload.leg_client_uuid ? await captureQueue.get(item.payload.leg_client_uuid) : null;
                    if (load && load.status === 'failed') {
                        // The truck's load was rejected, so this arrival can never match a trip.
                        await captureQueue.put({ ...item, status: 'failed', error: config.messages.loadBlocked });
                        continue;
                    }
                    const url = item.kind === 'load' ? config.loadUrl : config.arrivalUrl;
                    let response;
                    try {
                        response = await fetch(url, {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': this.csrf() },
                            body: JSON.stringify(item.payload),
                        });
                    } catch {
                        break; // network down again: keep the rest queued
                    }
                    if (response.status === 401 || response.status === 419) {
                        this.authProblem = true;
                        break;
                    }
                    const body = await response.json().catch(() => ({}));
                    if (response.ok) {
                        await captureQueue.put({ ...item, status: 'synced', syncedAt: new Date().toISOString(), server: body.leg || null });
                    } else if (response.status === 422 && body.code === 'leg_unknown') {
                        continue; // its load is not on the server yet; try again later
                    } else if (response.status === 422 || response.status === 403 || response.status === 404) {
                        await captureQueue.put({ ...item, status: 'failed', error: body.message || String(response.status) });
                    } else {
                        break;
                    }
                }
                this.authProblem = this.authProblem && !(await this.stillUnauthorized());
            } finally {
                this.syncing = false;
                await this.reload();
            }
        },

        async stillUnauthorized() {
            try {
                const r = await fetch(config.bootstrapUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                return r.status === 401 || r.status === 419;
            } catch {
                return true;
            }
        },

        csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        },
    };
}
