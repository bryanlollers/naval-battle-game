import type { Faction } from '../../shared/FactionBadge';
import type { SailingFleet } from '../../shared/sailing';

/** A ship of a captain's preset fleet. The flagship comes last and carries the captain's name. */
export interface ChallengeShip {
    name: string;
    designId: string;
    shipType: string;
    level: number;
}

/** A captain the player can challenge, with their preset fleet. */
export interface ChallengeCaptain {
    captainId: string;
    faction: string;
    name: string;
    /** Position in the faction's roster, from 0; the portrait is public/characters/{captainId}.webp. */
    position: number;
    /** The faction boss, the last and strongest captain. */
    boss: boolean;
    tier: number;
    /** The flagship's level. */
    level: number;
    ships: ChallengeShip[];
    /** Open to challenge: the first captain, or the previous captain has been beaten. */
    unlocked: boolean;
    /** Beaten at least once. */
    defeated: boolean;
    xp: number;
    gold: number;
    replayXp: number;
    replayGold: number;
}

export interface ChallengeFaction extends Faction {
    captains: ChallengeCaptain[];
}

export interface Challenges {
    gold: number;
    /** The unfinished battle to return to; a player has at most one. */
    activeBattleId: number | null;
    fleets: SailingFleet[];
    factions: ChallengeFaction[];
}
