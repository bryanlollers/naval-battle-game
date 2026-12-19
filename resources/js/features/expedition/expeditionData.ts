import type { Allocations, Mastery, StatKey } from '../../shared/masteryData';
import type { ShipStats } from '../../shared/shipData';
import type { Rarity } from '../../shared/weaponData';

export type NodeType = 'battle' | 'elite' | 'repair' | 'boss' | 'treasure' | 'event' | 'shop';
export type EventOutcome = 'windfall' | 'storm' | 'salvage';
export type NodeState = 'locked' | 'available' | 'active' | 'completed' | 'bypassed';
export type RunStatus = 'active' | 'lost' | 'abandoned';
export type RewardKind = 'recruit' | 'weapon' | 'enhancement' | 'part-upgrade' | 'skill' | 'hull-recovery';
export type PartId = 'hull' | 'armor-plating' | 'rudder' | 'sails' | 'bulkheads';

export type UpgradeId = PartId | 'weapon-enhancement';

export interface ConstructionShip {
    shipType: string;
    role: string;
    cost: number;
    stats: Record<PartId, number> | null;
}

export interface FleetConstruction {
    shipPointBudget: number;
    minShips: number;
    upgradePoints: number;
    upgradeCap: number;
    unusedShipPointCurrency: number;
    currency: number;
    fullFleetCurrency: number;
    ships: ConstructionShip[];
    weapons: string[];
    skills: string[];
}

export interface RewardChoice {
    id: string;
    kind: RewardKind;
    shipType?: string;
    weaponDesignId?: string;
    enhancement?: number;
    amount?: number;
    part?: PartId;
    skillId?: string;
    percent?: number;
    price?: number;
    sold?: boolean;
}

export type VoyagePhase = 'fleet-assembly' | 'build-development' | 'build-validation' | 'endgame' | 'survival' | 'nightmare' | 'infinite-abyss';

export type EnemyBonusStat = 'hullPercent' | 'attackPercent' | 'defensePercent' | 'accuracy' | 'evasion' | 'criticalChance' | 'criticalDamage' | 'speed';

export interface EnemyBonusEffect {
    id: string;
    kind: 'specialization' | 'modifier';
    effects: Partial<Record<EnemyBonusStat, number>>;
}

export interface Encounter {
    name: string | null;
    ships: number | null;
    specialization: string | null;
    modifiers: string[];
    bonusEffects: EnemyBonusEffect[];
}

export const phaseLabels: Record<VoyagePhase, string> = {
    'fleet-assembly': 'Fleet Assembly',
    'build-development': 'Build Development',
    'build-validation': 'Build Validation',
    endgame: 'Endgame',
    survival: 'Survival',
    nightmare: 'Nightmare',
    'infinite-abyss': 'Infinite Abyss',
};

export const enemyBonusLabels: Record<string, string> = {
    fortress: 'Fortress',
    assassin: 'Assassin',
    phantom: 'Phantom',
    artillery: 'Artillery',
    hunter: 'Hunter',
    vanguard: 'Vanguard',
    'reinforced-hull': 'Reinforced Hull',
    'armor-plating': 'Armor Plating',
    sharpshooter: 'Sharpshooter',
    'deadly-volley': 'Deadly Volley',
    'veteran-crew': 'Veteran Crew',
    ruthless: 'Ruthless',
};

const enemyStatLabels: Record<EnemyBonusStat, [string, string]> = {
    hullPercent: ['Hull', '%'],
    attackPercent: ['Ship Attack', '%'],
    defensePercent: ['Defense', '%'],
    accuracy: ['Accuracy', '%'],
    evasion: ['Evasion', '%'],
    criticalChance: ['Critical Chance', '%'],
    criticalDamage: ['Critical Damage', '%'],
    speed: ['Speed', ''],
};

export function enemyEffectLines(effects: EnemyBonusEffect['effects']): string[] {
    return (Object.entries(effects) as [EnemyBonusStat, number][]).map(([stat, value]) => `+${value}${enemyStatLabels[stat][1]} ${enemyStatLabels[stat][0]}`);
}

export interface ExpeditionNode {
    key: string;
    layer: number;
    row: number;
    type: NodeType;
    nextKeys: string[];
    state: NodeState;
    encounter: Encounter | null;
    event: { outcome: EventOutcome; percent?: number } | null;
    offer: { choices: RewardChoice[]; resolved: boolean; choiceId?: string | null } | null;
    currencyReward: number;
}

export interface ExpeditionShip {
    id: number;
    designId: string;
    shipType: string;
    name: string;
    position: number | null;
    hull: number;
    maxHull: number;
    stats: ShipStats;
    sunk: boolean;
    upgrades: Record<PartId, number>;
    weaponDesignId: string;
    weaponEnhancement: number;
}

export interface ExpeditionWeapon {
    id: number;
    designId: string;
    enhancement: number;
}

export interface Expedition {
    id: number;
    status: RunStatus;
    faction: string;
    level: number;
    upgradePoints: number;
    currency: number;
    act: number;
    phase: VoyagePhase;
    battlesWon: number;
    currentNodeKey: string | null;
    learnedSkills: string[];
    equippedSkills: string[];
    activeBattleId: number | null;
    mastery: Pick<Mastery, 'perPoint' | 'caps'> & { allocations: Allocations; bonuses: Allocations; maxPointsPerStat: number; nextPointsPerStat: number; nextPointsAct: number };
    finishedAt: string | null;
    ships: ExpeditionShip[];
    weapons: ExpeditionWeapon[];
    nodes: ExpeditionNode[];
}

export interface WeaponInfo {
    name: string;
    rarity: Rarity;
    type: string;
    icon: string;
    targeting: string;
    baseDamage: number;
}

export interface ExpeditionState {
    construction: FleetConstruction;
    maxUpgradeLevel: number;
    maxEnhancement: number;
    enhancementDamagePercent: number;
    partBonusPercent: Record<PartId, number>;
    faction: string;
    maxShips: number;
    inventoryLimit: number;
    repairPercent: number;
    fleetRepairPercent: number;
    weapons: Record<string, WeaponInfo>;
    skills: Record<string, { name: string; description: string; requiredTargeting: string | null }>;
    factionSkillId: string | null;
    expedition: Expedition | null;
}

export const nodeLabels: Record<NodeType, string> = {
    battle: 'Battle',
    elite: 'Elite Battle',
    repair: 'Repair Harbor',
    boss: 'Act Boss',
    treasure: 'Treasure',
    event: 'Uncharted Waters',
    shop: 'Trading Post',
};

export const partLabels: Record<PartId, string> = {
    hull: 'Hull',
    'armor-plating': 'Armor Plating',
    rudder: 'Rudder',
    sails: 'Sails',
    bulkheads: 'Bulkheads',
};

export const partIds = Object.keys(partLabels) as PartId[];

export const upgradeLabels: Record<UpgradeId, string> = { ...partLabels, 'weapon-enhancement': 'Weapon Enhancement' };

export const upgradeIds = Object.keys(upgradeLabels) as UpgradeId[];

export const partStatLabels: Record<PartId, string> = {
    hull: 'Hull points',
    'armor-plating': 'Defense',
    rudder: 'Evasion',
    sails: 'Speed',
    bulkheads: 'Critical resistance',
};

export const partStatKeys: Record<PartId, StatKey> = {
    hull: 'hullPoints',
    'armor-plating': 'defense',
    rudder: 'evasion',
    sails: 'speed',
    bulkheads: 'criticalResistance',
};

export const upgradedStat = (base: number, level: number, percent: number) => Math.round(base * (100 + level * percent) / 100);

export const skillSupported = (requiredTargeting: string | null, weaponIds: string[], state: ExpeditionState) =>
    requiredTargeting === null || weaponIds.some((id) => state.weapons[id]?.targeting === requiredTargeting);

export const shipTypeLabel = (type: string) => type.charAt(0).toUpperCase() + type.slice(1);

export const afloat = (expedition: Expedition) => expedition.ships.filter((ship) => !ship.sunk);

export const currentNode = (expedition: Expedition) => expedition.nodes.find((node) => node.key === expedition.currentNodeKey) ?? null;

export function describeChoice(choice: RewardChoice, state: ExpeditionState): { title: string; detail: string } {
    switch (choice.kind) {
        case 'recruit': {
            const weapon = state.weapons[choice.weaponDesignId ?? ''];
            return { title: `Recruit a ${shipTypeLabel(choice.shipType ?? '')}`, detail: `A new ship joins at full hull with ${weapon ? `a ${weapon.name}` : 'its own weapon'}.` };
        }
        case 'weapon': {
            const weapon = state.weapons[choice.weaponDesignId ?? ''];
            const enhanced = choice.enhancement ? `, already enhanced to +${choice.enhancement}` : '';
            return { title: `${weapon?.name ?? 'Weapon'}${choice.enhancement ? ` +${choice.enhancement}` : ''}`, detail: `${/^[aeiou]/i.test(weapon?.rarity ?? '') ? 'An' : 'A'} ${weapon?.rarity ?? ''} ${weapon?.type ?? 'weapon'}${enhanced}, for the hold or a ship.` };
        }
        case 'enhancement':
            return { title: 'Weapon Enhancement', detail: `+${choice.amount ?? 1} enhancement for one ship's weapon.` };
        case 'part-upgrade':
            return { title: `${partLabels[choice.part ?? 'hull']} Upgrade`, detail: `+1 ${partLabels[choice.part ?? 'hull']} for one ship.` };
        case 'skill': {
            const skill = state.skills[choice.skillId ?? ''];
            return { title: skill?.name ?? 'Skill', detail: skill?.description ?? '' };
        }
        case 'hull-recovery':
            return { title: 'Hull Recovery', detail: `Every ship afloat recovers ${choice.percent ?? 0}% of its maximum hull.` };
    }
}
