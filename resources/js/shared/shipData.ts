import type { Weapon } from './weaponData';

export const stats = [
    ['hullPoints', 'Hull points'], ['attack', 'Attack'], ['defense', 'Defense'],
    ['accuracy', 'Accuracy', '%'], ['evasion', 'Evasion', '%'], ['speed', 'Speed'],
    ['criticalChance', 'Critical chance', '%'], ['criticalDamage', 'Critical damage', '%'],
    ['criticalResistance', 'Critical resistance', '%'],
] as const;

/** [upgrades key, label, API part value, stat the part improves] */
export const parts = [
    ['hull', 'Hull', 'hull', 'hullPoints'], ['armorPlating', 'Armor Plating', 'armor-plating', 'defense'],
    ['rudder', 'Rudder', 'rudder', 'evasion'], ['sails', 'Sails', 'sails', 'speed'],
    ['bulkheads', 'Bulkheads', 'bulkheads', 'criticalResistance'],
] as const;

export type ShipStats = Record<(typeof stats)[number][0], number>;

export interface Ship {
    id: number;
    name: string;
    type: string;
    faction: string;
    stats: ShipStats;
    upgradedStats: ShipStats;
    upgrades: Record<(typeof parts)[number][0], number>;
    /** Gold to raise each part (keyed by API part value) to its next level, or null at the maximum. */
    upgradeCosts: Record<(typeof parts)[number][2], number | null>;
    weapon: Pick<Weapon, 'name' | 'rarity' | 'enhancement'>;
    /** ISO time the ship leaves construction. Until then it cannot join the fleet, be upgraded or change weapons. */
    completesAt: string;
    /** Destroyed in battle: under repair until completesAt, and cannot sail into battle or salvage until then. */
    repair: { startedAt: string; completesAt: string } | null;
}

export const isBuilt = (ship: Ship, now: number) => Date.parse(ship.completesAt) <= now;

export const isUnderRepair = (ship: Pick<Ship, 'repair'>, now: number) => ship.repair !== null && Date.parse(ship.repair.completesAt) > now;

export interface ShipyardDesign {
    type: string;
    faction: string;
    name: string;
    role: string;
    /** Gold cost to build. */
    cost: number;
    buildHours: number;
    description: string;
    stats: ShipStats;
}

export interface Shipyard {
    designs: ShipyardDesign[];
    maxUpgradeLevel: number;
    /** Percent bonus per level, keyed by API part value. */
    upgradeBonusPercent: Record<(typeof parts)[number][2], number>;
}
