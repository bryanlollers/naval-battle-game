import { WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Select } from '../../shared/Select';
import { Button, Details, ErrorText, Panel, insetPanel, woodTexture } from '../../shared/ui';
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
    return <Panel>
        <p className="mb-4 text-sm text-muted">Every ship carries exactly one weapon. Equipping a weapon that another ship carries swaps their weapons; otherwise the replaced weapon returns to your inventory.</p>
        <ul className="grid gap-4" aria-label="Owned weapons">
            {weapons.map((weapon) => <li key={weapon.id}>
                <WeaponCard weapon={weapon} ships={ships} locked={locked} onEquip={onEquip} onUpgrade={() => onUpgrade(weapon.id)} />
            </li>)}
        </ul>
    </Panel>;
}

function WeaponCard({ weapon, ships, locked, onEquip, onUpgrade }: { weapon: Weapon; ships: WeaponShip[]; locked: ReadonlyMap<number, string>; onEquip: Props['onEquip']; onUpgrade: () => void }) {
    const [target, setTarget] = useState('');
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const holder = ships.find((ship) => ship.id === weapon.shipId);
    // A ship at sea cannot change weapons: neither the holder nor the ship receiving this weapon.
    const holderLock = weapon.shipId === null ? undefined : locked.get(weapon.shipId);
    const candidates = ships.filter((ship) => ship.id !== weapon.shipId && !locked.has(ship.id));
    const headingId = `weapon-${weapon.id}`;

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

    return <section className={`grid gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`} aria-labelledby={headingId}>
        <div className="flex flex-wrap items-center gap-3">
            <WeaponIcon icon={weapon.icon} className="h-16 w-20 shrink-0" />
            <div className="grid flex-1 gap-0.5">
                <h3 id={headingId} className="text-lg font-bold"><WeaponName name={weapon.name} rarity={weapon.rarity} enhancement={weapon.enhancement} /></h3>
                <span className="text-sm capitalize text-muted">{weapon.rarity}</span>
            </div>
            <Button disabled={holderLock !== undefined} onClick={onUpgrade}>Upgrade in Foundry</Button>
        </div>
        <Details columns items={[
            ['Base damage', weapon.baseDamage],
            ['Accuracy', `${weapon.accuracy}%`],
            ['Targeting', targetingLabel(weapon)],
        ]} />
        {holder ? <div className="flex items-center gap-3 text-sm">
            <ShipPortrait faction={holder.faction} type={holder.type} className="w-10 shrink-0" />
            <span>Equipped on <strong>{holder.name}</strong>{holderLock && <span className="text-gold"> · {holderLock.toLowerCase()}</span>}</span>
        </div> : <p className="text-sm text-muted">In inventory</p>}
        {!holderLock && candidates.length > 0 && <form className="flex flex-wrap items-end gap-2" onSubmit={equip}>
            <label className="grid min-w-48 flex-1 gap-1 text-sm font-medium">Equip on
                <Select value={target} disabled={pending} placeholder="Choose a ship" onChange={(value) => { setTarget(value); }}
                    options={candidates.map((ship) => ({ value: String(ship.id), label: ship.name }))} />
            </label>
            <Button type="submit" variant="primary" disabled={pending || !target}>{pending ? 'Equipping…' : 'Equip'}</Button>
        </form>}
        {error && <ErrorText>{error}</ErrorText>}
    </section>;
}
