import type { Rarity } from './weaponData';

/** Text color of each rarity. The single source of rarity colors: weapons never get colors of their own. */
export const rarityText: Record<Rarity, string> = {
    common: 'text-rarity-common',
    uncommon: 'text-rarity-uncommon',
    rare: 'text-rarity-rare',
    epic: 'text-rarity-epic',
    legendary: 'text-rarity-legendary',
};

/** A weapon's name, with its enhancement suffix when given, in its rarity's color. The rarity is also announced to screen readers. */
export function WeaponName({ name, rarity, enhancement, className = '' }: { name: string; rarity: Rarity; enhancement?: number; className?: string }) {
    return <span className={`${rarityText[rarity]} ${className}`}>
        {name}{enhancement !== undefined && enhancement > 0 && ` +${enhancement}`}
        <span className="sr-only"> ({rarity})</span>
    </span>;
}
