import { Minus, Plus } from 'lucide-react';
import { useState } from 'react';
import { Button, SwapLabel, insetPanel } from '../../shared/ui';
import { WeaponName } from '../../shared/WeaponName';
import { allocatedTotal, capped, capWarning, type CapWarning, type StatKey } from '../../shared/masteryData';
import { stats as statRows, upgradedStat } from '../../shared/shipData';
import type { Expedition, ExpeditionState, PartId, UpgradeId } from './expeditionData';
import { afloat, partStatKeys, partStatLabels, shipTypeLabel, upgradeIds, upgradeLabels } from './expeditionData';

export interface UpgradeAllocation {
    shipId?: number;
    weaponId?: number;
    upgrade: UpgradeId;
    amount: number;
}

const warningText: Record<Exclude<CapWarning, 'none'>, string> = {
    partial: 'Exceeds the combat cap on some of your ships.',
    wasted: 'No ship in this voyage benefits from more points here.',
};

export function UpgradePanel({ state, expedition, pending, locked, onApply }: {
    state: ExpeditionState;
    expedition: Expedition;
    pending: boolean;
    locked: boolean;
    onApply: (allocations: UpgradeAllocation[], statAllocations: Partial<Record<StatKey, number>>) => void;
}) {
    const [planned, setPlanned] = useState<Record<string, number>>({});
    const [plannedStats, setPlannedStats] = useState<Partial<Record<StatKey, number>>>({});
    const mastery = expedition.mastery;
    const spent = Object.values(planned).reduce((sum, amount) => sum + amount, 0) + allocatedTotal(plannedStats as Record<StatKey, number>);
    const remaining = expedition.upgradePoints - spent;
    const ships = afloat(expedition);
    const draft = Object.fromEntries(statRows.map(([key]) => [key, mastery.allocations[key] + (plannedStats[key] ?? 0)])) as Record<StatKey, number>;
    const warnings = Object.fromEntries(statRows.map(([key]) => [key, capWarning(key, mastery, mastery.allocations, draft, ships.map((ship) => ship.stats))])) as Record<StatKey, CapWarning>;

    const change = (key: string, offset: number) => setPlanned((current) => ({ ...current, [key]: (current[key] ?? 0) + offset }));

    const changeStat = (stat: StatKey, offset: number) => setPlannedStats((current) => ({ ...current, [stat]: (current[stat] ?? 0) + offset }));

    const apply = () => onApply(Object.entries(planned).filter(([, amount]) => amount > 0).map(([key, amount]) => {
        const [kind, id, upgrade] = key.split(':');
        return kind === 'weapon'
            ? { weaponId: Number(id), upgrade: 'weapon-enhancement', amount }
            : { shipId: Number(id), upgrade: upgrade as UpgradeId, amount };
    }), Object.fromEntries(Object.entries(plannedStats).filter(([, amount]) => amount > 0)));

    const row = (key: string, label: string, owner: string, level: number, max: number, preview?: string) => {
        const added = planned[key] ?? 0;
        return <li key={key} className="flex items-center justify-between gap-2 text-sm">
            <span className="grid">
                <span>{label} <span className="text-gold">+{level + added}</span>{added > 0 && <span className="text-success"> (+{added})</span>}</span>
                {preview && <span className="text-xs text-muted">{preview}</span>}
            </span>
            <span className="flex gap-1">
                <Button aria-label={`Lower ${owner} ${label.toLowerCase()}`} disabled={disabled || added === 0} onClick={() => change(key, -1)}>
                    <Minus className="size-3" aria-hidden="true" /></Button>
                <Button aria-label={`Raise ${owner} ${label.toLowerCase()}`} disabled={disabled || remaining <= 0 || level + added >= max} onClick={() => change(key, 1)}>
                    <Plus className="size-3" aria-hidden="true" /></Button>
            </span>
        </li>;
    };

    const disabled = pending || locked;

    return <div className="grid content-start gap-3">
        <p role="status" className="font-display text-sm">Available points <span className="font-display text-lg text-gold">{remaining}</span>
            <span className="text-muted"> of {expedition.upgradePoints}</span></p>
        {locked && <p className="text-sm text-muted">Upgrades can be applied once the battle is over.</p>}
        <section aria-labelledby="voyage-upgrades-heading" className="grid content-start gap-3">
        <h2 id="voyage-upgrades-heading" className="font-display text-xl text-gold">Fleet Upgrades</h2>
        <div className="grid content-start gap-3 md:grid-cols-2 xl:grid-cols-3">
            {ships.map((ship) => {
                const weapon = state.weapons[ship.weaponDesignId];
                const stats = state.construction.ships.find((option) => option.shipType === ship.shipType)?.stats;
                const enhancement = ship.weaponEnhancement + (planned[`ship:${ship.id}:weapon-enhancement`] ?? 0);
                const damage = weapon
                    ? capped(ship.stats.attack + draft.attack * mastery.perPoint.attack, mastery.caps.attack) + weapon.damageByEnhancement[enhancement]
                    : undefined;
                return <div key={ship.id} className="grid grid-rows-[1fr_auto] gap-3">
                    <section aria-label={ship.name} className={`grid gap-1 rounded-lg bg-deep p-3 ${insetPanel}`}>
                        <div className="mb-1 grid">
                            <h3 className="font-semibold">{ship.name}</h3>
                            <span className="text-sm text-muted">{shipTypeLabel(ship.shipType)}</span>
                            <span className="text-sm">{weapon ? <WeaponName name={weapon.name} rarity={weapon.rarity} /> : ship.weaponDesignId}</span>
                        </div>
                        <ul className="grid gap-1">
                            {upgradeIds.filter((upgrade) => upgrade !== 'weapon-enhancement').map((upgrade) => {
                                const key = `ship:${ship.id}:${upgrade}`;
                                const part = upgrade as PartId;
                                const level = ship.upgrades[part] + (planned[key] ?? 0);
                                const statKey = partStatKeys[part];
                                const preview = stats ? `${partStatLabels[part]} ${capped(upgradedStat(stats[part], level, state.partGains[ship.shipType][part]) + draft[statKey] * mastery.perPoint[statKey], mastery.caps[statKey])}` : undefined;
                                return row(key, upgradeLabels[part], ship.name, ship.upgrades[part], state.maxUpgradeLevel, preview);
                            })}
                        </ul>
                    </section>
                    <section aria-label={`${ship.name} weapon`} className={`grid content-start gap-1 rounded-lg bg-deep p-3 ${insetPanel}`}>
                        <h4 className="font-semibold">{weapon ? <WeaponName name={weapon.name} rarity={weapon.rarity} /> : ship.weaponDesignId}</h4>
                        <ul>{row(`ship:${ship.id}:weapon-enhancement`, 'Enhancement', ship.name, ship.weaponEnhancement, state.maxEnhancement, damage === undefined ? undefined : `Damage ${damage}`)}</ul>
                    </section>
                </div>;
            })}
            {Array.from({ length: Math.max(0, state.maxShips - ships.length) }, (_, index) => <div key={`empty-${index}`} aria-hidden="true" className="grid grid-rows-[1fr_auto] gap-3">
                <div className="min-h-40 rounded-lg border border-dashed border-line/60" />
                <div className="grid gap-1 rounded-lg border border-dashed border-line/60 p-3">
                    <span className="invisible font-semibold">Weapon</span>
                    <span className="invisible"><Button tabIndex={-1} disabled><Plus className="size-3" /></Button></span>
                </div>
            </div>)}
        </div>
        </section>
        <section aria-labelledby="voyage-stats-heading" className="grid content-start gap-3">
            <h2 id="voyage-stats-heading" className="font-display text-xl text-gold">Ship Stats</h2>
            <p className="text-sm text-muted">Bonuses apply to all your ships during this voyage.<br />
                Maximum {mastery.maxPointsPerStat} points per stat. Increases to {mastery.nextPointsPerStat} at Act {mastery.nextPointsAct}.</p>
            <ul className="grid gap-2 grid-cols-[repeat(auto-fit,minmax(min(100%,21rem),1fr))]" aria-label="Voyage stats">
                {statRows.map(([key, label, unit]) => {
                    const added = plannedStats[key] ?? 0;
                    const suffix = unit ?? '';
                    const warning = warnings[key];
                    const full = draft[key] >= mastery.maxPointsPerStat;
                    return <li key={key} className={`grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 rounded-lg bg-deep px-3 py-2 text-sm ${insetPanel}`}>
                        <span className="grid min-w-0">
                            <span>{label} <span className="text-gold">+{mastery.bonuses[key]}{suffix}</span>
                                {added > 0 && <span className="text-success"> (+{added * mastery.perPoint[key]}{suffix})</span>}</span>
                            <span className="text-xs text-muted">+{mastery.perPoint[key]}{suffix} per point{mastery.caps[key] !== undefined && <> · Cap {mastery.caps[key]}{suffix}</>}</span>
                            {warning !== 'none' && <span className={`text-xs font-semibold ${warning === 'wasted' ? 'text-enemy' : 'text-gold'}`}>{warningText[warning]}</span>}
                        </span>
                        <span className="flex items-center gap-1">
                            <Button className="size-8 p-0!" aria-label={`Remove a point from ${label.toLowerCase()}`} disabled={disabled || added === 0} onClick={() => changeStat(key, -1)}>
                                <Minus className="size-3" aria-hidden="true" /></Button>
                            <span className="w-12 text-center font-semibold tabular-nums" aria-label={`${label} points`}>{draft[key]}/{mastery.maxPointsPerStat}</span>
                            <Button className="size-8 p-0!" aria-label={`Add a point to ${label.toLowerCase()}`} disabled={disabled || remaining <= 0 || full} onClick={() => changeStat(key, 1)}>
                                <Plus className="size-3" aria-hidden="true" /></Button>
                        </span>
                    </li>;
                })}
            </ul>
        </section>
        <div className="flex justify-end gap-2">
            <Button disabled={disabled || spent === 0} onClick={() => { setPlanned({}); setPlannedStats({}); }}>Clear</Button>
            <Button variant="primary" disabled={disabled || spent === 0} onClick={apply}>
                <SwapLabel current={pending ? 'Applying…' : 'Apply Upgrades'} labels={['Apply Upgrades', 'Applying…']} />
            </Button>
        </div>
    </div>;
}
