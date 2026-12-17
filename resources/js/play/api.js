/**
 * Fetch wrapper for Centrum gry (Sanctum Bearer z sesji web).
 */

async function parseJson(res) {
    const text = await res.text();
    try {
        return { data: text ? JSON.parse(text) : null, text };
    } catch {
        return { data: null, text };
    }
}

export class PlayApiError extends Error {
    constructor(message, status, data = null) {
        super(message);
        this.name = 'PlayApiError';
        this.status = status;
        this.data = data;
    }
}

const DEFAULT_TIMEOUT_MS = 12000;

/**
 * @param {string} url
 * @param {{ method?: string, token?: string|null, body?: unknown, timeoutMs?: number }} [opts]
 */
export async function playFetch(url, opts = {}) {
    const { method = 'GET', token = null, body, timeoutMs = DEFAULT_TIMEOUT_MS } = opts;
    const headers = { Accept: 'application/json' };
    if (token) {
        headers.Authorization = `Bearer ${token}`;
    }
    if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
    }

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeoutMs);
    try {
        const res = await fetch(url, {
            method,
            headers,
            body: body !== undefined ? JSON.stringify(body) : undefined,
            signal: controller.signal,
        });
        const { data, text } = await parseJson(res);
        if (!res.ok) {
            const message =
                (data && typeof data === 'object' && data.message) ||
                text ||
                `Błąd HTTP ${res.status}`;
            throw new PlayApiError(String(message), res.status, data);
        }
        return data;
    } finally {
        clearTimeout(timer);
    }
}

export function newClientVisitId() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
        return crypto.randomUUID();
    }
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        const v = c === 'x' ? r : (r & 0x3) | 0x8;
        return v.toString(16);
    });
}
