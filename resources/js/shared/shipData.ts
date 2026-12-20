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

export const upgradedStat = (base: number, level: number, gain: number) => base + level * gain;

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
    /** The day the ship leaves construction. Until then it cannot join the fleet, be upgraded or change weapons. */
    completesOnDay: number;
    sellPrice: number;
}

export const isBuilt = (ship: Pick<Ship, 'completesOnDay'>, currentDay: number) => currentDay >= ship.completesOnDay;

interface ShipyardDesignBase {
    type: string;
    name: string;
    role: string;
    cost: number;
    buildDays: number;
    description: string;
}

export interface CombatShipDesign extends ShipyardDesignBase {
    category: 'combat';
    faction: string;
    stats: ShipStats;
}

export interface SalvageShipDesign extends ShipyardDesignBase {
    category: 'salvage';
    goldMultiplier: number;
}

export type ShipyardDesign = CombatShipDesign | SalvageShipDesign;

export const isCombatDesign = (design: ShipyardDesign): design is CombatShipDesign => design.category === 'combat';

export interface Shipyard {
    designs: ShipyardDesign[];
    maxUpgradeLevel: number;
    /** Percent bonus per level, keyed by API part value. */
    partGains: Record<string, Record<(typeof parts)[number][2], number>>;
}
