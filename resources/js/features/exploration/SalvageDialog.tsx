import { useState } from 'react';
import { daysLabel, daysLeft } from '../../shared/DayProgress';
import { errorMessage } from '../../shared/request';
import { Modal } from '../../shared/Modal';
import { isSalvageShipBuilt, SalvagePortrait, salvageSizes, type SalvageShip } from '../../shared/salvage';
import { Button, ErrorText, SwapLabel } from '../../shared/ui';
import type { Mission } from './explorationData';

interface SalvageDialogProps {
    mission: Mission;
    salvageShips: SalvageShip[];
    shipNames: Record<string, string>;
    currentDay: number;
    onConfirm: (salvageShipId: number, missionId: string, days: number) => Promise<void>;
    onClose: () => void;
}

const optionClass = 'relative flex cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 '
    + 'has-checked:border-gold has-checked:bg-gold/10 has-focus-visible:outline-2 has-focus-visible:outline-gold '
    + 'has-disabled:cursor-not-allowed has-disabled:opacity-50';

export function SalvageDialog({ mission, salvageShips, shipNames, currentDay, onConfirm, onClose }: SalvageDialogProps) {
    const availableOnDay = (ship: SalvageShip) => ship.dispatch?.completesOnDay ?? ship.completesOnDay;
    const isReady = (ship: SalvageShip) => isSalvageShipBuilt(ship, currentDay) && ship.dispatch === null;
    const [selectedSize, setSelectedSize] = useState(salvageShips.find(isReady)?.size ?? null);
    const durations = [...new Set(mission.rewards.map((entry) => entry.days))];
    const [days, setDays] = useState(durations[0] ?? 0);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const selectedShip = salvageShips.find((ship) => ship.size === selectedSize && isReady(ship));
    const reward = selectedShip && mission.rewards.find((entry) => entry.size === selectedShip.size && entry.days === days);

    function status(ship: SalvageShip): string {
        if (!isSalvageShipBuilt(ship, currentDay)) return `Under construction · ${daysLabel(daysLeft(ship.completesOnDay, currentDay))} left`;
        if (ship.dispatch) return `At ${ship.dispatch.regionName} · ${daysLabel(daysLeft(ship.dispatch.completesOnDay, currentDay))} left`;
        return 'Ready';
    }

    async function confirm() {
        if (!selectedShip) return;
        setPending(true);
        setError('');
        try {
            await onConfirm(selectedShip.id, mission.id, days);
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
            <legend className="mb-2 text-sm font-semibold uppercase tracking-wider text-gold">Salvage Ship</legend>
            <div className="grid grid-cols-2 gap-2">
                {salvageSizes.map((size) => {
                    const ships = salvageShips.filter((ship) => ship.size === size);
                    if (ships.length === 0) {
                        return <div key={size} aria-disabled="true"
                            className="flex cursor-not-allowed items-center gap-3 rounded-md border border-dashed border-line bg-deep/60 px-3 py-2 opacity-50">
                            <SalvagePortrait size={size} className="w-12 shrink-0 opacity-40 grayscale" />
                            <span className="grid min-w-0">
                                <span className="font-semibold text-text">{shipNames[size] ?? size}</span>
                                <span className="text-xs text-muted">Not owned · build in the shipyard</span>
                            </span>
                        </div>;
                    }
                    const ready = ships.find(isReady);
                    const ship = ready ?? ships.reduce((a, b) => availableOnDay(a) <= availableOnDay(b) ? a : b);
                    return <label key={size} className={optionClass}>
                        <input type="radio" name="salvage-ship" className="sr-only" checked={selectedShip?.size === size} disabled={!ready}
                            onChange={() => setSelectedSize(size)} />
                        <SalvagePortrait size={size} className={`w-12 shrink-0 ${ready ? '' : 'opacity-60'}`} />
                        <span className="grid min-w-0">
                            <span className="font-semibold">{ship.name}</span>
                            <span className="text-xs text-muted">{!ready && ships.length > 1
                                ? `None available · next in ${daysLabel(daysLeft(availableOnDay(ship), currentDay))}`
                                : status(ship)}</span>
                        </span>
                    </label>;
                })}
            </div>
        </fieldset>

        <fieldset className="grid gap-2" disabled={pending}>
            <legend className="mb-2 text-sm font-semibold uppercase tracking-wider text-gold">Duration</legend>
            <div className="grid grid-cols-4 gap-2">
                {durations.map((option) => <label key={option} className={optionClass}>
                    <input type="radio" name="salvage-days" className="sr-only" checked={days === option} onChange={() => setDays(option)} />
                    <span className="font-semibold">{daysLabel(option)}</span>
                </label>)}
            </div>
        </fieldset>

        <p className="text-sm" role="status">
            {reward
                ? <>Reward on return: <span className="font-semibold text-gold">{reward.gold.toLocaleString()} gold</span> in {daysLabel(days)}</>
                : <span className="font-body text-muted">Choose a ready salvage ship to preview the reward.</span>}
        </p>

        {error && <ErrorText>{error}</ErrorText>}

        <div className="flex justify-end gap-2">
            <Button disabled={pending} onClick={onClose}>Cancel</Button>
            <Button variant="primary" disabled={pending || !reward} onClick={() => void confirm()}>
                <SwapLabel current={pending ? 'Setting Sail…' : 'Confirm'} labels={['Confirm', 'Setting Sail…']} />
            </Button>
        </div>
    </Modal>;
}
