/** Sprite of a weapon type, from public/weapons/<design id>.webp. Decorative: the weapon's name is always shown beside it. */
export function WeaponIcon({ designId, className = '' }: { designId: string; className?: string }) {
    return <img src={`/weapons/${designId}.webp`} alt="" aria-hidden="true" draggable={false} className={`object-contain ${className}`} />;
}
