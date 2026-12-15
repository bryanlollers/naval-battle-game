import { useSyncExternalStore } from 'react';

// The player's sound setting, saved in the browser and shared by every page that plays audio.
const storageKey = 'naval-battle:muted';
const listeners = new Set<() => void>();

function readMuted(): boolean {
    try {
        return typeof localStorage !== 'undefined' && localStorage.getItem(storageKey) === '1';
    } catch {
        return false;
    }
}

let muted = readMuted();

export const isMuted = () => muted;

export function setMuted(value: boolean): void {
    muted = value;
    try {
        localStorage.setItem(storageKey, value ? '1' : '0');
    } catch {
        // Storage may be unavailable; the setting then lasts for this page only.
    }
    listeners.forEach((listener) => listener());
}

function subscribe(listener: () => void): () => void {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

/** The current setting, re-rendering when it changes. */
export function useMuted(): boolean {
    return useSyncExternalStore(subscribe, isMuted);
}
