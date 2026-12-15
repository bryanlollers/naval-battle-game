/** Remaining time until an ISO timestamp as h:mm:ss. */
export function countdown(completesAt: string, now: number) {
    const seconds = Math.max(0, Math.ceil((Date.parse(completesAt) - now) / 1000));
    const pad = (value: number) => String(value).padStart(2, '0');
    return `${Math.floor(seconds / 3600)}:${pad(Math.floor(seconds / 60) % 60)}:${pad(seconds % 60)}`;
}
