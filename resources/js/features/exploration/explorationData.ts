import type { SailingFleet } from '../../shared/sailing';
import type { SalvageShip } from '../../shared/salvage';

export type MissionType = 'salvage' | 'battle';
export type SeaDanger = 'low' | 'moderate' | 'high' | 'very-high' | 'extreme';

export interface SalvageReward {
    size: string;
    days: number;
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
    /** Salvage only: the gold each salvage ship size pays for each duration; empty for other missions. */
    rewards: SalvageReward[];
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
    currentDay: number;
    fleets: SailingFleet[];
    salvageShips: SalvageShip[];
    seas: Sea[];
}

export type WorldMission = Omit<Mission, 'levelReached'>;

export type WorldBoss = Omit<SeaBoss, 'levelReached' | 'defeated'> & { id: string };

export interface WorldSea extends Omit<Sea, 'unlocked' | 'missions' | 'boss'> {
    missions: WorldMission[];
    boss: WorldBoss | null;
}

export interface World {
    seas: WorldSea[];
}

export interface ExplorationState {
    gold: number;
    level: number;
    gameCompleted: boolean;
    activeBattleId: number | null;
    currentDay: number;
    fleets: SailingFleet[];
    salvageShips: SalvageShip[];
    unlockedSeaIds: string[];
    defeatedBossIds: string[];
}

export function composeExploration(world: World, state: ExplorationState): Exploration {
    const unlocked = new Set(state.unlockedSeaIds);
    const defeated = new Set(state.defeatedBossIds);
    return {
        gold: state.gold,
        gameCompleted: state.gameCompleted,
        activeBattleId: state.activeBattleId,
        currentDay: state.currentDay,
        fleets: state.fleets,
        salvageShips: state.salvageShips,
        seas: world.seas.map(({ missions, boss, ...sea }) => ({
            ...sea,
            unlocked: unlocked.has(sea.id),
            missions: unlocked.has(sea.id)
                ? missions.map((mission) => ({ ...mission, levelReached: state.level >= mission.minLevel }))
                : [],
            boss: boss && { ...boss, levelReached: state.level >= boss.minLevel, defeated: defeated.has(boss.id) },
        })),
    };
}
