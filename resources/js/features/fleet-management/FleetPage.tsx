import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import type { Salvage } from '../../shared/salvage';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { isUnderRepair, type Ship } from '../../shared/shipData';
import { Select } from '../../shared/Select';
import { Button, ErrorText, Field, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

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
    const [selectedId, setSelectedId] = useState<number | null>(null);
    // Set by Create Fleet: once the new fleet arrives, it opens.
    const [created, setCreated] = useState<number[] | null>(null);
    const selected = fleets.find((fleet) => fleet.id === selectedId) ?? fleets[0];

    useEffect(() => {
        if (!created) return;
        const added = fleets.find((fleet) => !created.includes(fleet.id));
        if (!added) return;
        setSelectedId(added.id);
        setCreated(null);
    }, [created, fleets]);

    async function create() {
        setPending(true);
        setError('');
        try {
            const before = fleets.map((fleet) => fleet.id);
            await onCreate();
            setCreated(before);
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
                <SwapLabel current={pending ? 'Creating…' : 'Create Fleet'} labels={['Create Fleet', 'Creating…']} />
            </Button>
        </div>
        {error && <ErrorText>{error}</ErrorText>}
        {fleets.length === 0 && <p className="text-muted">You have no fleets. Create one to send ships on missions.</p>}
        {selected && <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <ul className="grid auto-rows-fr content-start gap-2 self-start" aria-label="Fleets">
                {fleets.map((fleet) => {
                    const away = fleet.salvage !== null && Date.parse(fleet.salvage.completesAt) > now;
                    const flagship = ships.find((ship) => ship.id === fleet.shipIds[0]);
                    return <li key={fleet.id}>
                        <button type="button" aria-pressed={selected.id === fleet.id} onClick={() => setSelectedId(fleet.id)}
                            className="flex h-full w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                            {/* The lead ship stands for the fleet; an empty fleet keeps the portrait's space. */}
                            {flagship
                                ? <ShipPortrait faction={flagship.faction} type={flagship.type} className="w-12 shrink-0" />
                                : <span className="w-12 shrink-0" aria-hidden="true" />}
                            <span className="grid min-w-0 gap-0.5">
                                <Tooltip label={fleet.name} overflowOnly className="flex min-w-0"><strong className="truncate">{fleet.name}</strong></Tooltip>
                                <span className="text-xs text-muted">{fleet.shipIds.length} of {maxShips} ships</span>
                                {away && <span className="text-xs font-semibold text-gold">Away on salvage</span>}
                            </span>
                        </button>
                    </li>;
                })}
            </ul>
            {/* Every fleet's editor stays mounted, only the selected one shown, so unsaved edits survive switching fleets. */}
            {fleets.map((fleet) => <div key={fleet.id} hidden={fleet.id !== selected.id}
                className={`grid min-w-0 content-start rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                <FleetEditor
                    fleet={fleet}
                    ships={ships}
                    // Ships in other fleets cannot be added here.
                    takenShipIds={fleets.filter((other) => other.id !== fleet.id).flatMap((other) => other.shipIds)}
                    now={now}
                    onSave={onSave}
                    onDelete={onDelete}
                />
            </div>)}
        </div>}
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
    const [disbanding, setDisbanding] = useState(false);
    const away = fleet.salvage !== null && Date.parse(fleet.salvage.completesAt) > now;
    const available = ships.filter((ship) => !order.includes(ship.id) && !takenShipIds.includes(ship.id));
    const changed = name.trim() !== fleet.name || order.length !== fleet.shipIds.length || order.some((id, index) => id !== fleet.shipIds[index]);
    const locked = pending || away;

    function edit(next: number[]) {
        setOrder(next);
        if (next.includes(Number(addition))) setAddition('');
        setError('');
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
        try {
            await action();
            showNotice(success);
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
                    onChange={(event) => { setName(event.target.value); setError(''); }} />
            </div>
            <p className="flex h-[calc(2.5rem+2px)] w-36 shrink-0 items-center justify-end text-sm whitespace-nowrap text-muted">{order.length} of {maxShips} slots filled</p>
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
                    <div className="flex min-w-0 flex-1 basis-40 items-center gap-3">
                        <span className="text-muted">{index + 1}.</span>
                        <ShipPortrait faction={ship.faction} type={ship.type} className="w-12 shrink-0" />
                        <span className="grid min-w-0">
                            <Tooltip label={ship.name} overflowOnly className="flex min-w-0"><strong className="truncate">{ship.name}</strong></Tooltip>
                            <span className="text-xs capitalize text-muted">{ship.type}</span>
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
        <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="primary" disabled={locked || !changed || name.trim() === ''}><SwapLabel current={pending ? 'Saving…' : 'Save Fleet'} labels={['Save Fleet', 'Saving…']} /></Button>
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
