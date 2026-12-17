import { useState } from 'react';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { Modal } from '../../shared/Modal';
import { Select } from '../../shared/Select';
import { Button, ErrorText } from '../../shared/ui';
import { canSail, repairedAt } from '../../shared/sailing';
import type { SailingFleet } from '../../shared/sailing';
import type { Mission } from './explorationData';

interface SalvageDialogProps {
    mission: Mission;
    fleets: SailingFleet[];
    now: number;
    onConfirm: (fleetId: number, missionId: string, hours: number) => Promise<void>;
    onClose: () => void;
}

const optionClass = 'relative flex cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 '
    + 'has-checked:border-gold has-checked:bg-gold/10 has-focus-visible:outline-2 has-focus-visible:outline-gold '
    + 'has-disabled:cursor-not-allowed has-disabled:opacity-50';

/** Modal for choosing how long to salvage and which fleet to send. */
export function SalvageDialog({ mission, fleets, now, onConfirm, onClose }: SalvageDialogProps) {
    const isAvailable = (fleet: SailingFleet) => canSail(fleet, now);
    const [hours, setHours] = useState(mission.durations[0]?.hours ?? 1);
    const [fleetId, setFleetId] = useState(fleets.find(isAvailable)?.id ?? null);
    // The chosen fleet, only while it can still sail: a repair, a return or another trip can change that while the dialog is open.
    const selectedFleet = fleets.find((entry) => entry.id === fleetId && isAvailable(entry));
    const anyAvailable = fleets.some(isAvailable);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    function availability(fleet: SailingFleet): string {
        if (fleet.ships.length === 0) return 'No ships assigned';
        const ships = fleet.ships.map((ship) => ship.name).join(', ');
        if (fleet.salvage) return `${ships} · away, returns in ${countdown(fleet.salvage.completesAt, now)}`;
        const repaired = repairedAt(fleet, now);
        return repaired ? `${ships} · under repair for ${countdown(repaired, now)}` : ships;
    }

    async function confirm() {
        setPending(true);
        setError('');
        try {
            if (!selectedFleet) return;
            await onConfirm(selectedFleet.id, mission.id, hours);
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
                    <input type="radio" name="salvage-hours" className="sr-only" checked={hours === duration.hours}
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
                : <Select value={selectedFleet ? String(selectedFleet.id) : ''} disabled={pending || !anyAvailable}
                    placeholder={anyAvailable ? 'Choose a fleet' : 'No fleet available'}
                    onChange={(value) => setFleetId(Number(value))}
                    options={fleets.map((entry) => ({
                        value: String(entry.id),
                        label: entry.name,
                        description: availability(entry),
                        disabled: !isAvailable(entry),
                    }))} />}
            {selectedFleet && <span className="text-sm text-muted">
                {selectedFleet.ships.map((ship) => ship.name).join(', ')}
            </span>}
        </label>

        {error && <ErrorText>{error}</ErrorText>}

        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={onClose}>Cancel</Button>
            <Button variant="primary" disabled={pending || !selectedFleet} onClick={() => void confirm()}>
                {pending ? 'Setting Sail…' : 'Confirm'}
            </Button>
        </div>
    </Modal>;
}
