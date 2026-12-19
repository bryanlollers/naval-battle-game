import { rarityText, WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage, request } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { RepairProgress } from '../../shared/RepairProgress';
import { SalvageProgress, type Salvage } from '../../shared/salvage';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { Select } from '../../shared/Select';
import type { Weapon } from '../../shared/weaponData';
import { isBuilt, isUnderRepair, parts, stats } from '../../shared/shipData';
import { buildHoursOf, ConstructionProgress } from '../../shared/ConstructionProgress';
import type { Ship } from '../../shared/shipData';
import { masteryFor, type Mastery } from '../../shared/masteryData';
import { Button, Details, ErrorText, Field, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

/** A ship's fleet trip, while the fleet is away on salvage. */
interface AwayTrip {
    fleetName: string;
    salvage: Salvage;
}

interface ShipsPageProps {
    ships: Ship[];
    /** Trips of the ships whose fleet is away on salvage, by ship id. */
    away: Record<number, AwayTrip>;
    locked: ReadonlyMap<number, string>;
    now: number;
    buildHours: { type: string; faction: string; buildHours: number }[];
    mastery: Mastery;
    onRename: (id: number, name: string) => void;
    weapons: Weapon[];
    onEquip: (shipId: number, weaponId: number) => Promise<void>;
    /** Open this ship's part upgrades in the Shipyard. */
    onUpgrade: (id: number) => void;
}

export const underConstruction = 'Under construction';

export function ShipsPage({ ships, away, locked, now, buildHours, mastery, weapons, onRename, onEquip, onUpgrade }: ShipsPageProps) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = ships.find((ship) => ship.id === selectedId) ?? ships[0];

    return <Panel>
        {selected ? <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <ul className="grid auto-rows-fr content-start gap-2 self-start" aria-label="Owned ships">
                {ships.map((ship) => <li key={ship.id}>
                    <button type="button" aria-pressed={selected.id === ship.id} onClick={() => setSelectedId(ship.id)}
                        className="flex h-full w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                        <ShipPortrait faction={ship.faction} type={ship.type}
                            className={`w-12 shrink-0 ${locked.get(ship.id) === underConstruction ? 'opacity-40 grayscale' : ''}`} />
                        <span className="grid min-w-0 gap-0.5">
                            <Tooltip label={ship.name} overflowOnly className="flex min-w-0"><strong className="truncate">{ship.name}</strong></Tooltip>
                            <span className="text-xs capitalize text-muted">{ship.type}</span>
                            {isUnderRepair(ship, now) && <span className="text-xs font-semibold text-enemy">Under repair</span>}
                            {locked.has(ship.id) && <span className="text-xs font-semibold text-gold">{locked.get(ship.id)}</span>}
                        </span>
                    </button>
                </li>)}
            </ul>
            <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <ShipDetails key={selected.id} ship={selected} buildHours={buildHoursOf(selected, buildHours)} trip={away[selected.id]} ships={ships} lockedShips={locked} locked={locked.get(selected.id)} now={now} mastery={mastery} onRename={(name) => onRename(selected.id, name)}
                    weapons={weapons} onEquip={(weaponId) => onEquip(selected.id, weaponId)}
                    onUpgrade={() => onUpgrade(selected.id)} />
            </div>
        </div> : <p className="text-muted">No owned ships.</p>}
    </Panel>;
}

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

interface ShipDetailsProps {
    ship: Ship;
    buildHours: number;
    trip: AwayTrip | undefined;
    ships: Ship[];
    lockedShips: ReadonlyMap<number, string>;
    /** Why the ship cannot be upgraded right now, if it is at sea. */
    locked: string | undefined;
    now: number;
    mastery: Mastery;
    onRename: (name: string) => void;
    weapons: Weapon[];
    onEquip: (weaponId: number) => Promise<void>;
    onUpgrade: () => void;
}

function ShipDetails({ ship, buildHours, trip, ships, lockedShips, locked, now, mastery, weapons, onRename, onEquip, onUpgrade }: ShipDetailsProps) {
    const [name, setName] = useState(ship.name);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [equipping, setEquipping] = useState(false);
    const [equipError, setEquipError] = useState('');
    const equipped = weapons.find((weapon) => weapon.shipId === ship.id);
    const [swap, setSwap] = useState<{ weapon: Weapon; holder: Ship } | null>(null);
    const holderOf = (weapon: Weapon) => ships.find((entry) => entry.id === weapon.shipId);
    const choices = [...weapons].sort((a, b) => Number(a.shipId !== ship.id) - Number(b.shipId !== ship.id)
        || Number(a.shipId !== null) - Number(b.shipId !== null));

    function weaponLabel(weapon: Weapon) {
        return weapon.name + (weapon.enhancement > 0 ? ` +${weapon.enhancement}` : '');
    }

    function describe(weapon: Weapon) {
        if (weapon.shipId === ship.id) return `Equipped · ${weapon.rarity}`;
        const holder = holderOf(weapon);
        if (!holder) return `In inventory · ${weapon.rarity}`;
        const lock = lockedShips.get(holder.id);
        return `On ${holder.name}${lock ? ` · ${lock.toLowerCase()}` : ''} · ${weapon.rarity}`;
    }

    function choose(value: string) {
        const weapon = choices.find((entry) => entry.id === Number(value));
        if (!weapon || weapon.id === equipped?.id) return;
        const holder = holderOf(weapon);
        if (holder) setSwap({ weapon, holder });
        else void equip(weapon);
    }

    async function equip(weapon: Weapon) {
        setEquipping(true);
        setEquipError('');

        try {
            await onEquip(weapon.id);
            showNotice(`${weapon.name} equipped.`);
        } catch (failure) {
            setEquipError(errorMessage(failure));
        } finally {
            setEquipping(false);
        }
    }

    async function confirmSwap(weapon: Weapon, holder: Ship) {
        await onEquip(weapon.id);
        setSwap(null);
        showNotice(`${ship.name} and ${holder.name} swapped weapons.`);
    }

    async function rename(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPending(true);
        setError('');

        try {
            const result = await request<{ name: string }>('/api/ships/' + ship.id, { method: 'PATCH', data: { name } });
            onRename(result.name);
            setName(result.name);
            showNotice('Ship renamed.');
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <div className="grid h-40 w-full place-items-center">
                <ShipPortrait faction={ship.faction} type={ship.type} className="h-full max-w-full" />
            </div>
            <div className="min-w-0">
                <p className="text-sm capitalize text-muted">{ship.type}</p>
                <h3 className="text-xl font-bold wrap-anywhere">{ship.name}</h3>
            </div>
        </div>
        {!isBuilt(ship, now) && <div className="grid gap-1">
            <ConstructionProgress ship={ship} buildHours={buildHours} now={now} />
            <p className="text-xs text-muted">Under construction: its parts and weapon cannot be changed until it is finished.</p>
        </div>}
        {ship.repair && isUnderRepair(ship, now) && <div className="grid gap-1">
            <RepairProgress ship={{ ...ship, repair: ship.repair }} now={now} />
            <p className="text-xs text-muted">Sunk in battle: it cannot sail into battle or on salvage until repairs finish.</p>
        </div>}
        {trip && <div className="grid gap-1">
            <SalvageProgress fleetName={trip.fleetName} salvage={trip.salvage} now={now}
                label={`${trip.fleetName} · Salvage at ${trip.salvage.regionName}`} />
            <p className="text-xs text-muted">Away on salvage: its parts and weapon cannot be changed until the fleet returns.</p>
        </div>}
        <form className="flex flex-wrap items-end gap-2" onSubmit={rename}>
            <div className="min-w-48 flex-1">
                <Field label="Ship name" value={name} maxLength={40} required disabled={pending}
                    onChange={(event) => { setName(event.target.value); }} />
            </div>
            <Button type="submit" disabled={pending || !name.trim() || name.trim() === ship.name}>
                <SwapLabel current={pending ? 'Saving…' : 'Rename Ship'} labels={['Rename Ship', 'Saving…']} />
            </Button>
        </form>
        {error && <ErrorText>{error}</ErrorText>}
        <h4 className={sectionHeading}>Equipped Weapon</h4>
        {locked === undefined && equipped ? <Select aria-label="Equipped weapon" value={String(equipped.id)} disabled={equipping} onChange={choose}
            options={choices.map((weapon) => ({
                value: String(weapon.id),
                label: weaponLabel(weapon),
                description: describe(weapon),
                disabled: weapon.shipId !== null && weapon.shipId !== ship.id && lockedShips.has(weapon.shipId),
                labelClassName: `font-bold ${rarityText[weapon.rarity]}`,
            }))} />
            : <p className="flex flex-wrap items-baseline justify-between gap-2 rounded-md border border-line bg-deep px-3 py-2">
                <WeaponName name={ship.weapon.name} rarity={ship.weapon.rarity} enhancement={ship.weapon.enhancement} className="font-bold" />
                <span className="text-sm capitalize text-muted">{ship.weapon.rarity}</span></p>}
        {equipError && <ErrorText>{equipError}</ErrorText>}
        {swap && equipped && <ConfirmDialog title="Swap Weapons?" confirmLabel="Swap Weapons" pendingLabel="Swapping…"
            onConfirm={() => confirmSwap(swap.weapon, swap.holder)} onClose={() => setSwap(null)}>
            <p><strong className="text-text">{weaponLabel(swap.weapon)}</strong> is equipped on another ship. This ship takes it,
                and the other ship gets <strong className="text-text">{weaponLabel(equipped)}</strong>.</p>
        </ConfirmDialog>}
        <h4 className={sectionHeading}>Ship Stats</h4>
        <Details columns items={stats.map(([key, label, unit]) => {
            const bonus = masteryFor(mastery, ship.type).bonuses[key];
            const applied = Math.max(0, Math.min(bonus, ship.stats[key] - ship.upgradedStats[key]));
            return [label, <>
                {ship.stats[key] - applied}{unit}
                {applied > 0 && <span className="text-success"> +{applied}{unit}</span>}
            </>];
        })} />
        <div className="flex flex-wrap items-center justify-between gap-2">
            <h4 className={sectionHeading}>Part Upgrades</h4>
            <Button disabled={locked !== undefined} onClick={onUpgrade}>Upgrade in Shipyard</Button>
        </div>
        <Details columns items={parts.map(([key, label]) => [label, '+' + ship.upgrades[key]])} />
    </>;
}

