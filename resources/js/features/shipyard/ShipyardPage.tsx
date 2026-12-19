import { useState } from 'react';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { isUnderRepair, parts, stats } from '../../shared/shipData';
import { capped, masteryFor, type Mastery } from '../../shared/masteryData';
import type { Ship, Shipyard, ShipyardDesign } from '../../shared/shipData';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

interface ShipyardPageProps {
    /** Ships that have finished construction. */
    ships: Ship[];
    underConstruction: Ship[];
    now: number;
    shipyard: Shipyard;
    mastery: Mastery;
    gold: number;
    /** Ships at sea (in battle or away on salvage), by id, with the reason: their parts cannot be upgraded. */
    locked: ReadonlyMap<number, string>;
    inventoryFull: boolean;
    onBuild: (type: string) => Promise<void>;
    onUpgrade: (shipId: number, part: string) => Promise<void>;
    /** Open on the Upgrade tab with this ship selected, e.g. when sent from Ship Management. */
    initialUpgradeShipId?: number | null;
}

const tabs = [['build', 'Build Ships'], ['upgrade', 'Upgrade Ships']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';
const listButton = 'flex h-full w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left '
    + 'hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10';

export function ShipyardPage({ ships, underConstruction, now, shipyard, mastery, gold, locked, inventoryFull, onBuild, onUpgrade, initialUpgradeShipId = null }: ShipyardPageProps) {
    const [tab, setTab] = useState<Tab>(initialUpgradeShipId === null ? 'build' : 'upgrade');

    return <Panel>
        <div role="tablist" aria-label="Shipyard sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`shipyard-tab-${id}`} aria-selected={tab === id}
                aria-controls={`shipyard-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`shipyard-panel-${tab}`} aria-labelledby={`shipyard-tab-${tab}`}>
            {tab === 'build'
                ? <BuildTab designs={shipyard.designs} underConstruction={underConstruction} now={now} gold={gold} inventoryFull={inventoryFull} onBuild={onBuild} />
                : <UpgradeTab ships={ships} locked={locked} now={now} shipyard={shipyard} mastery={mastery} gold={gold} onUpgrade={onUpgrade} initialShipId={initialUpgradeShipId} />}
        </div>
    </Panel>;
}

interface BuildTabProps {
    designs: ShipyardDesign[];
    underConstruction: Ship[];
    now: number;
    gold: number;
    inventoryFull: boolean;
    onBuild: (type: string) => Promise<void>;
}

function BuildTab({ designs, underConstruction, now, gold, inventoryFull, onBuild }: BuildTabProps) {
    const [selectedType, setSelectedType] = useState<string | null>(null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const selected = designs.find((design) => design.type === selectedType) ?? designs[0];
    const inProgress = selected && underConstruction.some((ship) => ship.type === selected.type);

    async function build(design: ShipyardDesign) {
        setPending(true);
        setError('');

        try {
            await onBuild(design.type);
            showNotice(`${design.name} is under construction. It will be ready in ${design.buildHours} hours.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    if (!selected) return <p className="text-muted">No ship designs available.</p>;

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <ul className="grid content-start gap-2" aria-label="Ship types">
            {designs.map((design) => <li key={design.type}>
                <button type="button" aria-pressed={selected.type === design.type} className={listButton}
                    onClick={() => { setSelectedType(design.type); setError(''); }}>
                    <ShipPortrait faction={design.faction} type={design.type} className="w-12 shrink-0" />
                    <span className="grid min-w-0 gap-0.5">
                        <strong className="capitalize">{design.type}</strong>
                        <span className="text-xs text-muted">{design.role}</span>
                        <span className="text-xs text-gold">{design.cost.toLocaleString()} gold · {design.buildHours} hr</span>
                    </span>
                </button>
            </li>)}
        </ul>
        <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="grid justify-items-center gap-3 text-center">
                <div className="grid h-40 w-full place-items-center">
                    <ShipPortrait faction={selected.faction} type={selected.type} className="h-full max-w-full" />
                </div>
                <div className="min-w-0">
                    <p className="text-sm text-muted">{selected.role}</p>
                    <h3 className="text-xl font-bold">{selected.name}</h3>
                    <p className="mt-1 min-h-[3lh] text-sm text-text/80">{selected.description}</p>
                </div>
            </div>
            <h4 className={sectionHeading}>Base Stats</h4>
            <Details columns items={stats.map(([key, label, unit]) => [label, <>{selected.stats[key]}{unit}</>])} />
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary" disabled={pending || inProgress || inventoryFull || gold < selected.cost} onClick={() => build(selected)}>
                    <SwapLabel current={pending ? 'Building…' : 'Build'} labels={['Build', 'Building…']} />
                </Button>
                <span className="text-sm text-muted"><span className="font-semibold text-gold">{selected.cost.toLocaleString()} gold</span> · {selected.buildHours} hr</span>
                {inProgress && <p className="text-sm text-muted">A {selected.type} is already under construction.</p>}
                {inventoryFull && <p className="text-sm text-gold" role="status">The weapon inventory is full. Move weapons to the stash to make room for the new ship's weapon.</p>}
                {error && <ErrorText>{error}</ErrorText>}
            </div>
            {underConstruction.length > 0 && <>
                <h4 className={sectionHeading}>Under Construction</h4>
                <ul className="grid gap-2" aria-label="Ships under construction">
                    {underConstruction.map((ship) => <li key={ship.id} className="flex items-center gap-3 rounded-md border border-line bg-ink px-3 py-2">
                        <ShipPortrait faction={ship.faction} type={ship.type} className="w-10 shrink-0 opacity-60" />
                        <Tooltip label={ship.name} overflowOnly className="flex min-w-0 flex-1"><span className="min-w-0 truncate">{ship.name}</span></Tooltip>
                        <span className="text-sm tabular-nums text-gold">
                            <span className="sr-only">Ready in </span>{countdown(ship.completesAt, now)}
                        </span>
                    </li>)}
                </ul>
            </>}
        </div>
    </div>;
}

interface UpgradeTabProps {
    ships: Ship[];
    locked: ReadonlyMap<number, string>;
    now: number;
    shipyard: Shipyard;
    mastery: Mastery;
    gold: number;
    onUpgrade: (shipId: number, part: string) => Promise<void>;
    initialShipId: number | null;
}

function UpgradeTab({ ships, locked, now, shipyard, mastery, gold, onUpgrade, initialShipId }: UpgradeTabProps) {
    const [selectedId, setSelectedId] = useState<number | null>(initialShipId);
    const [pendingPart, setPendingPart] = useState<string | null>(null);
    const [error, setError] = useState('');
    const selected = ships.find((ship) => ship.id === selectedId) ?? ships[0];

    if (!selected) return <p className="text-muted">No owned ships to upgrade.</p>;

    const design = shipyard.designs.find((entry) => entry.type === selected.type && entry.faction === selected.faction);
    const repairing = isUnderRepair(selected, now);

    async function upgrade(ship: Ship, part: string, label: string) {
        setPendingPart(part);
        setError('');

        try {
            await onUpgrade(ship.id, part);
            showNotice(`${label} upgraded.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPendingPart(null);
        }
    }

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <ul className="grid auto-rows-fr content-start gap-2 self-start" aria-label="Owned ships">
            {ships.map((ship) => <li key={ship.id}>
                <button type="button" aria-pressed={selected.id === ship.id} className={listButton}
                    onClick={() => { setSelectedId(ship.id); setError(''); }}>
                    <ShipPortrait faction={ship.faction} type={ship.type} className="w-12 shrink-0" />
                    <span className="grid min-w-0 gap-0.5">
                        <Tooltip label={ship.name} overflowOnly className="flex min-w-0"><strong className="truncate">{ship.name}</strong></Tooltip>
                        <span className="text-xs capitalize text-muted">{ship.type}</span>
                        {isUnderRepair(ship, now) && <span className="text-xs font-semibold text-enemy">Under repair</span>}
                        {locked.has(ship.id) && <span className="text-xs font-semibold text-gold">{locked.get(ship.id)}</span>}
                    </span>
                </button>
            </li>)}
        </ul>
        <div className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="flex items-center gap-4">
                <div className="grid h-20 w-24 shrink-0 place-items-center">
                    <ShipPortrait faction={selected.faction} type={selected.type} className="h-full max-w-full" />
                </div>
                <div className="min-w-0">
                    <p className="text-sm capitalize text-muted">{selected.type}</p>
                    <h3 className="text-xl font-bold wrap-anywhere">{selected.name}</h3>
                </div>
            </div>
            <h4 className={sectionHeading}>Part Upgrades</h4>
            {selected.repair && repairing && <p className="text-sm text-enemy" role="status">
                Under repair: parts can be upgraded once repairs finish in <span className="tabular-nums">{countdown(selected.repair.completesAt, now)}</span>.
            </p>}
            {locked.has(selected.id) && <p className="text-sm text-gold" role="status">{locked.get(selected.id)}: parts can be upgraded once the ship is back in port.</p>}
            <ul className="grid gap-2" aria-label="Ship parts">
                {parts.map(([key, label, part, stat]) => {
                    const level = selected.upgrades[key];
                    const cost = selected.upgradeCosts[part];
                    const maxed = cost === null;
                    const bonus = shipyard.upgradeBonusPercent[part];
                    const unit = stats.find(([statKey]) => statKey === stat)?.[2] ?? '';
                    const next = design && capped(Math.round(design.stats[stat] * (100 + (level + 1) * bonus) / 100) + masteryFor(mastery, selected.type).bonuses[stat], mastery.caps[stat]);

                    return <li key={key} className="flex flex-wrap items-center justify-between gap-3 rounded-md border border-line bg-ink px-3 py-2">
                        <div className="grid gap-0.5">
                            <strong>{label} <span className="text-gold">+{level}</span>
                                <span className="text-sm font-normal text-muted"> / {shipyard.maxUpgradeLevel}</span></strong>
                            <span className="text-xs text-muted">
                                {stats.find(([statKey]) => statKey === stat)?.[1]}: {selected.stats[stat]}{unit}
                                {!maxed && next !== undefined && <> → <span className="text-success">{next}{unit}</span></>}
                            </span>
                        </div>
                        <div className="flex items-center gap-3">
                            {!maxed && <span className="text-sm font-semibold text-gold">{cost.toLocaleString()} gold</span>}
                            <Button disabled={maxed || repairing || locked.has(selected.id) || pendingPart !== null || gold < cost}
                                aria-label={maxed ? undefined : `Upgrade ${label.toLowerCase()} for ${cost.toLocaleString()} gold`}
                                onClick={() => upgrade(selected, part, label)}>
                                <SwapLabel current={maxed ? 'Max Level' : pendingPart === part ? 'Upgrading…' : 'Upgrade'} labels={['Upgrade', 'Upgrading…', 'Max Level']} />
                            </Button>
                        </div>
                    </li>;
                })}
            </ul>
            {error && <ErrorText>{error}</ErrorText>}
        </div>
    </div>;
}
