import type { ShipType } from './catalog';
import type { OceanPresetId } from './ocean';

/**
 * How ships sit in the water: wakes, hull ripples, bow foam and bobbing. Read by OceanBackground and WakeLayer; the
 * shader knows nothing about ship types or weather. Lengths are in battlefield pixels (the 1440 × 1440 scene) unless a
 * comment says otherwise.
 */

export type Facing = 'ne' | 'nw' | 'se' | 'sw';
export type ShipSize = 'small' | 'medium' | 'large' | 'massive';

/** The direction every ship sprite is drawn in today (see shared/shipSprites.ts). */
export const defaultFacing: Facing = 'se';

export const shipSizes: Record<ShipType, ShipSize> = {
    sloop: 'small',
    brig: 'medium',
    frigate: 'large',
    galleon: 'massive',
};

/**
 * Where a hull meets the water, as fractions of the ship's drawn sprite height, measured from the sprite anchor (the
 * hull's center). stern and bow lie along the facing's axis (negative is astern); halfBeam is the visible
 * half-width of the waterline along the facing's beam, already foreshortened by the three-quarter view.
 */
export interface HullShape {
    stern: number;
    bow: number;
    halfBeam: number;
    /** Moves the waterline down (positive) or up from the anchor. */
    waterline: number;
    /** Multiplies the wake length and width for this hull. */
    wakeScale: number;
}

/**
 * Measured on the faction sheets' SE frames; boss frames share their proportions because they are drawn at the
 * same height. A facing without its own entry uses the SE measurements, mirrored by its axis.
 */
export const hullShapes: Record<ShipType, Partial<Record<Facing, HullShape>> & { se: HullShape }> = {
    sloop: { se: { stern: -0.336, bow: 0.304, halfBeam: 0.09, waterline: 0.076, wakeScale: 1 } },
    brig: { se: { stern: -0.332, bow: 0.308, halfBeam: 0.11, waterline: 0.064, wakeScale: 1 } },
    frigate: { se: { stern: -0.339, bow: 0.301, halfBeam: 0.12, waterline: 0.066, wakeScale: 1 } },
    galleon: { se: { stern: -0.332, bow: 0.288, halfBeam: 0.13, waterline: 0.067, wakeScale: 1 } },
};

/**
 * Screen directions of a facing. axis points from stern to bow; beam points across the hull on the sea plane, toward
 * the viewer. foreshortening is how much the three-quarter view squashes distances along the beam.
 */
export interface FacingGeometry {
    axis: readonly [number, number];
    beam: readonly [number, number];
    foreshortening: number;
}

const normalize = (x: number, y: number) => {
    const length = Math.hypot(x, y);
    return [x / length, y / length] as const;
};

/** The hulls are drawn flatter than the placement grid: their keels slope about 0.28 down per pixel across. */
export const facings: Record<Facing, FacingGeometry> = {
    se: { axis: normalize(1, 0.28), beam: normalize(-0.35, 0.94), foreshortening: 0.5 },
    sw: { axis: normalize(-1, 0.28), beam: normalize(0.35, 0.94), foreshortening: 0.5 },
    ne: { axis: normalize(1, -0.28), beam: normalize(0.35, 0.94), foreshortening: 0.5 },
    nw: { axis: normalize(-1, -0.28), beam: normalize(-0.35, 0.94), foreshortening: 0.5 },
};

/** Everything the water does around one size of ship. */
export interface WaterProfile {
    /** Wake length as a fraction of the visible hull length. */
    wakeLength: number;
    /** Wake half-width where it leaves the stern, as a fraction of the hull's half-beam. */
    wakeWidth: number;
    /** Half-angle of the V, in degrees on the sea plane. */
    wakeSpread: number;
    /** Strength of the wake against the other effects, 0 to 1; the drawn opacity is then scaled by foamOpacity. */
    wakeOpacity: number;
    /** How fast foam drifts away from the stern, in pixels per second. */
    wakeSpeed: number;
    /** Opacity of full-strength foam, ripples and wake, 0 to 1. */
    foamOpacity: number;
    /** Above 1 gives more, larger foam patches. */
    foamIntensity: number;
    /** How fast foam patches form and dissolve; 1 is a few seconds per patch. */
    foamDissolve: number;
    /** Strongest ripple, 0 to 1. */
    rippleAmplitude: number;
    /** Ripple crests per 10 pixels of sea. */
    rippleFrequency: number;
    /** Distance from the hull at which ripples have faded to about a third. */
    rippleRadius: number;
    /** Largest vertical bob, in battlefield pixels. */
    bobAmplitude: number;
    /** Seconds per bob. */
    bobDuration: number;
}

const sharedProfile = { wakeWidth: 0.45, wakeSpread: 12, wakeSpeed: 7, foamIntensity: 1, foamDissolve: 1, rippleFrequency: 2.2 };

export const waterProfiles: Record<ShipSize, WaterProfile> = {
    small: { ...sharedProfile, wakeLength: 0.5, wakeOpacity: 0.85, foamOpacity: 0.2, rippleAmplitude: 0.8, rippleRadius: 10, bobAmplitude: 3, bobDuration: 3 },
    medium: { ...sharedProfile, wakeLength: 0.56, wakeOpacity: 0.9, foamOpacity: 0.25, rippleAmplitude: 0.85, rippleRadius: 12, bobAmplitude: 2.5, bobDuration: 4 },
    large: { ...sharedProfile, wakeLength: 0.63, wakeOpacity: 0.95, foamOpacity: 0.3, rippleAmplitude: 0.9, rippleRadius: 13, bobAmplitude: 2, bobDuration: 5 },
    massive: { ...sharedProfile, wakeLength: 0.7, wakeOpacity: 1, foamOpacity: 0.35, rippleAmplitude: 0.95, rippleRadius: 14, bobAmplitude: 1.5, bobDuration: 6 },
};

/** How the weather scales a profile. */
export interface WaterWeather {
    ripple: number;
    foam: number;
    bob: number;
    /** Multiplies bobDuration; above 1 is slower. */
    bobPace: number;
    /** 0 for a steady bob; up to 1 adds an uneven second rhythm. */
    bobIrregularity: number;
}

export const waterWeather: Record<OceanPresetId, WaterWeather> = {
    calm: { ripple: 0.8, foam: 0.8, bob: 0.8, bobPace: 1, bobIrregularity: 0 },
    sunset: { ripple: 0.8, foam: 0.8, bob: 0.8, bobPace: 1, bobIrregularity: 0 },
    night: { ripple: 0.8, foam: 0.8, bob: 0.8, bobPace: 1, bobIrregularity: 0 },
    rain: { ripple: 1.15, foam: 1.15, bob: 1.1, bobPace: 0.9, bobIrregularity: 0.1 },
    storm: { ripple: 1.5, foam: 1.5, bob: 1.35, bobPace: 0.75, bobIrregularity: 0.25 },
    spooky: { ripple: 0.8, foam: 0.8, bob: 0.8, bobPace: 1.5, bobIrregularity: 0 },
    void: { ripple: 1.15, foam: 1.15, bob: 1, bobPace: 1, bobIrregularity: 0.8 },
};

/** Foam is drawn in square cells this many battlefield pixels wide, to match the pixel art. */
export const foamPixel = 2;
/** Opacity steps of foam and ripples; fewer steps read as flatter pixel-art shading. */
export const foamShades = 4;
/** Seconds the rings a sunk ship leaves take to spread out and settle. */
export const sinkFadeSeconds = 3;
/** Height over width of a sunk ship's rings: the placement grid's cell proportions (see battle.ts). */
export const sinkRingFlatten = 75 / 183;
/** Seconds a ship's water takes to appear once the ship is on screen. */
export const appearSeconds = 0.6;

/** A ship as the water sees it. Positions are logical: bobbing is added at draw time. */
export interface WaterShip {
    id: string;
    /** Waterline center. */
    x: number;
    y: number;
    facing: Facing;
    size: ShipSize;
    /** Distances along the facing's axis (stern negative) and beam, in battlefield pixels. */
    stern: number;
    bow: number;
    halfBeam: number;
    wakeScale: number;
    /** 0 to 1; keeps ships' foam and bobbing out of step. */
    seed: number;
    afloat: boolean;
}

/** A stable 0–1 number from a ship id. */
function seedOf(id: string) {
    let hash = 2166136261;
    for (let index = 0; index < id.length; index++) hash = Math.imul(hash ^ id.charCodeAt(index), 16777619);
    return (hash >>> 0) / 4294967296;
}

/** The water geometry of a ship whose sprite anchor sits at (x, y) and is drawn spriteHeight pixels tall. */
export function waterShip(id: string, type: ShipType, x: number, y: number, spriteHeight: number, afloat: boolean, facing: Facing = defaultFacing): WaterShip {
    const hull = hullShapes[type][facing] ?? hullShapes[type].se;
    return {
        id, x, y: y + hull.waterline * spriteHeight, facing, size: shipSizes[type],
        stern: hull.stern * spriteHeight, bow: hull.bow * spriteHeight, halfBeam: hull.halfBeam * spriteHeight,
        wakeScale: hull.wakeScale, seed: seedOf(id), afloat,
    };
}

/** Vertical offset of a ship at a moment, in whole battlefield pixels so sprites stay sharp. Larger ships bob slower. */
export function bobOffset(ship: WaterShip, weather: WaterWeather, seconds: number) {
    const profile = waterProfiles[ship.size];
    const angle = seconds / (profile.bobDuration * weather.bobPace) * Math.PI * 2 + ship.seed * Math.PI * 2;
    const uneven = weather.bobIrregularity * 0.45 * Math.sin(angle * 1.73 + ship.seed * 11);
    return Math.round(profile.bobAmplitude * weather.bob * (Math.sin(angle) * (1 - weather.bobIrregularity * 0.3) + uneven));
}
