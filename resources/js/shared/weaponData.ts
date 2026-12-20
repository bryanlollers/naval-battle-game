export type Targeting = 'single-target' | 'distinct-targets' | 'random-targets' | 'all-enemies';

export const rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary'] as const;
export type Rarity = (typeof rarities)[number];

export function weaponLabel(name: string, enhancement = 0): string {
    return enhancement > 0 ? `+${enhancement} ${name}` : name;
}

/** A catalog weapon design: a weapon type at a fixed rarity, with the type's mechanics. */
export interface WeaponDesignInfo {
    designId: string;
    name: string;
    typeId: string;
    rarity: Rarity;
    /** Icon file name under public/assets/weapons, inherited from the type unless the design has its own. */
    icon: string;
    accuracy: number;
    targeting: Targeting;
    count: number | null;
}

export interface Weapon extends WeaponDesignInfo {
    id: number;
    enhancement: number;
    /** Type base damage after the design's rarity multiplier and the enhancement bonus. */
    baseDamage: number;
    /** Gold to reach the next enhancement level, or null at the maximum. */
    enhancementCost: number | null;
    /** Base damage after the next enhancement level, or null at the maximum. */
    nextBaseDamage: number | null;
    sellPrice: number;
    /** The ship carrying this weapon, or null when it is in the inventory. */
    shipId: number | null;
    stashed: boolean;
}

export interface FoundryDesign extends WeaponDesignInfo {
    /** Base damage at +0. */
    baseDamage: number;
    price: number;
}

export interface Foundry {
    types: { id: string; name: string }[];
    /** Only the designs whose rarity progression has unlocked. */
    designs: FoundryDesign[];
    maxEnhancement: number;
}

export function targetingLabel({ targeting, count }: Pick<Weapon, 'targeting' | 'count'>): string {
    switch (targeting) {
        case 'single-target':
            return count === 1 ? 'Single target' : `Single target, ${count} hits`;
        case 'distinct-targets':
            return `Up to ${count} targets`;
        case 'random-targets':
            return count === 1 ? 'Random target' : `${count} random hits`;
        case 'all-enemies':
            return 'All enemies';
    }
}
