import type { Salvage } from '../../shared/salvage';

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

export interface Fleet {
    id: number;
    name: string;
    ships: {
        id: number;
        name: string;
        /** Destroyed in battle: the ship cannot sail until this time. */
        repairCompletesAt: string | null;
    }[];
    /** The salvage the fleet is away on; null while in port. */
    salvage: Salvage | null;
}

export interface Exploration {
    gold: number;
    /** Every sea boss is defeated. */
    gameCompleted: boolean;
    /** The unfinished battle to return to; a player has at most one. */
    activeBattleId: number | null;
    fleets: Fleet[];
    seas: Sea[];
}

/** When the last ship of the fleet under repair is ready, or null when none is. */
export function repairedAt(fleet: Fleet, now: number): string | null {
    return fleet.ships.map((ship) => ship.repairCompletesAt)
        .filter((at): at is string => at !== null && Date.parse(at) > now)
        .sort().at(-1) ?? null;
}

/** A fleet that can sail on a mission: in port, with ships, none of them under repair. */
export const canSail = (fleet: Fleet, now: number) => fleet.salvage === null && fleet.ships.length > 0 && repairedAt(fleet, now) === null;
