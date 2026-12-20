import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { Select } from '../../shared/Select';
import { rarityText } from '../../shared/WeaponName';
import { Button, ErrorText, Field, FrameLayers, framedBox, woodTexture } from '../../shared/ui';
import { backgrounds } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import type { Catalog, ShipStats } from './catalog';
import { errorMessage, request } from '../../shared/request';
import { defaultConfig, isValid, maxFleetSize, maxLoadoutSkills, placement, shipDesign, shipRequest } from './config';
import type { BattleConfig, ShipConfig, Side } from './config';

interface Props {
    catalog: Catalog;
    config: BattleConfig;
    onApply: (config: BattleConfig) => void;
    onCancel: () => void;
}

/** A ship's battle stats and weapon damage, worked out by the server (CombatSimulatorController::preview). */
interface ShipPreview {
    stats: ShipStats;
    weaponDamage: number;
}
type FleetPreview = Record<Side, ShipPreview[]>;

/** Wait for edits to pause before asking the server for new stats. */
const previewDelayMs = 250;

/** Each draft ship's stats as the combat engine will use them: upgrades applied and caps enforced. */
function usePreview(draft: BattleConfig): { preview: FleetPreview | null; error: string } {
    const [preview, setPreview] = useState<FleetPreview | null>(null);
    const [error, setError] = useState('');
    // Names do not change stats: a blank name being typed should not fail the preview.
    const body = JSON.stringify({
        player: draft.player.map((ship) => ({ ...shipRequest(ship), name: 'Preview' })),
        enemy: draft.enemy.map((ship) => ({ ...shipRequest(ship), name: 'Preview' })),
    });

    useEffect(() => {
        const controller = new AbortController();
        const timer = window.setTimeout(() => {
            request<FleetPreview>('/combat/preview', { method: 'POST', data: JSON.parse(body) as object, signal: controller.signal })
                .then((result) => { if (!controller.signal.aborted) { setPreview(result); setError(''); } })
                .catch((failure: unknown) => { if (!controller.signal.aborted) setError(errorMessage(failure)); });
        }, previewDelayMs);
        return () => { window.clearTimeout(timer); controller.abort(); };
    }, [body]);

    return { preview, error };
}

const sideTitles: Record<Side, string> = { player: 'Player Fleet', enemy: 'Enemy Fleet' };
const columnLabels = ['Left', 'Center', 'Right'];
const selectClass = 'py-1.5 text-sm';
const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);
/** "+0" … "+max" options for upgrade and enhancement levels. */
const levelOptions = (max: number) => Array.from({ length: max + 1 }, (_, level) => level).map((level) => ({ value: String(level), label: `+${level}` }));
const labelClass = 'grid gap-1 text-xs font-medium text-muted';
/** A weapon type's name: the name of its common design, which keeps the type's name. */
const typeName = (catalog: Catalog, typeId: string) => catalog.weapons.find((weapon) => weapon.typeId === typeId && weapon.rarity === 'common')?.name ?? typeId;

export function BattleSetup({ catalog, config, onApply, onCancel }: Props) {
    const [draft, setDraft] = useState(config);
    const valid = isValid(draft, catalog);
    const { preview, error: previewError } = usePreview(draft);

    function updateFleet(side: Side, fleet: ShipConfig[]) {
        setDraft((current) => ({ ...current, [side]: fleet }));
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (valid) onApply(draft);
    }

    return <form className={`grid gap-4 ${framedBox.panel}`} onSubmit={submit} aria-labelledby="setup-heading">
        <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
        <div className="flex flex-wrap items-center justify-between gap-3">
            <h2 id="setup-heading" className="text-xl font-bold">Configure Battle</h2>
            <label className="flex items-center gap-2 text-sm font-medium">Background
                <div className="w-40"><Select className={selectClass} value={draft.background}
                    onChange={(value) => setDraft({ ...draft, background: value as BackgroundId })}
                    options={backgrounds.map((id) => ({ value: id, label: capitalize(id) }))} /></div>
            </label>
        </div>
        <div className="grid gap-4 lg:grid-cols-2">
            <div className="grid content-start gap-3">
                <FleetEditor side="player" catalog={catalog} fleet={draft.player} preview={preview?.player} onChange={(fleet) => updateFleet('player', fleet)} />
                <LoadoutEditor catalog={catalog} skillIds={draft.skills} factionSkillId={draft.factionSkillId}
                    onChange={(skills) => setDraft((current) => ({ ...current, skills }))}
                    onFactionSkillChange={(factionSkillId) => setDraft((current) => ({ ...current, factionSkillId }))} />
            </div>
            <div className="grid content-start gap-3">
                <label className={labelClass}>Opponent
                    <Select className={selectClass} value={draft.bossId ?? ''}
                        onChange={(value) => setDraft((current) => ({ ...current, bossId: value === '' ? null : value }))}
                        options={[{ value: '', label: 'Configured enemy fleet' },
                            ...catalog.bosses.map((boss) => ({ value: boss.id, label: `Boss: ${boss.name}` }))]} />
                </label>
                {draft.bossId === null
                    ? <FleetEditor side="enemy" catalog={catalog} fleet={draft.enemy} preview={preview?.enemy} onChange={(fleet) => updateFleet('enemy', fleet)} />
                    : <p className="text-sm text-muted">The boss sails its own fleet, levels and skills, as in the game.</p>}
            </div>
        </div>
        {!valid && <ErrorText>Every ship needs a name.</ErrorText>}
        {previewError && <ErrorText>Could not work out ship stats: {previewError}</ErrorText>}
        <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="primary" disabled={!valid}>Apply and Restart Battle</Button>
            <Button onClick={() => setDraft(defaultConfig)}>Reset to Default</Button>
            <Button onClick={onCancel}>Cancel</Button>
        </div>
    </form>;
}

interface FleetEditorProps {
    side: Side;
    catalog: Catalog;
    fleet: ShipConfig[];
    /** Stats by fleet position; undefined until the server answers. */
    preview?: ShipPreview[];
    onChange: (fleet: ShipConfig[]) => void;
}

function FleetEditor({ side, catalog, fleet, preview, onChange }: FleetEditorProps) {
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
            <ShipEditor key={ship.key} side={side} catalog={catalog} ship={ship} index={index} fleetSize={fleet.length} preview={preview?.[index]}
                onChange={(next) => onChange(fleet.map((entry, i) => (i === index ? next : entry)))}
                onRemove={fleet.length > 1 ? () => onChange(fleet.filter((_, i) => i !== index)) : undefined} />
        ))}
    </section>;
}

interface LoadoutEditorProps {
    catalog: Catalog;
    skillIds: string[];
    factionSkillId: string | null;
    onChange: (skillIds: string[]) => void;
    onFactionSkillChange: (factionSkillId: string | null) => void;
}

/**
 * The player fleet's skill loadout: any one faction skill plus up to three distinct universal skills, usable once per battle
 * by any of its ships. No research or faction needed here.
 */
function LoadoutEditor({ catalog, skillIds, factionSkillId, onChange, onFactionSkillChange }: LoadoutEditorProps) {
    const universal = catalog.skills.filter((skill) => skill.faction === null);
    const exclusive = catalog.skills.filter((skill) => skill.faction !== null);
    const slots = Array.from({ length: maxLoadoutSkills }, (_, slot) => skillIds[slot] ?? '');

    function choose(slot: number, skillId: string) {
        onChange(slots.map((entry, index) => (index === slot ? skillId : entry)).filter((entry) => entry !== ''));
    }

    return <fieldset className="grid gap-2 rounded-lg border border-line bg-deep p-3">
        <legend className="px-1 text-sm font-bold">Player skill loadout</legend>
        <label className={labelClass}>Faction skill
            <Select className={selectClass} value={factionSkillId ?? ''} onChange={(value) => onFactionSkillChange(value === '' ? null : value)}
                options={[{ value: '', label: 'None' }, ...exclusive.map((skill) => ({ value: skill.id, label: skill.name, inlineDescription: skill.description }))]} />
        </label>
        {slots.map((skillId, slot) => (
            <label key={slot} className={labelClass}>Skill {slot + 1}
                <Select className={selectClass} value={skillId} onChange={(value) => choose(slot, value)}
                    options={[{ value: '', label: 'Empty' }, ...universal
                        .filter((skill) => skill.id === skillId || !skillIds.includes(skill.id))
                        .map((skill) => ({ value: skill.id, label: skill.name, inlineDescription: skill.description }))]} />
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
    preview?: ShipPreview;
    onChange: (ship: ShipConfig) => void;
    onRemove?: () => void;
}

function ShipEditor({ side, catalog, ship, index, fleetSize, preview, onChange, onRemove }: ShipEditorProps) {
    const design = shipDesign(catalog, ship);
    const stats = preview?.stats;
    const value = (shown: number | undefined, unit = '') => shown === undefined ? '…' : `${shown}${unit}`;
    const set = (changes: Partial<ShipConfig>) => onChange({ ...ship, ...changes });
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
                <Select className={selectClass} value={ship.designId} onChange={(value) => set({ designId: value })}
                    options={catalog.ships.map((entry) => ({ value: entry.id, label: entry.name }))} />
            </label>
            <div className={labelClass}>Position
                <span className="py-1.5 text-sm text-text">{slot.front ? 'Front' : 'Back'} · {columnLabels[slot.flank]}</span>
            </div>
            <label className={labelClass}>Weapon
                <Select className={selectClass} value={ship.weaponId} onChange={(value) => set({ weaponId: value })}
                    options={catalog.weapons.map((weapon) => ({
                        value: weapon.id,
                        label: weapon.name,
                        labelClassName: rarityText[weapon.rarity],
                        description: `${capitalize(weapon.rarity)} ${typeName(catalog, weapon.typeId)}`,
                    }))} />
            </label>
            <label className={labelClass}>Enhance
                <Select className={selectClass} value={String(ship.enhancement)} onChange={(value) => set({ enhancement: Number(value) })}
                    options={levelOptions(catalog.maxEnhancement)} />
            </label>
            <label className={labelClass}>Level
                <Select className={selectClass} value={String(ship.level)} onChange={(value) => set({ level: Number(value) })}
                    options={Array.from({ length: catalog.maxLevel }, (_, index) => ({ value: String(index + 1), label: `Lv ${index + 1}` }))} />
            </label>
        </div>
        <fieldset className="grid grid-cols-5 gap-2">
            <legend className="mb-1 text-xs font-medium text-muted">Part upgrades</legend>
            {catalog.parts.map((part) => (
                <label key={part.id} className="grid gap-1 text-[.7rem] text-muted">{part.label}
                    <Select className={`${selectClass} px-2`} value={String(ship.upgrades[part.id] ?? 0)}
                        onChange={(value) => set({ upgrades: { ...ship.upgrades, [part.id]: Number(value) } })}
                        options={levelOptions(catalog.maxPartLevel)} />
                </label>
            ))}
        </fieldset>
        <dl aria-busy={preview === undefined} className="grid grid-cols-5 gap-x-2 gap-y-1 text-center text-xs">
            {([
                ['HP', value(stats?.hullPoints)], ['ATK', value(stats?.attack)], ['DEF', value(stats?.defense)],
                ['ACC', value(stats?.accuracy, '%')], ['EVA', value(stats?.evasion, '%')], ['SPD', value(stats?.speed)],
                ['CRIT', value(stats?.criticalChance, '%')], ['CDMG', value(stats?.criticalDamage, '%')], ['CRES', value(stats?.criticalResistance, '%')],
                ['WPN', value(preview?.weaponDamage)],
            ] as const).map(([label, value]) => <div key={label} className="rounded border border-line bg-ink px-1 py-0.5">
                <dt className="text-[.65rem] text-muted">{label}</dt>
                <dd className="font-semibold">{value}</dd>
            </div>)}
        </dl>
    </article>;
}
