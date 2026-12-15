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

let audio: HTMLAudioElement | null = null;
let current: MusicTrack | null = null;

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
        audio = Object.assign(new Audio(urls[track]), { loop: true, volume: baseVolume * channelGain('music'), preload: 'auto' });
        current = track;
    }
    if (audio.paused) playWhenAllowed(audio);
}

function stop(): void {
    audio?.pause();
}

/** Play the given track on loop while mounted, switching tracks when it changes and pausing while muted. No track: silence. */
export function useMusic(track: MusicTrack | null): void {
    const muted = useMuted();
    const volumes = useVolumes();
    const channelMutes = useChannelMutes();

    useEffect(() => {
        if (audio) audio.volume = baseVolume * channelGain('music', volumes);
    }, [volumes, channelMutes]);

    useEffect(() => {
        if (muted || !track) stop();
        else start(track);
    }, [track, muted]);

    useEffect(() => () => stop(), []);
}
