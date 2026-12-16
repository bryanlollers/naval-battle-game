import { useEffect } from 'react';
import { channelGain, isMuted, useChannelMutes, useMuted, useVolumes } from './sound';

// Looping music: audio files in public/music/. One track plays at a time.
const urls = {
    background: '/music/background-music.mp3',
    battle: '/music/battle-music.mp3',
} as const;

export type MusicTrack = keyof typeof urls;

/** Kept low, well under the sound effects' 0.5, so the music never drowns them out. Scaled by the music and master volumes. */
const baseVolume = 0.15;

/** How long the background music takes to rise from silence when it starts. Battle music starts at full volume. */
const fadeInMs = 3000;

let audio: HTMLAudioElement | null = null;
let current: MusicTrack | null = null;
/** 0 to 1 while fading in; multiplies the volume. */
let fade = 1;
let fadeFrame = 0;
/** Drops a fade still waiting for playback to begin. */
let fadeWait: AbortController | null = null;

/** Clamped, since an audio element throws on any volume outside 0–1. */
const volumeFor = (gain: number) => Math.min(1, Math.max(0, baseVolume * gain * fade));

function cancelFade(): void {
    fadeWait?.abort();
    fadeWait = null;
    cancelAnimationFrame(fadeFrame);
    fade = 1;
}

/** Ramp the element from silence once it actually starts playing, which may wait for the player's first click. */
function fadeIn(element: HTMLAudioElement): void {
    cancelFade();
    fade = 0;
    element.volume = 0;
    fadeWait = new AbortController();
    element.addEventListener('playing', () => {
        fadeWait = null;
        const begin = performance.now();
        const step = (time: number) => {
            // The frame's timestamp is when the frame began, which can fall just before `begin`: clamp at both ends.
            fade = Math.min(1, Math.max(0, (time - begin) / fadeInMs));
            element.volume = volumeFor(channelGain('music'));
            if (fade < 1) fadeFrame = requestAnimationFrame(step);
        };
        fadeFrame = requestAnimationFrame(step);
    }, { once: true, signal: fadeWait.signal });
}

/** Browsers block audio until the player interacts with the page: retry on the first interaction. */
function playWhenAllowed(element: HTMLAudioElement): void {
    element.play().catch(() => {
        const retry = () => {
            window.removeEventListener('pointerdown', retry);
            window.removeEventListener('keydown', retry);
            if (audio === element && element.paused && !isMuted()) void element.play().catch(() => undefined);
        };
        window.addEventListener('pointerdown', retry, { once: true });
        window.addEventListener('keydown', retry, { once: true });
    });
}

function start(track: MusicTrack): void {
    if (typeof Audio === 'undefined') return;
    if (current !== track || !audio) {
        audio?.pause();
        cancelFade();
        audio = Object.assign(new Audio(urls[track]), { loop: true, volume: volumeFor(channelGain('music')), preload: 'auto' });
        current = track;
    }
    if (audio.paused) {
        if (track === 'background') fadeIn(audio);
        playWhenAllowed(audio);
    }
}

function stop(): void {
    cancelFade();
    audio?.pause();
}

/** Play the given track on loop while mounted, switching tracks when it changes and pausing while muted. No track: silence. */
export function useMusic(track: MusicTrack | null): void {
    const muted = useMuted();
    const volumes = useVolumes();
    const channelMutes = useChannelMutes();

    useEffect(() => {
        if (audio) audio.volume = volumeFor(channelGain('music', volumes));
    }, [volumes, channelMutes]);

    useEffect(() => {
        if (muted || !track) stop();
        else start(track);
    }, [track, muted]);

    useEffect(() => () => stop(), []);
}
