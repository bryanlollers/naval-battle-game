import type { SailingFleet } from '../../shared/sailing';

export type MissionType = 'salvage' | 'battle';
export type SeaDanger = 'low' | 'moderate' | 'high' | 'very-high' | 'extreme';

export interface SalvageDuration {
    hours: number;
    gold: number;
}

export interface Mission {
    id: string;
    summary: string;
    type: MissionType;
    subareaId: string;
    /** Battle only. */
    minEnemyLevel: number | null;
    maxEnemyLevel: number | null;
    /** The player level needed to start it. */
    minLevel: number;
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

/** A sea's final challenge: its first defeat opens the next sea. */
export interface SeaBoss {
    missionId: string;
    name: string;
    description: string;
    /** The flagship's level. */
    level: number;
    shipCount: number;
    /** The flagship's sprite, as ShipPortrait takes it. */
    sprite: { faction: string; type: string };
    /** The player level needed to challenge it. */
    minLevel: number;
    levelReached: boolean;
    xp: number;
    gold: number;
    defeated: boolean;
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
    /** Repeatable missions the player can take here; empty while the sea is locked. */
    missions: Mission[];
    boss: SeaBoss | null;
}

export interface Exploration {
    gold: number;
    /** Every sea boss is defeated. */
    gameCompleted: boolean;
    /** The unfinished battle to return to; a player has at most one. */
    activeBattleId: number | null;
    fleets: SailingFleet[];
    seas: Sea[];
}
