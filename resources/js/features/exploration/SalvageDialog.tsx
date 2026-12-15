import { useState } from 'react';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { Modal } from '../../shared/Modal';
import { Select } from '../../shared/Select';
import { Button, ErrorText, radioClass } from '../../shared/ui';
import type { Fleet, Mission } from './explorationData';

interface SalvageDialogProps {
    mission: Mission;
    fleets: Fleet[];
    now: number;
    onConfirm: (fleetId: number, missionId: string, hours: number) => Promise<void>;
    onClose: () => void;
}

const optionClass = 'flex cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 '
    + 'has-checked:border-gold has-checked:bg-gold/10 has-disabled:cursor-not-allowed has-disabled:opacity-50';

/** Modal for choosing how long to salvage and which fleet to send. */
export function SalvageDialog({ mission, fleets, now, onConfirm, onClose }: SalvageDialogProps) {
    const isAvailable = (fleet: Fleet) => fleet.salvage === null && fleet.ships.length > 0;
    const [hours, setHours] = useState(mission.durations[0]?.hours ?? 1);
    const [fleetId, setFleetId] = useState(fleets.find(isAvailable)?.id ?? null);
    const selectedFleet = fleets.find((entry) => entry.id === fleetId);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function confirm() {
        setPending(true);
        setError('');
        try {
            if (fleetId === null) return;
            await onConfirm(fleetId, mission.id, hours);
        } catch (failure) {
            setError(errorMessage(failure));
            setPending(false);
        }
    }

    return <Modal stacked labelledBy="salvage-heading" onCancel={() => { if (!pending) onClose(); }}>
        <div>
            <h2 id="salvage-heading" className="font-display text-xl font-bold text-gold">Start Salvage</h2>
            <p className="text-sm text-muted">{mission.summary}</p>
        </div>

        <fieldset className="grid gap-2" disabled={pending}>
            <legend className="mb-2 text-sm font-semibold uppercase tracking-wider text-gold">Duration</legend>
            <div className="grid grid-cols-2 gap-2">
                {mission.durations.map((duration) => <label key={duration.hours} className={optionClass}>
                    <input type="radio" name="salvage-hours" className={radioClass} checked={hours === duration.hours}
                        onChange={() => setHours(duration.hours)} />
                    <span>
                        <span className="block font-semibold">{duration.hours} {duration.hours === 1 ? 'hour' : 'hours'}</span>
                        <span className="block text-sm text-muted">{duration.gold.toLocaleString()} gold</span>
                    </span>
                </label>)}
            </div>
        </fieldset>

        <label className="grid gap-2">
            <span className="text-sm font-semibold uppercase tracking-wider text-gold">Fleet</span>
            {fleets.length === 0
                ? <span className="text-sm text-muted">You have no fleets. Create one on the Fleet page.</span>
                : <Select value={fleetId === null ? '' : String(fleetId)} disabled={pending} placeholder="No fleet available"
                    onChange={(value) => setFleetId(Number(value))}
                    options={fleets.map((entry) => ({
                        value: String(entry.id),
                        label: entry.name,
                        description: (entry.ships.length === 0 ? 'No ships assigned' : entry.ships.map((ship) => ship.name).join(', '))
                            + (entry.salvage ? ` · away, returns in ${countdown(entry.salvage.completesAt, now)}` : ''),
                        disabled: !isAvailable(entry),
                    }))} />}
            {selectedFleet && <span className="text-sm text-muted">
                {selectedFleet.ships.map((ship) => ship.name).join(', ')}
            </span>}
        </label>

        {error && <ErrorText>{error}</ErrorText>}

        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={onClose}>Cancel</Button>
            <Button variant="primary" disabled={pending || fleetId === null} onClick={() => void confirm()}>
                {pending ? 'Setting Sail…' : 'Confirm'}
            </Button>
        </div>
    </Modal>;
}
