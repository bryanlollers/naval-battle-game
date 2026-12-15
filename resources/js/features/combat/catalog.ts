import { request } from '../../shared/request';
import type { ShipSpriteId } from '../../shared/shipSprites';

export interface ShipStats {
    hullPoints: number;
    attack: number;
    defense: number;
    accuracy: number;
    evasion: number;
    speed: number;
    criticalChance: number;
    criticalDamage: number;
    criticalResistance: number;
}

export type StatKey = keyof ShipStats;
export type ShipType = 'sloop' | 'brig' | 'frigate' | 'galleon';
export type Targeting = 'single-target' | 'distinct-targets' | 'random-targets' | 'all-enemies';

export interface ShipDesign {
    id: ShipSpriteId;
    name: string;
    type: ShipType;
    faction: string;
    baseStats: ShipStats;
}

export interface WeaponDesign {
    id: string;
    name: string;
    damagePercent: number;
    accuracy: number;
    targeting: Targeting;
    count: number | null;
}

export type SkillModifier = 'damage-dealt' | 'damage-taken' | 'accuracy' | 'evasion' | 'armor-ignored' | 'follow-up-volley' | 'focused-fire';
export type SkillTarget = 'self' | 'enemy' | 'allies' | 'weapon';

/** A battle skill, usable once per battle by one ship of the side whose loadout holds it (CaptainSkillCatalog). */
export interface CaptainSkill {
    id: string;
    name: string;
    description: string;
    category: string;
    target: SkillTarget;
    /** Temporary effect magnitudes: percent for damage and armor, percentage points for accuracy and evasion. */
    modifiers: Partial<Record<SkillModifier, number>>;
    /** Turns of the affected ship the temporary effects last; 0 for instant skills. */
    duration: number;
    healPercent: number;
    /** Weapon attack sequences fired on activation, as a percent of normal damage. */
    attackPercents: number[];
    maxHullPercent: number | null;
    requiredTargeting: Targeting | null;
}

export interface Rarity {
    id: string;
    damageMultiplier: number;
}

export interface Part {
    id: string;
    label: string;
    stat: StatKey;
    bonusPercentPerLevel: number;
}

/** Static game definitions served by the backend (GET /combat/catalog). */
export interface Catalog {
    ships: ShipDesign[];
    weapons: WeaponDesign[];
    rarities: Rarity[];
    parts: Part[];
    skills: CaptainSkill[];
    referenceDamage: number;
    maxPartLevel: number;
    maxEnhancement: number;
}

export function loadCatalog(signal: AbortSignal): Promise<Catalog> {
    return request<Catalog>('/combat/catalog', { signal });
}
