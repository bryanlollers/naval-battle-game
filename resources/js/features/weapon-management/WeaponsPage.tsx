import { WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Select } from '../../shared/Select';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { targetingLabel } from '../../shared/weaponData';
import type { Weapon } from '../../shared/weaponData';

interface WeaponShip {
    id: number;
    name: string;
    faction: string;
    type: string;
}

interface Props {
    ships: WeaponShip[];
    weapons: Weapon[];
    /** Ships at sea (in battle or away on salvage), by id, with the reason: their weapons cannot change. */
    locked: ReadonlyMap<number, string>;
    onEquip: (shipId: number, weaponId: number) => Promise<void>;
    /** Open this weapon's enhancement in the Foundry. */
    onUpgrade: (weaponId: number) => void;
}

export function WeaponsPage({ ships, weapons, locked, onEquip, onUpgrade }: Props) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = weapons.find((weapon) => weapon.id === selectedId) ?? weapons[0];

    return <Panel>
        {selected ? <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <ul className="grid content-start gap-2" aria-label="Owned weapons">
                {weapons.map((weapon) => {
                    const holder = ships.find((ship) => ship.id === weapon.shipId);
                    return <li key={weapon.id}>
                        <button type="button" aria-pressed={selected.id === weapon.id} onClick={() => setSelectedId(weapon.id)}
                            className="flex w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                            <WeaponIcon icon={weapon.icon} className="h-10 w-12 shrink-0" />
                            <span className="grid min-w-0 gap-0.5">
                                <strong className="wrap-anywhere"><WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={weapon.enhancement} /></strong>
                                <span className="text-xs capitalize text-muted">{weapon.rarity}</span>
                                <span className="text-xs text-muted wrap-anywhere">{holder ? `On ${holder.name}` : 'In inventory'}</span>
                            </span>
                        </button>
                    </li>;
                })}
            </ul>
            <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <WeaponDetails key={selected.id} weapon={selected} ships={ships} locked={locked} onEquip={onEquip} onUpgrade={() => onUpgrade(selected.id)} />
            </div>
        </div> : <p className="text-muted">No owned weapons.</p>}
    </Panel>;
}

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

function WeaponDetails({ weapon, ships, locked, onEquip, onUpgrade }: { weapon: Weapon; ships: WeaponShip[]; locked: ReadonlyMap<number, string>; onEquip: Props['onEquip']; onUpgrade: () => void }) {
    const [target, setTarget] = useState('');
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const holder = ships.find((ship) => ship.id === weapon.shipId);
    // A ship at sea cannot change weapons: neither the holder nor the ship receiving this weapon.
    const holderLock = weapon.shipId === null ? undefined : locked.get(weapon.shipId);
    const candidates = ships.filter((ship) => ship.id !== weapon.shipId && !locked.has(ship.id));

    async function equip(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const ship = candidates.find((entry) => entry.id === Number(target));
        if (!ship) return;
        setPending(true);
        setError('');

        try {
            await onEquip(ship.id, weapon.id);
            setTarget('');
            showNotice(`${weapon.name} equipped on ${ship.name}.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <WeaponIcon icon={weapon.icon} className="h-32 w-40" />
            <div className="min-w-0">
                <p className="text-sm capitalize text-muted">{weapon.rarity}</p>
                <h3 className="text-xl font-bold wrap-anywhere"><WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={weapon.enhancement} /></h3>
            </div>
        </div>
        <h4 className={sectionHeading}>Weapon Stats</h4>
        <Details columns items={[
            ['Base damage', weapon.baseDamage],
            ['Accuracy', `${weapon.accuracy}%`],
            ['Targeting', targetingLabel(weapon)],
        ]} />
        <h4 className={sectionHeading}>Equipped On</h4>
        {holder ? <div className="flex items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-sm">
            <ShipPortrait faction={holder.faction} type={holder.type} className="w-10 shrink-0" />
            <span><strong>{holder.name}</strong>{holderLock && <span className="text-gold"> · {holderLock.toLowerCase()}</span>}</span>
        </div> : <p className="text-sm text-muted">In inventory</p>}
        {!holderLock && candidates.length > 0 && <form className="flex flex-wrap items-end gap-2" onSubmit={equip}>
            <label className="grid min-w-48 flex-1 gap-1 text-sm font-medium">Equip on
                <Select value={target} disabled={pending} placeholder="Choose a ship" onChange={(value) => { setTarget(value); }}
                    options={candidates.map((ship) => ({ value: String(ship.id), label: ship.name }))} />
            </label>
            <Button type="submit" variant="primary" disabled={pending || !target}><SwapLabel current={pending ? 'Equipping…' : 'Equip'} labels={['Equip', 'Equipping…']} /></Button>
        </form>}
        {error && <ErrorText>{error}</ErrorText>}
        <Button className="justify-self-end" disabled={holderLock !== undefined} onClick={onUpgrade}>Upgrade in Foundry</Button>
    </>;
}
