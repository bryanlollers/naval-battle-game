import { useState } from 'react';
import type { FormEvent } from 'react';
import { errorMessage, request } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Button, ErrorText, inputClass, NoticeText, Panel } from '../../shared/ui';

interface FleetShip {
    id: number;
    name: string;
    faction: string;
    type: string;
}

export function FleetPage({ ships, fleet, onSave }: { ships: FleetShip[]; fleet: number[]; onSave: (fleet: number[]) => void }) {
    return <Panel>
        <ul className="grid gap-4" aria-label="Fleets">
            <li className="rounded-lg border border-line bg-deep p-4">
                <h3 className="mb-3 text-lg font-bold text-gold">Active Fleet</h3>
                <FleetEditor ships={ships} fleet={fleet} onSave={onSave} />
            </li>
        </ul>
    </Panel>;
}

function FleetEditor({ ships, fleet, onSave }: { ships: FleetShip[]; fleet: number[]; onSave: (fleet: number[]) => void }) {
    const [draft, setDraft] = useState<number[] | null>(null);
    const [addition, setAddition] = useState('');
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [notice, setNotice] = useState('');
    const order = draft ?? fleet;
    const available = ships.filter((ship) => !order.includes(ship.id));
    const changed = order.length !== fleet.length || order.some((id, index) => id !== fleet[index]);

    function edit(next: number[]) {
        setDraft(next);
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

    async function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        setPending(true);
        setError('');
        setNotice('');

        try {
            const result = await request<{ fleet: number[] }>('/api/fleet', { method: 'PUT', data: { shipIds: order } });
            onSave(result.fleet);
            setDraft(null);
            setNotice('Fleet saved.');
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    return <form className="grid gap-4" onSubmit={save}>
        <p className="text-sm text-muted">{order.length} of 3 slots filled</p>
        {order.length === 0 && <p>Your active fleet is empty.</p>}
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
                        </span>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button className="px-3 py-1" disabled={pending || index === 0} aria-label={'Move ' + ship.name + ' up'} onClick={() => move(index, -1)}>Up</Button>
                        <Button className="px-3 py-1" disabled={pending || index === order.length - 1} aria-label={'Move ' + ship.name + ' down'} onClick={() => move(index, 1)}>Down</Button>
                        <Button className="px-3 py-1" disabled={pending} aria-label={'Remove ' + ship.name} onClick={() => edit(order.filter((entry) => entry !== id))}>Remove</Button>
                    </div>
                </li>;
            })}
        </ol>
        {available.length > 0 && order.length < 3 && <div className="flex flex-wrap items-end gap-2">
            <label className="grid min-w-48 flex-1 gap-1 text-sm font-medium">Available ship<select className={inputClass} value={addition} disabled={pending} onChange={(event) => setAddition(event.target.value)}>
                <option value="">Choose a ship</option>
                {available.map((ship) => <option key={ship.id} value={ship.id}>{ship.name}</option>)}
            </select></label>
            <Button disabled={pending || !available.some((ship) => ship.id === Number(addition))}
                onClick={() => { edit([...order, Number(addition)]); setAddition(''); }}>Add to Fleet</Button>
        </div>}
        {error && <ErrorText>{error}</ErrorText>}
        {notice && <NoticeText>{notice}</NoticeText>}
        <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="primary" disabled={pending || !changed}>{pending ? 'Saving…' : 'Save Fleet'}</Button>
            {changed && <Button disabled={pending} onClick={() => { setDraft(null); setAddition(''); setError(''); }}>Discard Changes</Button>}
        </div>
    </form>;
}

