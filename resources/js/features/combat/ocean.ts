import type { BackgroundId } from './backgrounds';

/** How the sea moves under one weather. Read by OceanRenderer; the shader knows nothing about presets. */
export interface OceanMotion {
    /** Largest displacement at the bottom of the image, as a fraction of the image height. */
    amplitude: number;
    /** Multiplier on wave travel speed; 1 is a gentle swell. */
    speed: number;
    /** Multiplier on wave count; above 1 gives shorter, choppier waves. */
    frequency: number;
    /** Direction the main swell travels, in degrees: 0 rolls toward the viewer, positive turns it right. */
    direction: number;
    /** Strength of the light glinting along the crests, 0 to 1. */
    highlight: number;
    /** 0 for steady waves; up to about 0.8 makes the pace surge and slacken. */
    irregularity: number;
}

export const oceanPresets = {
    calm: { amplitude: 0.007, speed: 0.6, frequency: 1, direction: 12, highlight: 0.3, irregularity: 0 },
    sunset: { amplitude: 0.007, speed: 0.6, frequency: 1, direction: -8, highlight: 0.55, irregularity: 0 },
    night: { amplitude: 0.007, speed: 0.6, frequency: 1, direction: 10, highlight: 0.12, irregularity: 0 },
    rain: { amplitude: 0.009, speed: 0.9, frequency: 1.2, direction: 20, highlight: 0.25, irregularity: 0 },
    storm: { amplitude: 0.013, speed: 1.4, frequency: 1.3, direction: 28, highlight: 0.5, irregularity: 0.25 },
    spooky: { amplitude: 0.007, speed: 0.6, frequency: 0.9, direction: -14, highlight: 0.08, irregularity: 0 },
    void: { amplitude: 0.01, speed: 0.9, frequency: 1.1, direction: 0, highlight: 0.5, irregularity: 0.7 },
} satisfies Record<string, OceanMotion>;

export type OceanPresetId = keyof typeof oceanPresets;

export interface OceanBackground {
    /** The horizon line, as a fraction of the image height from the top. Nothing above it moves. */
    horizon: number;
    preset: OceanPresetId;
}

/** Horizons were measured on the images in public/assets/battle/backgrounds/. Measure again if an image changes. */
export const oceanBackgrounds: Record<BackgroundId, OceanBackground> = {
    day: { horizon: 0.3254, preset: 'calm' },
    clear: { horizon: 0.3254, preset: 'calm' },
    overcast: { horizon: 0.2871, preset: 'calm' },
    fog: { horizon: 0.3254, preset: 'calm' },
    sunset: { horizon: 0.2887, preset: 'sunset' },
    night: { horizon: 0.2727, preset: 'night' },
    rain: { horizon: 0.3254, preset: 'rain' },
    storm: { horizon: 0.3246, preset: 'storm' },
    moonlit: { horizon: 0.3254, preset: 'spooky' },
    vortex: { horizon: 0.3262, preset: 'void' },
};

/** Falling rain and its splashes on the sea. Read by RainLayer and OceanRenderer. */
export interface Rain {
    /** Streaks on screen at once. */
    streaks: number;
    /** Lean of the streaks from vertical in degrees: positive falls toward the lower left. Match the painted rain. */
    angle: number;
    /** Fall speed in battlefield pixels per second. */
    speed: number;
    /** Streak length range in battlefield pixels. */
    length: readonly [number, number];
    /** Strongest streak opacity, 0 to 1. */
    opacity: number;
    /** How many splash rings pock the sea, 0 for none. */
    splashes: number;
}

/** Weathers that rain; the rest stay dry. */
export const rainPresets: Partial<Record<OceanPresetId, Rain>> = {
    rain: { streaks: 140, angle: 20.5, speed: 900, length: [18, 34], opacity: 0.32, splashes: 1 },
};

/** A lightning bolt painted in a background, flashed by OceanRenderer. Positions are fractions of the image. */
export interface Lightning {
    /** Box around the painted bolt: left, top, right, bottom. */
    bolt: readonly [number, number, number, number];
    /** Brightness (0 to 1) above which a pixel in the box is part of the bolt rather than lit cloud. */
    threshold: number;
    /** Where the glow is centered, and the point where the bolt meets the sea. */
    glow: readonly [number, number];
    strike: readonly [number, number];
    /** Seconds between strikes: the shortest and longest wait. */
    interval: readonly [number, number];
    /** How dim the bolt sits between strikes: 0 keeps it as painted, 1 hides it. */
    rest: number;
}

/** Measured on the images in public/assets/battle/backgrounds/. */
export const lightningBackgrounds: Partial<Record<BackgroundId, Lightning>> = {
    storm: { bolt: [0.6, 0.12, 0.95, 0.335], threshold: 0.72, glow: [0.82, 0.19], strike: [0.7, 0.325], interval: [3.5, 8], rest: 0.75 },
};

const strikeHash = (index: number) => {
    const value = Math.sin(index * 127.1 + 311.7) * 43758.5453;
    return value - Math.floor(value);
};

/**
 * Brightness of a lightning flash at a moment, 0 to 1: a quick bright flicker, a weaker second flicker, then a
 * fading afterglow. Strikes come at uneven intervals that depend only on the time, so pausing never skips one.
 */
export function lightningFlash(lightning: Lightning, seconds: number) {
    const [shortest, longest] = lightning.interval;
    // Walk the strike times: each wait is between shortest and longest. Times stay small, so this loop is short.
    const period = (shortest + longest) / 2;
    let index = Math.max(0, Math.floor(seconds / period) - 2);
    let start = index * period + strikeHash(index) * (longest - shortest) * 0.5;
    let next = (index + 1) * period + strikeHash(index + 1) * (longest - shortest) * 0.5;
    while (next <= seconds) {
        index++;
        start = next;
        next = (index + 1) * period + strikeHash(index + 1) * (longest - shortest) * 0.5;
    }
    const since = seconds - start;
    if (since < 0) return 0;
    const pulse = (at: number, width: number) => Math.exp(-(((since - at) / width) ** 2));
    const second = 0.5 + 0.4 * strikeHash(index + 0.5);
    const afterglow = since > 0.24 ? 0.35 * Math.exp(-(since - 0.24) / 0.35) : 0;
    return Math.min(1, pulse(0.04, 0.05) + second * pulse(0.24, 0.05) + afterglow);
}

export interface CloudDrift {
    reach: number;
    period: number;
}

const gentleDrift: CloudDrift = { reach: 0.012, period: 90 };

export const cloudBackgrounds: Partial<Record<BackgroundId, CloudDrift>> = {
    day: gentleDrift,
    clear: gentleDrift,
    overcast: gentleDrift,
    fog: { reach: 0.008, period: 110 },
    sunset: gentleDrift,
    night: gentleDrift,
    rain: { reach: 0.015, period: 70 },
    moonlit: { reach: 0.008, period: 110 },
};

/** A whirl painted in a background's sky, spun by OceanRenderer. Positions are fractions of the image. */
export interface Vortex {
    /** The eye of the whirl. */
    center: readonly [number, number];
    /** Horizontal and vertical reach: the whirl is an ellipse, flattened by the view. Nothing outside it moves. */
    radius: readonly [number, number];
    /** Turn at the eye in radians per second; negative spins counterclockwise on screen. */
    spin: number;
    /** How strongly the clouds are drawn in toward the eye, 0 for not at all. */
    pull: number;
    /** Seconds per blending cycle; longer cycles twist the clouds further before they blend back. */
    cycle: number;
}

/** Measured on the images in public/assets/battle/backgrounds/. */
export const vortexBackgrounds: Partial<Record<BackgroundId, Vortex>> = {
    vortex: { center: [0.638, 0.124], radius: [0.42, 0.19], spin: -0.32, pull: 0.1, cycle: 4 },
};
