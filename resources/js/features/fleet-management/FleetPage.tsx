import { useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import type { Salvage } from '../../shared/salvage';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { isUnderRepair, type Ship } from '../../shared/shipData';
import { Select } from '../../shared/Select';
import { Button, ErrorText, Field, NoticeText, Panel, insetPanel, woodTexture } from '../../shared/ui';

interface FleetShip {
    id: number;
    name: string;
    faction: string;
    type: string;
    repair: Ship['repair'];
}

export interface Fleet {
    id: number;
    name: string;
    shipIds: number[];
    /** The salvage the fleet is away on; null while in port. */
    salvage: Salvage | null;
}

/** Ships a fleet can hold. Mirrors Fleet::MAX_SHIPS. */
const maxShips = 3;

interface FleetPageProps {
    ships: FleetShip[];
    fleets: Fleet[];
    maxFleets: number;
    now: number;
    onCreate: () => Promise<void>;
    onSave: (fleetId: number, name: string, shipIds: number[]) => Promise<void>;
    onDelete: (fleetId: number) => Promise<void>;
}

export function FleetPage({ ships, fleets, maxFleets, now, onCreate, onSave, onDelete }: FleetPageProps) {
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function create() {
        setPending(true);
        setError('');
        try {
            await onCreate();
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <Panel className="grid gap-4" aria-labelledby="fleets-heading">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 id="fleets-heading" className="text-sm font-semibold uppercase tracking-wider text-gold">
                Fleets <span className="font-normal normal-case tracking-normal text-muted">· {fleets.length} of {maxFleets}</span>
            </h2>
            <Button variant="primary" disabled={pending || fleets.length >= maxFleets} onClick={() => void create()}>
                {pending ? 'Creating…' : 'Create Fleet'}
            </Button>
        </div>
        {error && <ErrorText>{error}</ErrorText>}
        {fleets.length === 0 && <p className="text-muted">You have no fleets. Create one to send ships on missions.</p>}
        <ul className="grid gap-4" aria-label="Fleets">
            {fleets.map((fleet) => <li key={fleet.id} className={`rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <FleetEditor
                    fleet={fleet}
                    ships={ships}
                    // Ships in other fleets cannot be added here.
                    takenShipIds={fleets.filter((other) => other.id !== fleet.id).flatMap((other) => other.shipIds)}
                    now={now}
                    onSave={onSave}
                    onDelete={onDelete}
                />
            </li>)}
        </ul>
    </Panel>;
}

interface FleetEditorProps {
    fleet: Fleet;
    ships: FleetShip[];
    takenShipIds: number[];
    now: number;
    onSave: FleetPageProps['onSave'];
    onDelete: FleetPageProps['onDelete'];
}

function FleetEditor({ fleet, ships, takenShipIds, now, onSave, onDelete }: FleetEditorProps) {
    const [name, setName] = useState(fleet.name);
    const [order, setOrder] = useState(fleet.shipIds);
    const [addition, setAddition] = useState('');
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const [disbanding, setDisbanding] = useState(false);
    const away = fleet.salvage !== null && Date.parse(fleet.salvage.completesAt) > now;
    const available = ships.filter((ship) => !order.includes(ship.id) && !takenShipIds.includes(ship.id));
    const changed = name.trim() !== fleet.name || order.length !== fleet.shipIds.length || order.some((id, index) => id !== fleet.shipIds[index]);
    const locked = pending || away;

    function edit(next: number[]) {
        setOrder(next);
        if (next.includes(Number(addition))) setAddition('');
        setError('');
        setNotice('');
    }

    function move(index: number, offset: number) {
        const next = [...order];
        const target = index + offset;
        [next[index], next[target]] = [next[target], next[index]];
        edit(next);
    }

    async function run(action: () => Promise<void>, success: string) {
        setPending(true);
        setError('');
        setNotice('');
        try {
            await action();
            setNotice(success);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        void run(() => onSave(fleet.id, name.trim(), order), 'Fleet saved.');
    }

    return <form className="grid gap-4" onSubmit={save} aria-label={fleet.name}>
        <div className="flex flex-wrap items-end justify-between gap-3">
            <div className="min-w-48 flex-1">
                <Field label="Fleet name" value={name} maxLength={24} required disabled={locked}
                    onChange={(event) => { setName(event.target.value); setError(''); setNotice(''); }} />
            </div>
            <p className="text-sm text-muted">{order.length} of {maxShips} slots filled</p>
        </div>
        {away && fleet.salvage && <p className="text-sm text-gold" role="status">
            Salvaging {fleet.salvage.regionName} · returns in <span className="tabular-nums">{countdown(fleet.salvage.completesAt, now)}</span>
        </p>}
        {order.length === 0 && <p className="text-muted">This fleet has no ships.</p>}
        <ol className="grid gap-2">
            {order.map((id, index) => {
                const ship = ships.find((item) => item.id === id);
                if (!ship) return null;

                return <li key={id} className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-line bg-surface px-3 py-2">
                    <div className="flex min-w-0 items-center gap-3">
                        <span className="text-muted">{index + 1}.</span>
                        <ShipPortrait faction={ship.faction} type={ship.type} className="w-12 shrink-0" />
                        <span className="grid min-w-0">
                            <strong className="wrap-anywhere">{ship.name}</strong>
                            <span className="text-xs capitalize text-muted">{ship.faction} · {ship.type}</span>
                            {ship.repair && isUnderRepair(ship, now) && <span className="text-xs font-semibold text-enemy" role="status">
                                Under repair · <span className="tabular-nums">{countdown(ship.repair.completesAt, now)}</span>
                            </span>}
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button className="px-3 py-1" disabled={locked || index === 0} aria-label={'Move ' + ship.name + ' up'} onClick={() => move(index, -1)}>Up</Button>
                        <Button className="px-3 py-1" disabled={locked || index === order.length - 1} aria-label={'Move ' + ship.name + ' down'} onClick={() => move(index, 1)}>Down</Button>
                        <Button className="px-3 py-1" disabled={locked} aria-label={'Remove ' + ship.name} onClick={() => edit(order.filter((entry) => entry !== id))}>Remove</Button>
                    </div>
                </li>;
            })}
        </ol>
        {!away && available.length > 0 && order.length < maxShips && <div className="flex flex-wrap items-end gap-2">
            <label className="grid min-w-48 flex-1 gap-1 text-sm font-medium">Available ship<Select value={addition} disabled={pending} placeholder="Choose a ship" onChange={setAddition}
                options={available.map((ship) => ({ value: String(ship.id), label: ship.name }))} /></label>
            <Button disabled={pending || !available.some((ship) => ship.id === Number(addition))}
                onClick={() => { edit([...order, Number(addition)]); setAddition(''); }}>Add to Fleet</Button>
        </div>}
        {error && <ErrorText>{error}</ErrorText>}
        {notice && <NoticeText>{notice}</NoticeText>}
        <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="primary" disabled={locked || !changed || name.trim() === ''}>{pending ? 'Saving…' : 'Save Fleet'}</Button>
            {changed && <Button disabled={pending} onClick={() => { setName(fleet.name); setOrder(fleet.shipIds); setAddition(''); setError(''); }}>Discard Changes</Button>}
            <Button variant="confirm" className="ml-auto" disabled={locked}
                onClick={() => setDisbanding(true)}>
                Disband Fleet
            </Button>
        </div>
        {disbanding && <ConfirmDialog title={`Disband ${fleet.name}?`} confirmLabel="Disband Fleet" pendingLabel="Disbanding…" destructive
            onConfirm={() => onDelete(fleet.id)} onClose={() => setDisbanding(false)}>
            <p>The fleet will be removed. Its ships stay in your docks.</p>
        </ConfirmDialog>}
    </form>;
}
