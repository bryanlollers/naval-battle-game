/** Sprite of a weapon, from public/weapons/<icon>.webp. The API resolves each design's icon, usually its type's. Decorative: the weapon's name is always shown beside it. */
export function WeaponIcon({ icon, className = '' }: { icon: string; className?: string }) {
    return <img src={`/weapons/${icon}.webp`} alt="" aria-hidden="true" draggable={false} className={`object-contain ${className}`} />;
}
