import { useState } from 'react';
import type { FormEvent } from 'react';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Button, ErrorText, Field, inputClass } from '../../shared/ui';
import { backgrounds } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import type { Catalog } from './catalog';
import { defaultConfig, isValid, maxFleetSize, maxLoadoutSkills, placement, shipDesign, upgradedStats, weaponDamage } from './config';
import type { BattleConfig, ShipConfig, Side } from './config';

interface Props {
    catalog: Catalog;
    config: BattleConfig;
    onApply: (config: BattleConfig) => void;
    onCancel: () => void;
}

const sideTitles: Record<Side, string> = { player: 'Player Fleet', enemy: 'Enemy Fleet' };
const columnLabels = ['Left', 'Center', 'Right'];
const selectClass = `${inputClass} py-1.5 text-sm`;
const labelClass = 'grid gap-1 text-xs font-medium text-muted';

export function BattleSetup({ catalog, config, onApply, onCancel }: Props) {
    const [draft, setDraft] = useState(config);
    const valid = isValid(draft, catalog);

    function updateFleet(side: Side, fleet: ShipConfig[]) {
        setDraft((current) => ({ ...current, [side]: fleet }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (valid) onApply(draft);
    }

    return <form className="grid gap-4 rounded-[9px] border border-brass bg-surface p-4" onSubmit={submit} aria-labelledby="setup-heading">
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 id="setup-heading" className="text-xl font-bold">Configure Battle</h2>
            <label className="flex items-center gap-2 text-sm font-medium">Background
                <select className={`${selectClass} w-auto capitalize`} value={draft.background}
                    onChange={(event) => setDraft({ ...draft, background: event.target.value as BackgroundId })}>
                    {backgrounds.map((id) => <option key={id} value={id}>{id}</option>)}
                </select>
            </label>
        </div>
        <div className="grid gap-4 lg:grid-cols-2">
            {(['player', 'enemy'] as const).map((side) => <div key={side} className="grid content-start gap-3">
                <FleetEditor side={side} catalog={catalog} fleet={draft[side]} onChange={(fleet) => updateFleet(side, fleet)} />
                <LoadoutEditor side={side} catalog={catalog} skillIds={draft.skills[side]}
                    onChange={(skillIds) => setDraft((current) => ({ ...current, skills: { ...current.skills, [side]: skillIds } }))} />
            </div>)}
        </div>
        {!valid && <ErrorText>Every ship needs a name.</ErrorText>}
        <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="primary" disabled={!valid}>Apply and Restart Battle</Button>
            <Button onClick={() => setDraft(defaultConfig)}>Reset to Default</Button>
            <Button onClick={onCancel}>Cancel</Button>
        </div>
    </form>;
}

function FleetEditor({ side, catalog, fleet, onChange }: { side: Side; catalog: Catalog; fleet: ShipConfig[]; onChange: (fleet: ShipConfig[]) => void }) {
    function add() {
        const template = fleet[fleet.length - 1];
        onChange([...fleet, {
            ...template,
            upgrades: { ...template.upgrades },
            key: `${side[0]}${Date.now()}`,
            name: `Ship ${fleet.length + 1}`,
        }]);
    }

    return <section className="grid content-start gap-3" aria-labelledby={`${side}-fleet-heading`}>
        <div className="flex items-center justify-between gap-2">
            <h3 id={`${side}-fleet-heading`} className={`text-lg font-bold ${side === 'enemy' ? 'text-enemy' : 'text-gold'}`}>{sideTitles[side]}</h3>
            <Button className="px-3 py-1" disabled={fleet.length >= maxFleetSize} onClick={add}>Add Ship</Button>
        </div>
        {fleet.map((ship, index) => (
            <ShipEditor key={ship.key} side={side} catalog={catalog} ship={ship} index={index} fleetSize={fleet.length}
                onChange={(next) => onChange(fleet.map((entry, i) => (i === index ? next : entry)))}
                onRemove={fleet.length > 1 ? () => onChange(fleet.filter((_, i) => i !== index)) : undefined} />
        ))}
    </section>;
}

/** A side's skill loadout: up to three distinct skills, usable once per battle by any of its ships. No research needed here. */
function LoadoutEditor({ side, catalog, skillIds, onChange }: { side: Side; catalog: Catalog; skillIds: string[]; onChange: (skillIds: string[]) => void }) {
    const slots = Array.from({ length: maxLoadoutSkills }, (_, slot) => skillIds[slot] ?? '');

    function choose(slot: number, skillId: string) {
        onChange(slots.map((entry, index) => (index === slot ? skillId : entry)).filter((entry) => entry !== ''));
    }

    return <fieldset className="grid gap-2 rounded-lg border border-line bg-deep p-3">
        <legend className="px-1 text-sm font-bold">{side === 'player' ? 'Player' : 'Enemy'} skill loadout</legend>
        {slots.map((skillId, slot) => (
            <label key={slot} className={labelClass}>Skill {slot + 1}
                <select className={selectClass} value={skillId} onChange={(event) => choose(slot, event.target.value)}>
                    <option value="">Empty</option>
                    {catalog.skills.filter((skill) => skill.id === skillId || !skillIds.includes(skill.id)).map((skill) => (
                        <option key={skill.id} value={skill.id}>{skill.name} — {skill.description}</option>
                    ))}
                </select>
            </label>
        ))}
    </fieldset>;
}

interface ShipEditorProps {
    side: Side;
    catalog: Catalog;
    ship: ShipConfig;
    index: number;
    fleetSize: number;
    onChange: (ship: ShipConfig) => void;
    onRemove?: () => void;
}

function ShipEditor({ side, catalog, ship, index, fleetSize, onChange, onRemove }: ShipEditorProps) {
    const design = shipDesign(catalog, ship);
    const stats = upgradedStats(catalog, ship);
    const set = (changes: Partial<ShipConfig>) => onChange({ ...ship, ...changes });
    const levels = (max: number) => Array.from({ length: max + 1 }, (_, level) => level);
    const slot = placement(side, index, fleetSize);

    return <article className="grid gap-3 rounded-lg border border-line bg-deep p-3" aria-label={ship.name || 'Unnamed ship'}>
        <div className="flex items-end gap-3">
            <ShipPortrait faction={design.faction} type={design.type} className="w-14 shrink-0" />
            <div className="min-w-0 flex-1">
                <Field label="Name" value={ship.name} maxLength={40} required onChange={(event) => set({ name: event.target.value })} />
            </div>
            {onRemove && <Button className="px-3 py-2" aria-label={`Remove ${ship.name}`} onClick={onRemove}>Remove</Button>}
        </div>
        <div className="grid grid-cols-2 gap-2">
            <label className={labelClass}>Ship
                <select className={selectClass} value={ship.designId} onChange={(event) => set({ designId: event.target.value })}>
                    {catalog.ships.map((entry) => <option key={entry.id} value={entry.id}>{entry.name}</option>)}
                </select>
            </label>
            <div className={labelClass}>Position
                <span className="py-1.5 text-sm text-text">{slot.front ? 'Front' : 'Back'} · {columnLabels[slot.flank]}</span>
            </div>
            <label className={labelClass}>Weapon
                <select className={selectClass} value={ship.weaponId} onChange={(event) => set({ weaponId: event.target.value })}>
                    {catalog.weapons.map((weapon) => <option key={weapon.id} value={weapon.id}>{weapon.name}</option>)}
                </select>
            </label>
            <div className="grid grid-cols-2 gap-2">
                <label className={labelClass}>Rarity
                    <select className={`${selectClass} capitalize`} value={ship.rarity} onChange={(event) => set({ rarity: event.target.value })}>
                        {catalog.rarities.map((rarity) => <option key={rarity.id} value={rarity.id}>{rarity.id}</option>)}
                    </select>
                </label>
                <label className={labelClass}>Enhance
                    <select className={selectClass} value={ship.enhancement} onChange={(event) => set({ enhancement: Number(event.target.value) })}>
                        {levels(catalog.maxEnhancement).map((level) => <option key={level} value={level}>+{level}</option>)}
                    </select>
                </label>
            </div>
        </div>
        <fieldset className="grid grid-cols-5 gap-2">
            <legend className="mb-1 text-xs font-medium text-muted">Part upgrades</legend>
            {catalog.parts.map((part) => (
                <label key={part.id} className="grid gap-1 text-[.7rem] text-muted">{part.label}
                    <select className={selectClass} value={ship.upgrades[part.id] ?? 0}
                        onChange={(event) => set({ upgrades: { ...ship.upgrades, [part.id]: Number(event.target.value) } })}>
                        {levels(catalog.maxPartLevel).map((level) => <option key={level} value={level}>+{level}</option>)}
                    </select>
                </label>
            ))}
        </fieldset>
        <dl className="grid grid-cols-5 gap-x-2 gap-y-1 text-center text-xs">
            {([
                ['HP', stats.hullPoints], ['ATK', stats.attack], ['DEF', stats.defense], ['ACC', `${stats.accuracy}%`], ['EVA', `${stats.evasion}%`],
                ['SPD', stats.speed], ['CRIT', `${stats.criticalChance}%`], ['CDMG', `${stats.criticalDamage}%`], ['CRES', `${stats.criticalResistance}%`],
                ['WPN', Math.round(weaponDamage(catalog, ship) * 10) / 10],
            ] as const).map(([label, value]) => <div key={label} className="rounded border border-line bg-ink px-1 py-0.5">
                <dt className="text-[.65rem] text-muted">{label}</dt>
                <dd className="font-semibold">{value}</dd>
            </div>)}
        </dl>
    </article>;
}
