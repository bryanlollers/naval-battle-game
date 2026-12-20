import { LoadingImage } from './imageLoading';
import { rarityText } from './WeaponName';
import type { Rarity } from './weaponData';

export const weaponIconUrl = (icon: string) => `/assets/weapons/${icon}.webp`;

/** Sprite of a weapon, from public/assets/weapons/<icon>.webp. The API resolves each design's icon, usually its type's. Decorative: the weapon's name is always shown beside it. */
export function WeaponIcon({ icon, rarity, className = '' }: { icon: string; rarity: Rarity; className?: string }) {
    const glow = rarity === 'common' ? '' : `${rarityText[rarity]} [filter:drop-shadow(0_0_2px_color-mix(in_srgb,currentColor_65%,transparent))_drop-shadow(0_0_6px_color-mix(in_srgb,currentColor_45%,transparent))]`;
    return <LoadingImage src={weaponIconUrl(icon)} className={className} imageClassName={`absolute inset-0 object-contain ${glow}`} />;
}
