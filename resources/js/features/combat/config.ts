import { backgrounds } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import type { Catalog, ShipDesign, ShipStats, WeaponDesign } from './catalog';

export type Side = 'player' | 'enemy';

/** One configured ship: its design, weapon and part upgrades. Its placement follows from its order in the fleet. */
export interface ShipConfig {
    key: string;
    name: string;
    designId: string;
    /** A weapon design id; the design fixes the weapon's rarity. */
    weaponId: string;
    enhancement: number;
    /** Part upgrade levels keyed by part id (hull, armor-plating, ...). */
    upgrades: Record<string, number>;
}

export interface BattleConfig {
    background: BackgroundId;
    player: ShipConfig[];
    enemy: ShipConfig[];
    /** Each side's skill loadout: distinct skill ids, shared by the whole fleet. */
    skills: Record<Side, string[]>;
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
        { key: 'p1', name: 'Sea Wren', designId: 'royal-lion-armada-sloop', weaponId: 'standard-cannon', enhancement: 0, upgrades: { ...noUpgrades } },
        { key: 'p2', name: 'Blue Heron', designId: 'royal-lion-armada-brig', weaponId: 'standard-cannon', enhancement: 0, upgrades: { ...noUpgrades } },
        { key: 'p3', name: 'Ironhawk', designId: 'royal-lion-armada-frigate', weaponId: 'standard-cannon', enhancement: 0, upgrades: { ...noUpgrades } },
    ],
    enemy: [
        { key: 'e1', name: 'The Red Sovereign', designId: 'crimson-corsairs-galleon', weaponId: 'ironfang', enhancement: 5, upgrades: { ...noUpgrades, hull: 10, 'armor-plating': 5 } },
    ],
    skills: { player: ['full-broadside', 'rapid-reload', 'defensive-formation'], enemy: [] },
};

const storageKey = 'naval-battle:combat-config';

/** The saved configuration, or the default when nothing valid is saved. */
export function loadConfig(catalog: Catalog): BattleConfig {
    try {
        const saved = JSON.parse(localStorage.getItem(storageKey) ?? 'null') as BattleConfig | null;
        const config = saved && upgradeLegacyWeapons(saved, catalog);
        if (config && isValid(config, catalog)) return config;
    } catch {
        // Ignore unreadable storage and fall back to the default.
    }
    return defaultConfig;
}

/**
 * Configurations saved before weapons had fixed rarities stored a weapon type id with a separate rarity. Replace each
 * such pair with the design of that type and rarity; ships already naming a design pass through unchanged.
 */
export function upgradeLegacyWeapons(config: BattleConfig, catalog: Catalog): BattleConfig {
    const upgrade = (fleet: unknown) => (Array.isArray(fleet) ? fleet.map((ship: ShipConfig & { rarity?: unknown }) => {
        if (!ship || typeof ship !== 'object' || !('rarity' in ship)) return ship;
        const { rarity, ...rest } = ship;
        const design = catalog.weapons.find((weapon) => weapon.typeId === ship.weaponId && weapon.rarity === rarity);
        return { ...rest, weaponId: design?.id ?? ship.weaponId };
    }) : fleet) as ShipConfig[];
    return { ...config, player: upgrade(config.player), enemy: upgrade(config.enemy) };
}

export function saveConfig(config: BattleConfig): void {
    localStorage.setItem(storageKey, JSON.stringify(config));
}

export function isValid(config: BattleConfig, catalog: Catalog): boolean {
    if (!backgrounds.includes(config.background)) return false;
    const validLoadout = (ids: unknown) => Array.isArray(ids) && ids.length <= maxLoadoutSkills && new Set(ids).size === ids.length
        && ids.every((id) => catalog.skills.some((skill) => skill.id === id));
    if (!validLoadout(config.skills?.player) || !validLoadout(config.skills?.enemy)) return false;
    return (['player', 'enemy'] as const).every((side) => {
        const fleet = config[side];
        if (!Array.isArray(fleet) || fleet.length < 1 || fleet.length > maxFleetSize) return false;
        return fleet.every((ship) => typeof ship.name === 'string' && ship.name.trim() !== ''
            && catalog.ships.some(({ id }) => id === ship.designId)
            && catalog.weapons.some(({ id }) => id === ship.weaponId)
            && inRange(ship.enhancement, catalog.maxEnhancement)
            && catalog.parts.every(({ id }) => inRange(ship.upgrades?.[id], catalog.maxPartLevel)));
    });
}

const inRange = (value: unknown, max: number) => Number.isInteger(value) && (value as number) >= 0 && (value as number) <= max;

export const shipDesign = (catalog: Catalog, ship: ShipConfig) => catalog.ships.find(({ id }) => id === ship.designId) as ShipDesign;
export const weaponDesign = (catalog: Catalog, ship: ShipConfig) => catalog.weapons.find(({ id }) => id === ship.weaponId) as WeaponDesign;

/** Base stats with part upgrades applied, rounded like the backend (ShipUpgrades::applyTo). */
export function upgradedStats(catalog: Catalog, ship: ShipConfig): ShipStats {
    const stats = { ...shipDesign(catalog, ship).baseStats };
    for (const part of catalog.parts) {
        const level = ship.upgrades[part.id] ?? 0;
        stats[part.stat] = Math.round(stats[part.stat] * (100 + level * part.bonusPercentPerLevel) / 100);
    }
    return stats;
}

/** Weapon base damage per hit: reference × type damage% × design rarity × (1 + enhancement × 5%), like WeaponDesign::baseDamage. */
export function weaponDamage(catalog: Catalog, ship: ShipConfig): number {
    const weapon = weaponDesign(catalog, ship);
    const rarity = catalog.rarities.find(({ id }) => id === weapon.rarity)!;
    return catalog.referenceDamage * weapon.damagePercent / 100 * rarity.damageMultiplier
        * (1 + ship.enhancement * catalog.enhancementDamagePercentPerLevel / 100);
}
