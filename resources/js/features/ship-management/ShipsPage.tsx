import { WeaponName } from '../../shared/WeaponName';
import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage, request } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { RepairProgress } from '../../shared/RepairProgress';
import { SalvageProgress, type Salvage } from '../../shared/salvage';
import { isUnderRepair, parts, stats } from '../../shared/shipData';
import type { Ship } from '../../shared/shipData';
import { Button, Details, ErrorText, Field, NoticeText, Panel, insetPanel, woodTexture } from '../../shared/ui';

/** A ship's fleet trip, while the fleet is away on salvage. */
interface AwayTrip {
    fleetName: string;
    salvage: Salvage;
}

interface ShipsPageProps {
    ships: Ship[];
    /** Trips of the ships whose fleet is away on salvage, by ship id. */
    away: Record<number, AwayTrip>;
    now: number;
    onRename: (id: number, name: string) => void;
}

export function ShipsPage({ ships, away, now, onRename }: ShipsPageProps) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const selected = ships.find((ship) => ship.id === selectedId) ?? ships[0];

    return <Panel>
        {selected ? <div className="grid gap-6 lg:grid-cols-[16rem_minmax(0,1fr)]">
            <ul className="grid content-start gap-2" aria-label="Owned ships">
                {ships.map((ship) => <li key={ship.id}>
                    <button type="button" aria-pressed={selected.id === ship.id} onClick={() => setSelectedId(ship.id)}
                        className="flex w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                        <ShipPortrait faction={ship.faction} type={ship.type} className="w-12 shrink-0" />
                        <span className="grid min-w-0 gap-0.5">
                            <strong className="wrap-anywhere">{ship.name}</strong>
                            <span className="text-xs capitalize text-muted">{ship.faction} · {ship.type}</span>
                            {isUnderRepair(ship, now) && <span className="text-xs font-semibold text-enemy">Under repair</span>}
                            {away[ship.id] && <span className="text-xs font-semibold text-gold">Away on salvage</span>}
                        </span>
                    </button>
                </li>)}
            </ul>
            <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <ShipDetails key={selected.id} ship={selected} trip={away[selected.id]} now={now} onRename={(name) => onRename(selected.id, name)} />
            </div>
        </div> : <p className="text-muted">No owned ships.</p>}
    </Panel>;
}

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';

function ShipDetails({ ship, trip, now, onRename }: { ship: Ship; trip: AwayTrip | undefined; now: number; onRename: (name: string) => void }) {
    const [name, setName] = useState(ship.name);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');

    async function rename(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPending(true);
        setError('');
        setNotice('');

        try {
            const result = await request<{ name: string }>('/api/ships/' + ship.id, { method: 'PATCH', data: { name } });
            onRename(result.name);
            setName(result.name);
            setNotice('Ship renamed.');
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <>
        <div className="grid justify-items-center gap-3 text-center">
            <ShipPortrait faction={ship.faction} type={ship.type} className="w-48" />
            <div className="min-w-0">
                <p className="text-sm capitalize text-muted">{ship.faction} · {ship.type}</p>
                <h3 className="text-xl font-bold wrap-anywhere">{ship.name}</h3>
            </div>
        </div>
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
                    onChange={(event) => { setName(event.target.value); setNotice(''); }} />
            </div>
            <Button type="submit" disabled={pending || !name.trim() || name.trim() === ship.name}>
                {pending ? 'Saving…' : 'Rename Ship'}
            </Button>
        </form>
        {error && <ErrorText>{error}</ErrorText>}
        {notice && <NoticeText>{notice}</NoticeText>}
        <h4 className={sectionHeading}>Equipped Weapon</h4>
        <p className="flex flex-wrap items-baseline justify-between gap-2 rounded-md border border-line bg-deep px-3 py-2">
            <WeaponName name={ship.weapon.name} rarity={ship.weapon.rarity} enhancement={ship.weapon.enhancement} className="font-bold" />
            <span className="text-sm capitalize text-muted">{ship.weapon.rarity}</span></p>
        <h4 className={sectionHeading}>Ship Stats</h4>
        <Details columns items={stats.map(([key, label, unit]) => [label, <>{ship.stats[key]}{unit}</>])} />
        <h4 className={sectionHeading}>Part Upgrades</h4>
        <Details columns items={parts.map(([key, label]) => [label, '+' + ship.upgrades[key]])} />
    </>;
}

