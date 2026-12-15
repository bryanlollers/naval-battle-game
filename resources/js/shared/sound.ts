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

/** Volume levels, each 0–100. Music and effects are scaled by master. */
export interface Volumes {
    master: number;
    music: number;
    effects: number;
}

export const defaultVolumes: Volumes = { master: 100, music: 100, effects: 100 };

const volumesKey = 'naval-battle:volumes';
const volumeListeners = new Set<() => void>();

function clampVolume(value: unknown, fallback: number): number {
    return typeof value === 'number' && Number.isFinite(value) ? Math.min(100, Math.max(0, Math.round(value))) : fallback;
}

function readVolumes(): Volumes {
    try {
        const saved = JSON.parse(localStorage.getItem(volumesKey) ?? '{}') as Partial<Record<keyof Volumes, unknown>>;
        return {
            master: clampVolume(saved.master, defaultVolumes.master),
            music: clampVolume(saved.music, defaultVolumes.music),
            effects: clampVolume(saved.effects, defaultVolumes.effects),
        };
    } catch {
        return defaultVolumes;
    }
}

let volumes = readVolumes();

export const getVolumes = () => volumes;

export function setVolumes(value: Volumes): void {
    volumes = { ...value };
    try {
        localStorage.setItem(volumesKey, JSON.stringify(volumes));
    } catch {
        // Storage may be unavailable; the setting then lasts for this page only.
    }
    volumeListeners.forEach((listener) => listener());
}

/** The current volumes, re-rendering when they change. */
export function useVolumes(): Volumes {
    return useSyncExternalStore((listener) => {
        volumeListeners.add(listener);
        return () => volumeListeners.delete(listener);
    }, getVolumes);
}

export type Channel = 'music' | 'effects';

// Per-channel mutes, applied at once (unlike volumes, which wait for Save). Master's mute is the global `muted` above.
const channelMutesKey = 'naval-battle:muted-channels';

function readChannelMutes(): Record<Channel, boolean> {
    try {
        const saved = JSON.parse(localStorage.getItem(channelMutesKey) ?? '{}') as Partial<Record<Channel, unknown>>;
        return { music: saved.music === true, effects: saved.effects === true };
    } catch {
        return { music: false, effects: false };
    }
}

let channelMutes = readChannelMutes();

export const getChannelMutes = () => channelMutes;

export function setChannelMuted(channel: Channel, value: boolean): void {
    channelMutes = { ...channelMutes, [channel]: value };
    try {
        localStorage.setItem(channelMutesKey, JSON.stringify(channelMutes));
    } catch {
        // Storage may be unavailable; the setting then lasts for this page only.
    }
    volumeListeners.forEach((listener) => listener());
}

/** The per-channel mutes, re-rendering when they change. */
export function useChannelMutes(): Record<Channel, boolean> {
    return useSyncExternalStore((listener) => {
        volumeListeners.add(listener);
        return () => volumeListeners.delete(listener);
    }, getChannelMutes);
}

/** Multiplier (0–1) for a channel: its own level times master, or 0 while the channel is muted. */
export function channelGain(channel: Channel, from: Volumes = volumes): number {
    return channelMutes[channel] ? 0 : (from.master / 100) * (from[channel] / 100);
}
