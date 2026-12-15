import type { Salvage } from '../../shared/salvage';

export type MissionType = 'salvage' | 'battle' | 'boss';
export type SeaDanger = 'low' | 'moderate' | 'high' | 'very-high' | 'extreme';

export interface SalvageDuration {
    hours: number;
    gold: number;
}

export interface Mission {
    id: string;
    summary: string;
    type: MissionType;
    /** Null for the sea's boss. */
    subareaId: string | null;
    /** Battle and boss only. */
    minEnemyLevel: number | null;
    maxEnemyLevel: number | null;
    /** Salvage only: the player level needed to start it. */
    minLevel: number | null;
    /** Whether the player's level allows starting this mission. */
    levelReached: boolean;
    /** Salvage only: each dispatch duration and the gold it pays; empty for other missions. */
    durations: SalvageDuration[];
}

export interface Subarea {
    id: string;
    name: string;
    minLevel: number;
    maxLevel: number;
}

export interface Sea {
    id: string;
    name: string;
    description: string;
    danger: SeaDanger;
    minLevel: number;
    maxLevel: number;
    unlocked: boolean;
    subareas: Subarea[];
    /** Missions the player can take here; empty while the sea is locked. */
    missions: Mission[];
}

export interface Fleet {
    id: number;
    name: string;
    ships: { id: number; name: string }[];
    /** The salvage the fleet is away on; null while in port. */
    salvage: Salvage | null;
}

export interface Exploration {
    gold: number;
    fleets: Fleet[];
    seas: Sea[];
}
