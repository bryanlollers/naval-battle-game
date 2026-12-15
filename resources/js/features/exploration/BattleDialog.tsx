import { useState } from 'react';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { Modal } from '../../shared/Modal';
import { Select } from '../../shared/Select';
import { Button, ErrorText } from '../../shared/ui';
import { canSail, repairedAt } from './explorationData';
import type { Fleet } from './explorationData';

/** What the dialog sails into: a battle mission or a sea boss. */
export interface BattleChoice {
    missionId: string;
    title: string;
    summary: string;
    /** Enemy levels as shown, e.g. "6–10". */
    enemyLevels: string;
}

interface BattleDialogProps {
    battle: BattleChoice;
    fleets: Fleet[];
    now: number;
    onConfirm: (fleetId: number, missionId: string) => Promise<void>;
    onClose: () => void;
}

/** Modal for choosing which fleet sails into a battle mission or against a sea boss. */
export function BattleDialog({ battle, fleets, now, onConfirm, onClose }: BattleDialogProps) {
    const [fleetId, setFleetId] = useState(fleets.find((fleet) => canSail(fleet, now))?.id ?? null);
    // The chosen fleet, only while it can still sail: a repair, a return or another trip can change that while the dialog is open.
    const selectedFleet = fleets.find((entry) => entry.id === fleetId && canSail(entry, now));
    const anyAvailable = fleets.some((entry) => canSail(entry, now));
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');

    async function confirm() {
        if (!selectedFleet) return;
        setPending(true);
        setError('');
        try {
            await onConfirm(selectedFleet.id, battle.missionId);
        } catch (failure) {
            setError(errorMessage(failure));
            setPending(false);
        }
    }

    function availability(fleet: Fleet): string {
        if (fleet.ships.length === 0) return 'No ships assigned';
        const ships = fleet.ships.map((ship) => ship.name).join(', ');
        if (fleet.salvage) return `${ships} · away, returns in ${countdown(fleet.salvage.completesAt, now)}`;
        const repaired = repairedAt(fleet, now);
        return repaired ? `${ships} · under repair for ${countdown(repaired, now)}` : ships;
    }

    return <Modal stacked labelledBy="battle-heading" onCancel={() => { if (!pending) onClose(); }}>
        <div>
            <h2 id="battle-heading" className="font-display text-xl font-bold text-gold">{battle.title}</h2>
            <p className="text-sm text-muted">{battle.summary}</p>
            <p className="text-sm text-muted">Enemy level {battle.enemyLevels}. Your fleet and active skill loadout are locked until the battle ends.</p>
        </div>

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
                        disabled: !canSail(entry, now),
                    }))} />}
            {selectedFleet && <span className="text-sm text-muted">{selectedFleet.ships.map((ship) => ship.name).join(', ')}</span>}
        </label>

        {error && <ErrorText>{error}</ErrorText>}

        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={onClose}>Cancel</Button>
            <Button variant="primary" disabled={pending || !selectedFleet} onClick={() => void confirm()}>
                {pending ? 'Setting Sail…' : 'Set Sail'}
            </Button>
        </div>
    </Modal>;
}
