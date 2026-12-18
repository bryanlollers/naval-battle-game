import { request } from '../../shared/request';
import type { BackgroundId } from './backgrounds';
import type { ShipSpriteId } from '../../shared/shipSprites';
import type { Rarity as RarityId } from '../../shared/weaponData';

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

export type ShipType = 'sloop' | 'brig' | 'frigate' | 'galleon';
export type Targeting = 'single-target' | 'distinct-targets' | 'random-targets' | 'all-enemies';

export interface ShipDesign {
    id: ShipSpriteId;
    name: string;
    type: ShipType;
    faction: string;
    baseStats: ShipStats;
}

/** A named weapon: a weapon type at a fixed rarity. */
export interface WeaponDesign {
    id: string;
    name: string;
    typeId: string;
    rarity: RarityId;
    /** Icon file name under public/assets/weapons, inherited from the type unless the design has its own. */
    icon: string;
    accuracy: number;
    targeting: Targeting;
    count: number | null;
}

export type SkillModifier = 'damage-dealt' | 'damage-taken' | 'accuracy' | 'evasion' | 'speed' | 'armor-ignored' | 'follow-up-volley' | 'focused-fire' | 'life-steal';
export type SkillTarget = 'self' | 'enemy' | 'allies' | 'enemies';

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
    maxHullPercent: number | null;
    requiredTargeting: Targeting | null;
    /** The faction this skill is exclusive to; null for universal skills. */
    faction: string | null;
}

export interface Part {
    id: string;
    label: string;
}

/** A boss fleet the simulator can face (BossCatalog). */
export interface Boss {
    id: string;
    name: string;
    background: BackgroundId;
}

/** Static game definitions served by the backend (GET /combat/catalog). */
export interface Catalog {
    ships: ShipDesign[];
    weapons: WeaponDesign[];
    parts: Part[];
    skills: CaptainSkill[];
    bosses: Boss[];
    /** Highest captain level. */
    maxLevel: number;
    maxPartLevel: number;
    maxEnhancement: number;
}

export function loadCatalog(signal: AbortSignal): Promise<Catalog> {
    return request<Catalog>('/combat/catalog', { signal });
}
