import { useState } from 'react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import {
    allocatedTotal, bonusesOf, capped, capWarning, draftOf, draftTotal, masteryFor, masteryShipTypes,
    type CapWarning, type Mastery, type MasteryDraft, type MasteryShipType, type StatKey,
} from '../../shared/masteryData';
import { showNotice } from '../../shared/notice';
import { stats, type Ship, type ShipyardDesign } from '../../shared/shipData';
import { Button, Details, insetPanel, woodTexture } from '../../shared/ui';

interface MasteryTabProps {
    mastery: Mastery;
    ships: Ship[];
    designs: ShipyardDesign[];
    gold: number;
    onAllocate: (allocations: MasteryDraft) => Promise<void>;
    onReset: (shipType: MasteryShipType | 'all') => Promise<void>;
}

const warningText: Record<Exclude<CapWarning, 'none'>, string> = {
    partial: 'Exceeds the combat cap on some of your ships of this type.',
    wasted: 'No owned ship of this type benefits from more points here.',
};

function amount(value: number, unit?: string) {
    return unit === '%' ? `+${value} pp` : `+${value}`;
}

function capitalize(value: string) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

function pointsLabel(points: number) {
    return `${points} ${points === 1 ? 'point' : 'points'}`;
}

export function MasteryTab({ mastery, ships, designs, gold, onAllocate, onReset }: MasteryTabProps) {
    const serverKey = JSON.stringify(mastery.shipTypes);
    const [synced, setSynced] = useState(serverKey);
    const [draft, setDraft] = useState<MasteryDraft>(() => draftOf(mastery));
    const [dialog, setDialog] = useState<'apply' | MasteryShipType | 'all' | null>(null);
    const [saving, setSaving] = useState(false);

    if (synced !== serverKey) {
        setSynced(serverKey);
        setDraft(draftOf(mastery));
    }

    const available = mastery.earned - draftTotal(draft);
    const changes = masteryShipTypes.flatMap((shipType) => stats
        .filter(([key]) => draft[shipType][key] !== masteryFor(mastery, shipType).allocations[key])
        .map(([key, label, unit]) => ({ shipType, key, label, unit })));
    const dirty = changes.length > 0;
    const warnings = Object.fromEntries(masteryShipTypes.map((shipType) => [shipType, Object.fromEntries(stats.map(([key]) => [key,
        capWarning(key, mastery, masteryFor(mastery, shipType).allocations, draft[shipType],
            ships.filter((ship) => ship.type === shipType).map((ship) => ship.upgradedStats))]))])) as Record<MasteryShipType, Record<StatKey, CapWarning>>;
    const resetTarget = dialog !== null && dialog !== 'apply' && dialog !== 'all' ? masteryFor(mastery, dialog) : null;

    function adjust(shipType: MasteryShipType, stat: StatKey, delta: number) {
        setDraft({ ...draft, [shipType]: { ...draft[shipType], [stat]: draft[shipType][stat] + delta } });
    }

    async function run(action: () => Promise<void>, done: string) {
        setSaving(true);
        try {
            await action();
            setDialog(null);
            showNotice(done);
        } finally {
            setSaving(false);
        }
    }

    return <div className="grid gap-5">
        <div className={`rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`} role="status">
            <Details columns={4} items={[
                ['Earned', mastery.earned],
                ['Allocated', mastery.earned - available],
                ['Available', <span className="font-semibold text-gold">{available}</span>],
                ['Reset all cost', `${mastery.resetCost.toLocaleString()} gold`],
            ]} />
        </div>
        <div className="flex flex-wrap items-center gap-3">
            <Button variant="primary" disabled={!dirty || saving} onClick={() => setDialog('apply')}>Apply Changes</Button>
            <Button disabled={!dirty || saving} onClick={() => setDraft(draftOf(mastery))}>Discard Changes</Button>
            <Button disabled={mastery.allocated === 0 || gold < mastery.resetCost || dirty || saving} onClick={() => setDialog('all')}>Reset All</Button>
            {dirty && <p className="text-xs text-muted">Apply or discard your changes before resetting.</p>}
            {!dirty && mastery.allocated > 0 && gold < mastery.resetCost && <p className="text-xs text-muted">Not enough gold to reset every ship type.</p>}
        </div>
        <div className="grid gap-4 lg:grid-cols-2">
            {masteryShipTypes.map((shipType) => {
                const saved = masteryFor(mastery, shipType);
                const current = draft[shipType];
                const bonuses = bonusesOf(mastery, current);
                const design = designs.find((entry) => entry.type === shipType);
                const headingId = `mastery-${shipType}-heading`;
                return <section key={shipType} aria-labelledby={headingId} className={`grid content-start gap-2 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h3 id={headingId} className="text-sm font-semibold uppercase tracking-wider text-gold">
                            {capitalize(shipType)} <span className="font-normal text-muted normal-case tabular-nums">· {pointsLabel(allocatedTotal(current))}</span>
                        </h3>
                        <Button disabled={saved.allocated === 0 || gold < saved.resetCost || dirty || saving} onClick={() => setDialog(shipType)}>
                            Reset {capitalize(shipType)}
                        </Button>
                    </div>
                    <ul className="grid gap-1.5" aria-label={`${capitalize(shipType)} mastery stats`}>
                        {stats.map(([key, label, unit]) => {
                            const warning = warnings[shipType][key];
                            return <li key={key} className="flex items-center justify-between gap-2 rounded-md border border-line bg-ink px-2.5 py-1.5">
                                <div className="grid min-w-0 gap-0.5">
                                    <span className="text-xs uppercase tracking-wider text-muted">{label}</span>
                                    {design && <span className="font-semibold tabular-nums" aria-label={`Final ${label.toLowerCase()}`}>
                                        {capped(design.stats[key] + bonuses[key], mastery.caps[key])}{unit}
                                    </span>}
                                    {warning !== 'none' && <span className={`text-xs font-semibold ${warning === 'wasted' ? 'text-enemy' : 'text-gold'}`}>{warningText[warning]}</span>}
                                </div>
                                <div className="flex shrink-0 items-center gap-1.5">
                                    <Button aria-label={`Remove a point from ${shipType} ${label.toLowerCase()}`} disabled={saving || current[key] <= saved.allocations[key]}
                                        onClick={() => adjust(shipType, key, -1)}><span aria-hidden="true">−</span></Button>
                                    <span className="w-12 text-center text-sm font-semibold tabular-nums" aria-label={`${capitalize(shipType)} ${label} points`}>{current[key]}/{mastery.maxPerStat}</span>
                                    <Button aria-label={`Add a point to ${shipType} ${label.toLowerCase()}`} disabled={saving || available <= 0 || current[key] >= mastery.maxPerStat}
                                        onClick={() => adjust(shipType, key, 1)}><span aria-hidden="true">+</span></Button>
                                </div>
                            </li>;
                        })}
                    </ul>
                </section>;
            })}
        </div>
        {dialog === 'apply' && <ConfirmDialog title="Apply Mastery Points?" confirmLabel="Apply Changes" pendingLabel="Applying…"
            onConfirm={() => run(() => onAllocate(draft), 'Mastery points applied.')} onClose={() => setDialog(null)}>
            <p>Confirmed points can only be removed with a paid reset.</p>
            <ul className="mt-2 grid gap-1" aria-label="Changes">
                {changes.map(({ shipType, key, label, unit }) => {
                    const warning = warnings[shipType][key];
                    const added = draft[shipType][key] - masteryFor(mastery, shipType).allocations[key];
                    return <li key={`${shipType}-${key}`}>
                        <strong className="text-text">{capitalize(shipType)} {label}</strong>: +{pointsLabel(added)}, total {amount(draft[shipType][key] * mastery.perPoint[key], unit)}
                        {warning !== 'none' && <span className={`block text-xs font-semibold ${warning === 'wasted' ? 'text-enemy' : 'text-gold'}`}>
                            {warningText[warning]}
                        </span>}
                    </li>;
                })}
            </ul>
        </ConfirmDialog>}
        {resetTarget && <ConfirmDialog title={`Reset ${capitalize(resetTarget.type)} Mastery?`} confirmLabel={`Reset ${capitalize(resetTarget.type)}`} pendingLabel="Resetting…" destructive
            onConfirm={() => run(() => onReset(resetTarget.type), `${capitalize(resetTarget.type)} mastery points reset.`)} onClose={() => setDialog(null)}>
            <p>Spend <strong className="text-gold">{resetTarget.resetCost.toLocaleString()} gold</strong> to return
                <strong className="text-text"> {pointsLabel(resetTarget.allocated)}</strong>. Bonuses are removed from every {capitalize(resetTarget.type)} immediately.</p>
        </ConfirmDialog>}
        {dialog === 'all' && <ConfirmDialog title="Reset All Mastery?" confirmLabel="Reset All" pendingLabel="Resetting…" destructive
            onConfirm={() => run(() => onReset('all'), 'All mastery points reset.')} onClose={() => setDialog(null)}>
            <p>Spend <strong className="text-gold">{mastery.resetCost.toLocaleString()} gold</strong> to return
                <strong className="text-text"> {pointsLabel(mastery.allocated)}</strong>. Bonuses are removed from every ship immediately.</p>
        </ConfirmDialog>}
    </div>;
}
