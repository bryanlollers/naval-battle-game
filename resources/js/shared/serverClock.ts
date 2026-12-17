import { useEffect, useState } from 'react';

/** How far the server's clock is ahead of the browser's, in milliseconds. Timers end by the server's clock. */
let offset = 0;

let synced = false;

/**
 * Record the server time a response carried. The server stamped it somewhere within the round trip, so the true offset lies
 * within half the round trip of the estimate. Keep the current offset while it is inside that range: a slow or queued request
 * then cannot jolt the clock, which would make countdowns jump or step back.
 */
export function syncServerClock(serverTime: string | null, sentAt: number, receivedAt: number) {
    const server = Number(serverTime);
    if (!serverTime || !Number.isFinite(server)) return;
    const margin = (receivedAt - sentAt) / 2;
    const estimate = server + margin - receivedAt;
    if (synced && Math.abs(estimate - offset) <= margin) return;
    offset = estimate;
    synced = true;
}

/** The current time by the server's clock, in Unix milliseconds. Use it for every countdown and timer check. */
export const serverNow = () => Date.now() + offset;

const listeners = new Set<() => void>();
let ticker: ReturnType<typeof setInterval> | undefined;

function subscribe(listener: () => void) {
    listeners.add(listener);
    ticker ??= setInterval(() => listeners.forEach((notify) => notify()), 1000);
    return () => {
        listeners.delete(listener);
        if (listeners.size === 0) {
            clearInterval(ticker);
            ticker = undefined;
        }
    };
}

/**
 * The server time, updated every second. Call it in the component that shows a countdown, so only that part of the page
 * rerenders each tick. Every caller shares one interval, so their ticks land in the same render.
 */
export function useNow() {
    const [now, setNow] = useState(serverNow);
    useEffect(() => subscribe(() => setNow(serverNow())), []);
    return now;
}
