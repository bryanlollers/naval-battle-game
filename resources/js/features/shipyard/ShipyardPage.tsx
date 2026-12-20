import { useState } from 'react';
import { DayProgress, daysLabel } from '../../shared/DayProgress';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import { isSalvageShipBuilt, SalvagePortrait, type SalvageShip } from '../../shared/salvage';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { isCombatDesign, parts, stats, upgradedStat } from '../../shared/shipData';
import { capped, masteryFor, type Mastery } from '../../shared/masteryData';
import type { Ship, Shipyard, ShipyardDesign } from '../../shared/shipData';
import { Button, Details, ErrorText, insetPanel, Panel, SwapLabel, woodTexture } from '../../shared/ui';
import { Tooltip } from '../../shared/Tooltip';

interface ShipyardPageProps {
    /** Ships that have finished construction. */
    ships: Ship[];
    underConstruction: Ship[];
    salvageShips: SalvageShip[];
    maxSalvageShips: number;
    currentDay: number;
    shipyard: Shipyard;
    mastery: Mastery;
    gold: number;
    /** Ships in battle, by id, with the reason: their parts cannot be upgraded. */
    locked: ReadonlyMap<number, string>;
    inventoryFull: boolean;
    onBuild: (type: string) => Promise<void>;
    onBuildSalvage: (size: string) => Promise<void>;
    onUpgrade: (shipId: number, part: string) => Promise<void>;
    /** Open on the Upgrade tab with this ship selected, e.g. when sent from Ship Management. */
    initialUpgradeShipId?: number | null;
    initialBuildDesign?: string | null;
}

const tabs = [['build', 'Build Ships'], ['upgrade', 'Upgrade Ships']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';
const listButton = 'flex h-full w-full cursor-pointer items-center gap-3 rounded-md border border-line bg-deep px-3 py-2 text-left '
    + 'hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10';

const designKey = (design: Pick<ShipyardDesign, 'category' | 'type'>) => `${design.category}:${design.type}`;

export function ShipyardPage({ ships, underConstruction, salvageShips, maxSalvageShips, currentDay, shipyard, mastery, gold, locked, inventoryFull, onBuild, onBuildSalvage, onUpgrade, initialUpgradeShipId = null, initialBuildDesign = null }: ShipyardPageProps) {
    const [tab, setTab] = useState<Tab>(initialUpgradeShipId === null ? 'build' : 'upgrade');

    return <Panel>
        <div role="tablist" aria-label="Shipyard sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`shipyard-tab-${id}`} aria-selected={tab === id}
                aria-controls={`shipyard-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>{label}</Button>)}
        </div>
        <div role="tabpanel" id={`shipyard-panel-${tab}`} aria-labelledby={`shipyard-tab-${tab}`}>
            {tab === 'build'
                ? <BuildTab designs={shipyard.designs} underConstruction={underConstruction} salvageShips={salvageShips} maxSalvageShips={maxSalvageShips} currentDay={currentDay} gold={gold}
                    inventoryFull={inventoryFull} onBuild={onBuild} onBuildSalvage={onBuildSalvage} initialDesign={initialBuildDesign} />
                : <UpgradeTab ships={ships} locked={locked} shipyard={shipyard} mastery={mastery} gold={gold} onUpgrade={onUpgrade} initialShipId={initialUpgradeShipId} />}
        </div>
    </Panel>;
}

interface BuildTabProps {
    designs: ShipyardDesign[];
    underConstruction: Ship[];
    salvageShips: SalvageShip[];
    maxSalvageShips: number;
    currentDay: number;
    gold: number;
    inventoryFull: boolean;
    onBuild: (type: string) => Promise<void>;
    onBuildSalvage: (size: string) => Promise<void>;
    initialDesign: string | null;
}

function DesignPortrait({ design, className }: { design: ShipyardDesign; className: string }) {
    return isCombatDesign(design)
        ? <ShipPortrait faction={design.faction} type={design.type} className={className} />
        : <SalvagePortrait size={design.type} className={className} />;
}

function BuildTab({ designs, underConstruction, salvageShips, maxSalvageShips, currentDay, gold, inventoryFull, onBuild, onBuildSalvage, initialDesign }: BuildTabProps) {
    const [selectedKey, setSelectedKey] = useState<string | null>(initialDesign);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const selected = designs.find((design) => designKey(design) === selectedKey) ?? designs[0];
    const groups = [
        ['combat', 'Combat Ships', designs.filter((design) => design.category === 'combat')],
        ['salvage', 'Salvage Ships', designs.filter((design) => design.category === 'salvage')],
    ] as const;

    async function build(design: ShipyardDesign) {
        setPending(true);
        setError('');

        try {
            await (isCombatDesign(design) ? onBuild(design.type) : onBuildSalvage(design.type));
            showNotice(`${design.name} is under construction. It will be ready in ${daysLabel(design.buildDays)}.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    if (!selected) return <p className="text-muted">No ship designs available.</p>;

    const owned = isCombatDesign(selected) ? [] : salvageShips.filter((ship) => ship.size === selected.type);
    const salvageFull = salvageShips.length >= maxSalvageShips;
    const combatInProgress = isCombatDesign(selected) && underConstruction.some((ship) => ship.type === selected.type);
    const blocked = isCombatDesign(selected) ? combatInProgress || inventoryFull : salvageFull;

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <div className="grid content-start gap-4">
            {groups.map(([category, heading, entries]) => entries.length > 0 && <section key={category} className="grid gap-2" aria-labelledby={`shipyard-${category}-heading`}>
                <h3 id={`shipyard-${category}-heading`} className={sectionHeading}>{heading}</h3>
                <ul className="grid content-start gap-2" aria-label={heading}>
                    {entries.map((design) => <li key={designKey(design)}>
                        <button type="button" aria-pressed={designKey(selected) === designKey(design)} className={listButton}
                            onClick={() => { setSelectedKey(designKey(design)); setError(''); }}>
                            <DesignPortrait design={design} className="w-12 shrink-0" />
                            <span className="grid min-w-0 gap-0.5">
                                <strong className={isCombatDesign(design) ? 'capitalize' : ''}>{isCombatDesign(design) ? design.type : design.name}</strong>
                                <span className="text-xs text-muted">{design.role}</span>
                                <span className="text-xs text-gold">{design.cost.toLocaleString()} gold · {daysLabel(design.buildDays)}</span>
                            </span>
                        </button>
                    </li>)}
                </ul>
            </section>)}
        </div>
        <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="grid justify-items-center gap-3 text-center">
                <div className="grid h-40 w-full place-items-center">
                    <DesignPortrait design={selected} className="h-full max-w-full" />
                </div>
                <div className="min-w-0">
                    <p className="font-display text-sm text-muted">{selected.role}</p>
                    <h3 className="text-xl font-bold">{selected.name}</h3>
                    <p className="mt-1 min-h-[3lh] text-sm text-text/80">{selected.description}</p>
                </div>
            </div>
            {isCombatDesign(selected)
                ? <>
                    <h4 className={sectionHeading}>Base Stats</h4>
                    <Details columns items={stats.map(([key, label, unit]) => [label, <>{selected.stats[key]}{unit}</>])} />
                </>
                : <>
                    <h4 className={sectionHeading}>Salvage</h4>
                    <Details columns items={[
                        ['Reward multiplier', `${selected.goldMultiplier}×`],
                        ['Owned', `${owned.length}`],
                        ['Salvage fleet', `${salvageShips.length} / ${maxSalvageShips}`],
                    ]} />
                </>}
            <div className="flex flex-wrap items-center gap-3">
                <Button variant="primary" disabled={pending || blocked || gold < selected.cost} onClick={() => build(selected)}>
                    <SwapLabel current={pending ? 'Building…' : 'Build'} labels={['Build', 'Building…']} />
                </Button>
                <span className="text-sm text-muted"><span className="font-semibold text-gold">{selected.cost.toLocaleString()} gold</span> · {daysLabel(selected.buildDays)}</span>
                {combatInProgress && <p className="text-sm text-muted">A {selected.type} is already under construction.</p>}
                {!isCombatDesign(selected) && salvageFull && <p className="text-sm text-muted">You own the maximum of {maxSalvageShips} salvage ships. Sell one in Ship Management to make room.</p>}
                {isCombatDesign(selected) && inventoryFull && <p className="text-sm text-gold" role="status">The weapon inventory is full. Move weapons to the stash to make room for the new ship's weapon.</p>}
                {error && <ErrorText>{error}</ErrorText>}
            </div>
            {(underConstruction.length > 0 || salvageShips.some((ship) => !isSalvageShipBuilt(ship, currentDay))) && <>
                <h4 className={sectionHeading}>Under Construction</h4>
                <ul className="grid gap-2" aria-label="Ships under construction">
                    {underConstruction.map((ship) => <li key={`combat-${ship.id}`} className="flex items-center gap-3 rounded-md border border-line bg-ink px-3 py-2">
                        <ShipPortrait faction={ship.faction} type={ship.type} className="w-10 shrink-0 opacity-60" />
                        <div className="min-w-0 flex-1">
                            <DayProgress label={ship.name} completesOnDay={ship.completesOnDay} currentDay={currentDay} />
                        </div>
                    </li>)}
                    {salvageShips.filter((ship) => !isSalvageShipBuilt(ship, currentDay)).map((ship) => <li key={`salvage-${ship.id}`} className="flex items-center gap-3 rounded-md border border-line bg-ink px-3 py-2">
                        <SalvagePortrait size={ship.size} className="w-10 shrink-0 opacity-60" />
                        <div className="min-w-0 flex-1">
                            <DayProgress label={ship.name} completesOnDay={ship.completesOnDay}
                                currentDay={currentDay} />
                        </div>
                    </li>)}
                </ul>
            </>}
        </div>
    </div>;
}

interface UpgradeTabProps {
    ships: Ship[];
    locked: ReadonlyMap<number, string>;
    shipyard: Shipyard;
    mastery: Mastery;
    gold: number;
    onUpgrade: (shipId: number, part: string) => Promise<void>;
    initialShipId: number | null;
}

function UpgradeTab({ ships, locked, shipyard, mastery, gold, onUpgrade, initialShipId }: UpgradeTabProps) {
    const [selectedId, setSelectedId] = useState<number | null>(initialShipId);
    const [pendingPart, setPendingPart] = useState<string | null>(null);
    const [error, setError] = useState('');
    const selected = ships.find((ship) => ship.id === selectedId) ?? ships[0];

    if (!selected) return <p className="text-muted">No owned ships to upgrade.</p>;

    const design = shipyard.designs.filter(isCombatDesign).find((entry) => entry.type === selected.type && entry.faction === selected.faction);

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
                        {locked.has(ship.id) && <span className="text-xs font-semibold text-gold">{locked.get(ship.id)}</span>}
                    </span>
                </button>
            </li>)}
        </ul>
        <div className={`grid min-w-0 grid-cols-[minmax(0,1fr)] content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`}>
            <div className="flex items-center gap-4">
                <div className="grid h-20 w-24 shrink-0 place-items-center">
                    <ShipPortrait faction={selected.faction} type={selected.type} className="h-full max-w-full" />
                </div>
                <div className="min-w-0">
                    <p className="font-display text-sm capitalize text-muted">{selected.type}</p>
                    <h3 className="text-xl font-bold wrap-anywhere">{selected.name}</h3>
                </div>
            </div>
            <h4 className={sectionHeading}>Part Upgrades</h4>
            {locked.has(selected.id) && <p className="text-sm text-gold" role="status">{locked.get(selected.id)}: parts can be upgraded once the battle ends.</p>}
            <ul className="grid gap-2" aria-label="Ship parts">
                {parts.map(([key, label, part, stat]) => {
                    const level = selected.upgrades[key];
                    const cost = selected.upgradeCosts[part];
                    const maxed = cost === null;
                    const bonus = shipyard.partGains[selected.type][part];
                    const unit = stats.find(([statKey]) => statKey === stat)?.[2] ?? '';
                    const next = design && capped(upgradedStat(design.stats[stat], level + 1, bonus) + masteryFor(mastery, selected.type).bonuses[stat], mastery.caps[stat]);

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
                            <Button disabled={maxed || locked.has(selected.id) || pendingPart !== null || gold < cost}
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
