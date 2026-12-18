import { syncServerClock } from './serverClock';

interface ErrorResponse {
    message?: string;
    errors?: Record<string, string[]>;
}

interface RequestOptions {
    method?: string;
    data?: object;
    signal?: AbortSignal;
    quiet?: boolean;
}

const sessionEvents = new EventTarget();

function csrfToken(): string | undefined {
    const cookie = document.cookie.split('; ').find((entry) => entry.startsWith('XSRF-TOKEN='));
    return cookie && decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function initializeCsrf(): Promise<void> {
    const response = await fetch('/sanctum/csrf-cookie', { headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Could not initialize your session. Try again.');
}

async function send(url: string, options: RequestOptions): Promise<Response> {
    const headers: Record<string, string> = { Accept: 'application/json' };

    if (options.method && options.method !== 'GET') {
        if (!csrfToken()) await initializeCsrf();
        const token = csrfToken();
        if (!token) throw new Error('Session cookies are unavailable.');
        headers['X-XSRF-TOKEN'] = token;
    }

    if (options.data !== undefined) headers['Content-Type'] = 'application/json';

    const sentAt = Date.now();
    const response = await fetch(url, {
        method: options.method,
        signal: options.signal,
        headers,
        body: options.data === undefined ? undefined : JSON.stringify(options.data),
    });
    syncServerClock(response.headers.get('X-Server-Time'), sentAt, Date.now());

    if (response.ok) return response;

    if (response.status === 401 || response.status === 419) {
        if (options.quiet) throw new Error('Not signed in.');
        sessionEvents.dispatchEvent(new Event('expired'));
        throw new Error('Your session changed. Try again.');
    }

    if (!response.headers.get('content-type')?.includes('application/json') || response.status >= 500) {
        throw new Error('The request could not be completed. Try again.');
    }

    const body: ErrorResponse = await response.json();
    throw new Error(Object.values(body.errors ?? {}).flat().join(' ') || body.message || 'The request failed.');
}

export async function request<T>(url: string, options: RequestOptions = {}): Promise<T> {
    return (await send(url, options)).json();
}

export async function post(url: string, data?: object): Promise<void> {
    await send(url, { method: 'POST', data });
}

export function onSessionChange(callback: () => void): () => void {
    sessionEvents.addEventListener('expired', callback);
    return () => sessionEvents.removeEventListener('expired', callback);
}

export function errorMessage(error: unknown): string {
    return error instanceof Error ? error.message : 'The request failed. Try again.';
}

const prefetched = new Map<string, { sentAt: number; response: Promise<unknown> }>();

const PREFETCH_TTL = 10_000;

export function prefetch(url: string): void {
    const response = request(url, { quiet: true });
    response.catch(() => {});
    prefetched.set(url, { sentAt: Date.now(), response });
}

export function requestPrefetched<T>(url: string, options: RequestOptions = {}): Promise<T> {
    const entry = prefetched.get(url);
    prefetched.delete(url);
    if (!entry || Date.now() - entry.sentAt > PREFETCH_TTL) return request<T>(url, options);
    return (entry.response as Promise<T>).catch(() => request<T>(url, options));
}
