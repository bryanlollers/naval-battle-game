import { WeaponIcon } from './WeaponIcon';
import { weaponLabel, type Weapon } from './weaponData';
import { Tooltip } from './Tooltip';

interface WeaponGridProps {
    id: string;
    title: string;
    weapons: Weapon[];
    capacity: number;
    selectedId: number | undefined;
    onSelect: (weaponId: number) => void;
    holderName?: (weapon: Weapon) => string | undefined;
    isMuted?: (weapon: Weapon) => boolean;
    isDisabled?: (weapon: Weapon) => boolean;
}

export function WeaponGrid({ id, title, weapons, capacity, selectedId, onSelect, holderName, isMuted, isDisabled }: WeaponGridProps) {
    return <section className="grid content-start gap-3" aria-labelledby={`${id}-heading`}>
        <h3 id={`${id}-heading`} className="flex justify-between text-sm font-semibold uppercase tracking-wider text-gold">
            {title}<span className="text-muted">{weapons.length} / {capacity}</span>
        </h3>
        <ul className="grid grid-cols-5 gap-2 sm:grid-cols-10" aria-label={`${title} weapons`}>
            {Array.from({ length: Math.max(capacity, weapons.length) }, (_, index) => {
                const weapon = weapons[index];
                const name = weapon && weaponLabel(weapon.name, weapon.enhancement);
                const holder = weapon && holderName?.(weapon);
                const disabled = weapon !== undefined && isDisabled?.(weapon) === true;
                return <li key={weapon?.id ?? `empty-${index}`} className="aspect-square">
                    {weapon ? <Tooltip label={holder ? `${name} · on ${holder}` : name} className="flex size-full"><button type="button" aria-label={holder ? `${name}, on ${holder}` : name}
                        aria-pressed={selectedId === weapon.id} disabled={disabled}
                        onClick={() => onSelect(weapon.id)}
                        className="relative grid size-full cursor-pointer place-items-center rounded-md border border-line bg-deep p-1 hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10 disabled:cursor-not-allowed disabled:hover:border-line">
                        <WeaponIcon icon={weapon.icon} rarity={weapon.rarity} className={`size-full ${disabled || isMuted?.(weapon) ? 'opacity-40 grayscale' : ''}`} />
                        {holder && <span aria-hidden="true" className="absolute top-0.5 right-0.5 rounded-sm bg-gold px-1 text-[0.6rem] font-bold leading-tight text-deep">E</span>}
                    </button></Tooltip> : <div aria-hidden="true" className="size-full rounded-md border border-line/50 bg-deep/50" />}
                </li>;
            })}
        </ul>
    </section>;
}
