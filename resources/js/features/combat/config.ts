import { backgrounds } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import type { Catalog, ShipDesign, WeaponDesign } from './catalog';

export type Side = 'player' | 'enemy';

/** One configured ship: its design, weapon and part upgrades. Its placement follows from its order in the fleet. */
export interface ShipConfig {
    key: string;
    name: string;
    designId: string;
    /** A weapon design id; the design fixes the weapon's rarity. */
    weaponId: string;
    enhancement: number;
    /** Captain level: a gap of more than three levels costs the lower ship hit chance and damage. */
    level: number;
    /** Part upgrade levels keyed by part id (hull, armor-plating, ...). */
    upgrades: Record<string, number>;
}

export interface BattleConfig {
    background: BackgroundId;
    player: ShipConfig[];
    /** The enemy fleet; unused while a boss is chosen. */
    enemy: ShipConfig[];
    /** A boss fleet from the catalog to face instead of the enemy fleet, or null. */
    bossId: string | null;
    /** The player fleet's skill loadout: distinct universal skill ids. Enemies use no captain skills, as in the game. */
    skills: string[];
    /** A faction-exclusive skill to test in its own slot, or null. */
    factionSkillId: string | null;
}

export const maxFleetSize = 3;
export const maxLoadoutSkills = 3;
const columnCount = 3;
/** Grid rows per side, front row first (the row nearer the other fleet). */
export const sideRows: Record<Side, [number, number]> = { player: [2, 3], enemy: [1, 0] };

/** Formation slots by fleet size, in fleet order. Rank 0 is the front row; columns run left to right. */
const formations: Record<number, { rank: 0 | 1; column: number }[]> = {
    1: [{ rank: 1, column: 1 }],
    2: [{ rank: 0, column: 0 }, { rank: 0, column: 2 }],
    3: [{ rank: 0, column: 0 }, { rank: 0, column: 2 }, { rank: 1, column: 1 }],
};

/** Boss fleets: escorts first, the flagship last, held in the rear center. */
const bossFormations: Record<number, { rank: 0 | 1; column: number }[]> = {
    1: [{ rank: 1, column: 1 }],
    2: [{ rank: 0, column: 1 }, { rank: 1, column: 1 }],
    3: [{ rank: 0, column: 0 }, { rank: 0, column: 2 }, { rank: 1, column: 1 }],
};

/**
 * Grid cell of the ship at `index` in a fleet of `size` ships. The enemy faces the player, so its formation is
 * mirrored: its left (`flank` 0) is grid column 2. `flank` is the column from the fleet's own point of view.
 * A boss fleet uses the boss formation.
 */
export function placement(side: Side, index: number, size: number, boss = false): { row: number; column: number; flank: number; front: boolean } {
    const slot = (boss ? bossFormations : formations)[size][index];
    const column = side === 'enemy' ? columnCount - 1 - slot.column : slot.column;
    return { row: sideRows[side][slot.rank], column, flank: slot.column, front: slot.rank === 0 };
}

const noUpgrades = { hull: 0, 'armor-plating': 0, rudder: 0, sails: 0, bulkheads: 0 };

export const defaultConfig: BattleConfig = {
    background: 'day',
    player: [
        { key: 'p1', name: 'Sea Wren', designId: 'royal-lion-armada-sloop', weaponId: 'standard-cannon', enhancement: 0, level: 10, upgrades: { ...noUpgrades } },
        { key: 'p2', name: 'Blue Heron', designId: 'royal-lion-armada-brig', weaponId: 'standard-cannon', enhancement: 0, level: 10, upgrades: { ...noUpgrades } },
        { key: 'p3', name: 'Ironhawk', designId: 'royal-lion-armada-frigate', weaponId: 'standard-cannon', enhancement: 0, level: 10, upgrades: { ...noUpgrades } },
    ],
    enemy: [
        { key: 'e1', name: 'The Red Sovereign', designId: 'crimson-corsairs-galleon', weaponId: 'ironfang', enhancement: 5, level: 12, upgrades: { ...noUpgrades, hull: 10, 'armor-plating': 5 } },
    ],
    bossId: null,
    skills: ['full-broadside', 'rapid-reload', 'defensive-formation'],
    factionSkillId: 'royal-command',
};

const storageKey = 'naval-battle:combat-config';

/** The saved configuration, or the default when nothing valid is saved. */
export function loadConfig(catalog: Catalog): BattleConfig {
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey) ?? 'null') as BattleConfig | null;
        if (saved && isValid(saved, catalog)) return saved;
    } catch {
        // Ignore unreadable storage and fall back to the default.
    }
    return defaultConfig;
}

export function saveConfig(config: BattleConfig): void {
    localStorage.setItem(storageKey, JSON.stringify(config));
}

export function isValid(config: BattleConfig, catalog: Catalog): boolean {
    if (!backgrounds.includes(config.background)) return false;
    const ids: unknown = config.skills;
    const validLoadout = Array.isArray(ids) && ids.length <= maxLoadoutSkills && new Set(ids).size === ids.length
        && ids.every((id) => catalog.skills.some((skill) => skill.id === id && skill.faction === null));
    if (!validLoadout) return false;
    if (config.factionSkillId !== null && !catalog.skills.some((skill) => skill.id === config.factionSkillId && skill.faction !== null)) return false;
    if (config.bossId !== null && !catalog.bosses.some((boss) => boss.id === config.bossId)) return false;
    return (['player', 'enemy'] as const).every((side) => {
        const fleet = config[side];
        if (!Array.isArray(fleet) || fleet.length < 1 || fleet.length > maxFleetSize) return false;
        return fleet.every((ship) => typeof ship.name === 'string' && ship.name.trim() !== ''
            && catalog.ships.some(({ id }) => id === ship.designId)
            && catalog.weapons.some(({ id }) => id === ship.weaponId)
            && inRange(ship.enhancement, catalog.maxEnhancement)
            && inRange(ship.level, catalog.maxLevel) && ship.level >= 1
            && catalog.parts.every(({ id }) => inRange(ship.upgrades?.[id], catalog.maxPartLevel)));
    });
}

const inRange = (value: unknown, max: number) => Number.isInteger(value) && (value as number) >= 0 && (value as number) <= max;

export const shipDesign = (catalog: Catalog, ship: ShipConfig) => catalog.ships.find(({ id }) => id === ship.designId) as ShipDesign;
export const weaponDesign = (catalog: Catalog, ship: ShipConfig) => catalog.weapons.find(({ id }) => id === ship.weaponId) as WeaponDesign;

/** A ship as the simulator's endpoints take it. */
export const shipRequest = ({ name, designId, weaponId, enhancement, level, upgrades }: ShipConfig) => ({ name, designId, weaponId, enhancement, level, upgrades });

/** The simulator's start request (CombatSimulatorController::store). */
export function battleRequest(config: BattleConfig) {
    return {
        bossId: config.bossId,
        skillIds: config.skills,
        factionSkillId: config.factionSkillId,
        player: config.player.map(shipRequest),
        enemy: config.bossId === null ? config.enemy.map(shipRequest) : null,
    };
}
