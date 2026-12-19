import type { ShipStats } from './shipData';

export type StatKey = keyof ShipStats;

export type MasteryShipType = 'sloop' | 'brig' | 'frigate' | 'galleon';

export const masteryShipTypes: MasteryShipType[] = ['sloop', 'brig', 'frigate', 'galleon'];

export type Allocations = Record<StatKey, number>;

export type MasteryDraft = Record<MasteryShipType, Allocations>;

export interface ShipTypeMastery {
    type: MasteryShipType;
    allocations: Allocations;
    bonuses: Allocations;
    allocated: number;
    resetCost: number;
}

export interface Mastery {
    earned: number;
    allocated: number;
    available: number;
    resetCost: number;
    perPoint: Allocations;
    maxPerStat: number;
    caps: Partial<Record<StatKey, number>>;
    shipTypes: ShipTypeMastery[];
}

export type CapWarning = 'none' | 'partial' | 'wasted';

const noBonuses: Allocations = { hullPoints: 0, attack: 0, defense: 0, accuracy: 0, evasion: 0, speed: 0, criticalChance: 0, criticalDamage: 0, criticalResistance: 0 };

export function masteryFor(mastery: Pick<Mastery, 'shipTypes'>, type: string): ShipTypeMastery {
    return mastery.shipTypes.find((entry) => entry.type === type)
        ?? { type: type as MasteryShipType, allocations: noBonuses, bonuses: noBonuses, allocated: 0, resetCost: 0 };
}

export function draftOf(mastery: Pick<Mastery, 'shipTypes'>): MasteryDraft {
    return Object.fromEntries(masteryShipTypes.map((type) => [type, masteryFor(mastery, type).allocations])) as MasteryDraft;
}

export function bonusesOf(mastery: Pick<Mastery, 'perPoint'>, allocations: Allocations): Allocations {
    return Object.fromEntries(Object.entries(allocations).map(([stat, points]) => [stat, points * mastery.perPoint[stat as StatKey]])) as Allocations;
}

export function allocatedTotal(allocations: Allocations) {
    return Object.values(allocations).reduce((sum, points) => sum + points, 0);
}

export function draftTotal(draft: MasteryDraft) {
    return masteryShipTypes.reduce((sum, type) => sum + allocatedTotal(draft[type]), 0);
}

export function capped(value: number, cap: number | undefined) {
    return cap === undefined ? value : Math.min(value, cap);
}

export function capWarning(stat: StatKey, mastery: Pick<Mastery, 'perPoint' | 'caps'>, saved: Allocations, draft: Allocations, upgradedStats: ShipStats[]): CapWarning {
    const cap = mastery.caps[stat];
    if (cap === undefined || draft[stat] <= saved[stat] || upgradedStats.length === 0) return 'none';
    const savedBonus = saved[stat] * mastery.perPoint[stat];
    const proposed = draft[stat] * mastery.perPoint[stat];
    if (upgradedStats.every((stats) => stats[stat] + savedBonus >= cap)) return 'wasted';
    if (upgradedStats.some((stats) => stats[stat] + proposed > cap)) return 'partial';
    return 'none';
}
