import { channelGain, isMuted } from '../../shared/sound';

// Battle sound effects: audio files in public/assets/battle/sounds/.
const urls = {
    fire: '/assets/battle/sounds/cannon-fire.mp3',
    hit: '/assets/battle/sounds/hit.mp3',
    miss: '/assets/battle/sounds/miss.mp3',
    skill: '/assets/battle/sounds/skill-activation.mp3',
    destroyed: '/assets/battle/sounds/ship-destroyed.mp3',
} as const;

type SoundId = keyof typeof urls;

/** How one shot landed: a destroying hit sounds the ship sinking instead of a plain hit. */
export type Shot = 'hit' | 'miss' | 'destroyed';

/** Half of full volume, at full effects and master volume. */
const baseVolume = 0.5;

/** Gap between the volleys of one attack, e.g. a Rapid Reload follow-up. */
const volleyGapMs = 350;
/** Time from a volley's firing sound to its first shot landing. */
const impactDelayMs = 300;
/** Gap between the shots of one volley, matching the stagger of the damage numbers (BattleScene hitStaggerMs). */
const shotStaggerMs = 120;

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

/**
 * Play an attack: each volley's firing sound, then a hit or miss sound per shot as it lands.
 *
 * @param volleys Each volley's shots, in order.
 */
export function playAttack(volleys: Shot[][]): void {
    volleys.forEach((shots, volley) => {
        const fired = volley * volleyGapMs;
        window.setTimeout(() => play('fire'), fired);
        shots.forEach((landed, shot) => {
            window.setTimeout(() => play(landed), fired + impactDelayMs + shot * shotStaggerMs);
        });
    });
}

/** Play the skill activation sound. */
export function playSkill(): void {
    play('skill');
}
