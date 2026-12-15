export type Targeting = 'single-target' | 'distinct-targets' | 'random-targets' | 'all-enemies';

export interface Weapon {
    id: number;
    designId: string;
    name: string;
    rarity: string;
    enhancement: number;
    /** Type base damage after the rarity multiplier and enhancement bonus. */
    baseDamage: number;
    accuracy: number;
    targeting: Targeting;
    count: number | null;
    /** Gold to reach the next enhancement level, or null at the maximum. */
    enhancementCost: number | null;
    /** Base damage after the next enhancement level, or null at the maximum. */
    nextBaseDamage: number | null;
    /** The ship carrying this weapon, or null when it is in the inventory. */
    shipId: number | null;
}

export const rarities = ['common', 'uncommon', 'rare', 'epic', 'legendary'] as const;
export type Rarity = (typeof rarities)[number];

export interface FoundryDesign {
    id: string;
    name: string;
    /** Base damage at common rarity and +0. */
    baseDamage: number;
    accuracy: number;
    targeting: Targeting;
    count: number | null;
    prices: Record<Rarity, number>;
}

export interface FoundryRarity {
    rarity: Rarity;
    damageMultiplier: number;
    /** Whether progression has opened this rarity for purchase. */
    available: boolean;
    /** Name of the sea that unlocks this rarity. */
    unlockSea: string;
}

export interface Foundry {
    designs: FoundryDesign[];
    rarities: FoundryRarity[];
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
