import { channelGain, isMuted } from '../../shared/sound';
import type { ShotResult } from './serverBattle';

// Battle sound effects: audio files in public/assets/battle/sounds/.
const urls = {
    fire: '/assets/battle/sounds/cannon-fire.mp3',
    hit: '/assets/battle/sounds/hit.mp3',
    miss: '/assets/battle/sounds/miss.mp3',
    skill: '/assets/battle/sounds/skill-activation.mp3',
    destroyed: '/assets/battle/sounds/ship-destroyed.mp3',
} as const;

type SoundId = keyof typeof urls;

/** Half of full volume, at full effects and master volume. */
const baseVolume = 0.5;

const loaded: Partial<Record<SoundId, HTMLAudioElement>> = {};

/** Play one sound. Each call plays a fresh copy, so sounds can overlap. Never throws: sound is optional. */
function play(id: SoundId): void {
    const volume = baseVolume * channelGain('effects');
    if (typeof Audio === 'undefined' || isMuted() || volume === 0) return;
    loaded[id] ??= Object.assign(new Audio(urls[id]), { preload: 'auto', volume });
    const copy = loaded[id].cloneNode() as HTMLAudioElement;
    copy.volume = volume;
    // Browsers block audio until the player has interacted with the page; a blocked sound is simply silent.
    void copy.play().catch(() => undefined);
}

export function playFire(): void {
    play('fire');
}

export function playShot(result: ShotResult): void {
    play(result);
}

/** Play the skill activation sound. */
export function playSkill(): void {
    play('skill');
}
