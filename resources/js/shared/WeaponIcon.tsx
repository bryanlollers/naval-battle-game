import { LoadingImage } from './imageLoading';

export const weaponIconUrl = (icon: string) => `/assets/weapons/${icon}.webp`;

/** Sprite of a weapon, from public/assets/weapons/<icon>.webp. The API resolves each design's icon, usually its type's. Decorative: the weapon's name is always shown beside it. */
export function WeaponIcon({ icon, className = '' }: { icon: string; className?: string }) {
    return <LoadingImage src={weaponIconUrl(icon)} className={className} imageClassName="absolute inset-0 object-contain" />;
}
