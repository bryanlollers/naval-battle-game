import { useState } from 'react';
import type { FormEvent } from 'react';
import { countdown } from '../../shared/countdown';
import { errorMessage } from '../../shared/request';
import { showNotice } from '../../shared/notice';
import type { Faction } from '../../shared/FactionBadge';
import { SkillIcon } from '../../shared/SkillIcon';
import { Select } from '../../shared/Select';
import { Button, ErrorText, Field, insetPanel, Panel, ProgressBar, SwapLabel, woodTexture } from '../../shared/ui';
import { researchState } from './skillData';
import type { FactionSkill, ResearchState, SkillEntry, SkillLoadout, Skills } from './skillData';
import { Tooltip } from '../../shared/Tooltip';
import { MasteryTab } from './MasteryTab';
import type { Mastery, MasteryDraft, MasteryShipType } from '../../shared/masteryData';
import type { Ship, ShipyardDesign } from '../../shared/shipData';

interface CaptainsQuartersPageProps {
    skills: Skills;
    faction: Faction;
    gold: number;
    now: number;
    mastery: Mastery;
    ships: Ship[];
    designs: ShipyardDesign[];
    onResearch: (skillId: string) => Promise<void>;
    onSaveLoadout: (position: number, name: string, skillIds: string[]) => Promise<void>;
    onActivateLoadout: (position: number) => Promise<void>;
    onAllocateMastery: (allocations: MasteryDraft) => Promise<void>;
    onResetMastery: (shipType: MasteryShipType | 'all') => Promise<void>;
}

const tabs = [['research', 'Skill Research'], ['loadout', 'Skill Loadout'], ['mastery', 'Mastery Points']] as const;
type Tab = (typeof tabs)[number][0];

const sectionHeading = 'text-sm font-semibold uppercase tracking-wider text-gold';
const stateLabels: Record<ResearchState, string> = { locked: 'Locked', available: 'Available', researching: 'Researching', learned: 'Learned' };

export function CaptainsQuartersPage(props: CaptainsQuartersPageProps) {
    const [tab, setTab] = useState<Tab>('research');

    return <Panel>
        <div role="tablist" aria-label="Captain's Quarters sections" className="mb-5 flex gap-2 border-b border-line pb-3">
            {tabs.map(([id, label]) => <Button key={id} role="tab" id={`quarters-tab-${id}`} aria-selected={tab === id}
                aria-controls={`quarters-panel-${id}`} className="aria-selected:border-gold aria-selected:bg-gold/15" onClick={() => setTab(id)}>
                {label}
                {id === 'mastery' && props.mastery.available > 0 && <span className="ml-2 rounded-full bg-gold px-1.5 text-xs font-bold text-ink"
                    aria-label={`${props.mastery.available} available`}>{props.mastery.available}</span>}
            </Button>)}
        </div>
        <div role="tabpanel" id={`quarters-panel-${tab}`} aria-labelledby={`quarters-tab-${tab}`}>
            {tab === 'research' && <ResearchTab skills={props.skills} faction={props.faction} gold={props.gold} now={props.now} onResearch={props.onResearch} />}
            {tab === 'loadout' && <LoadoutTab skills={props.skills} now={props.now} onSave={props.onSaveLoadout} onActivate={props.onActivateLoadout} />}
            {tab === 'mastery' && <MasteryTab mastery={props.mastery} ships={props.ships} designs={props.designs}
                gold={props.gold} onAllocate={props.onAllocateMastery} onReset={props.onResetMastery} />}
        </div>
    </Panel>;
}

const targetLabels = { self: 'Own ship', enemy: 'One enemy', allies: 'All allies', enemies: 'All enemies' } as const;

/** The permanent faction skill, listed first among the skills: learned at onboarding, never researched or equipped. */
function FactionSkillItem({ skill, faction }: { skill: FactionSkill; faction: Faction }) {
    return <li className={`grid content-start gap-2 rounded-lg bg-deep p-3 ${woodTexture} ${insetPanel}`}>
        <div className="flex items-center gap-3">
            <SkillIcon skillId={skill.id} className="size-12 shrink-0" />
            <strong className="flex-1">{skill.name}</strong>
            <span className="text-xs font-semibold text-success">Learned</span>
        </div>
        <p className="text-sm text-muted">{skill.description}</p>
        <p className="text-xs text-gold">{faction.name} exclusive skill · {targetLabels[skill.target]}</p>
    </li>;
}

interface ResearchTabProps {
    skills: Skills;
    faction: Faction;
    gold: number;
    now: number;
    onResearch: (skillId: string) => Promise<void>;
}

function ResearchProgress({ name, startedAt, completesAt, now }: { name: string; startedAt: string; completesAt: string; now: number }) {
    const start = Date.parse(startedAt);
    const end = Date.parse(completesAt);
    return <ProgressBar value={Math.min(now, end) - start} max={Math.max(1, end - start)} label={`${name} research progress`} />;
}

function ResearchTab({ skills, faction, gold, now, onResearch }: ResearchTabProps) {
    const [pending, setPending] = useState<string | null>(null);
    const [error, setError] = useState('');
    const active = skills.catalog.find((skill) => researchState(skill, now) === 'researching');

    async function research(skill: SkillEntry) {
        setPending(skill.id);
        setError('');

        try {
            await onResearch(skill.id);
            showNotice(`Research on ${skill.name} has begun.`);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(null);
        }
    }

    return <div className="grid gap-5">
        <div className={`grid gap-2 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`} role="status">
            {active && active.completesAt
                ? <>
                    <p>Researching <strong>{active.name}</strong>: ready in <span className="font-semibold text-gold">{countdown(active.completesAt, now)}</span></p>
                    {active.startedAt && <ResearchProgress name={active.name} startedAt={active.startedAt} completesAt={active.completesAt} now={now} />}
                </>
                : <p className="text-muted">No research in progress. Only one skill can be researched at a time.</p>}
        </div>
        {error && <ErrorText>{error}</ErrorText>}
        <ul className="grid gap-2 md:grid-cols-2" aria-label="Skills">
            {skills.factionSkill && <FactionSkillItem skill={skills.factionSkill} faction={faction} />}
            {skills.catalog.map((skill) => {
                const state = researchState(skill, now);
                const short = gold < skill.researchCost;
                return <li key={skill.id} className={`grid content-start gap-2 rounded-lg bg-deep p-3 ${woodTexture} ${insetPanel}`}>
                    <div className="flex items-center gap-3">
                        <SkillIcon skillId={skill.id} className={`size-12 shrink-0 ${state === 'locked' ? 'grayscale' : ''}`} />
                        <strong className="flex-1">{skill.name}</strong>
                        <span className={`text-xs font-semibold ${state === 'learned' ? 'text-success' : state === 'locked' ? 'text-muted' : 'text-gold'}`}>
                            {stateLabels[state]}
                        </span>
                    </div>
                    <p className="text-sm text-muted">{skill.description}</p>
                    {state === 'locked' && <p className="text-xs text-muted">Unlocks for research when {skill.sea} opens.</p>}
                    {state === 'researching' && skill.completesAt && <p className="text-xs text-gold">Ready in {countdown(skill.completesAt, now)}</p>}
                    {state === 'available' && <div className="flex flex-wrap items-center gap-3">
                        <Button variant="primary" disabled={pending !== null || active !== undefined || short} onClick={() => research(skill)}>
                            <SwapLabel current={pending === skill.id ? 'Researching…' : 'Research'} labels={['Research', 'Researching…']} />
                        </Button>
                        <span className="text-xs text-muted"><span className="font-semibold text-gold">{skill.researchCost.toLocaleString()} gold</span> · {skill.researchHours} h</span>
                    </div>}
                </li>;
            })}
        </ul>
    </div>;
}

interface LoadoutTabProps {
    skills: Skills;
    now: number;
    onSave: (position: number, name: string, skillIds: string[]) => Promise<void>;
    onActivate: (position: number) => Promise<void>;
}

function LoadoutTab({ skills, now, onSave, onActivate }: LoadoutTabProps) {
    const [position, setPosition] = useState(skills.activeLoadout);
    const loadout = skills.loadouts.find((entry) => entry.position === position) ?? skills.loadouts[0];
    const learned = skills.catalog.filter((skill) => researchState(skill, now) === 'learned');

    return <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
        <ul className="grid content-start gap-2" aria-label="Loadout presets">
            {skills.loadouts.map((entry) => <li key={entry.position}>
                <button type="button" aria-pressed={entry.position === loadout.position} onClick={() => setPosition(entry.position)}
                    className="grid w-full cursor-pointer gap-0.5 rounded-md border border-line bg-deep px-3 py-2 text-left hover:border-gold aria-pressed:border-gold aria-pressed:bg-gold/10">
                    <Tooltip label={entry.name} overflowOnly className="flex min-w-0"><strong className="truncate">{entry.name}</strong></Tooltip>
                    <span className="text-xs text-muted">{entry.skillIds.length} of {skills.maxLoadoutSkills} skills</span>
                    {/* Every preset keeps the status line's space, so all are as tall as the active one. */}
                    <span className={`text-xs font-semibold text-gold ${entry.position === skills.activeLoadout ? '' : 'invisible'}`}
                        aria-hidden={entry.position !== skills.activeLoadout || undefined}>Active in battle</span>
                </button>
            </li>)}
        </ul>
        {/* Keyed so the form starts from the saved values of whichever preset is selected. */}
        <LoadoutEditor key={loadout.position} loadout={loadout} learned={learned} factionSkill={skills.factionSkill}
            catalog={skills.catalog} maxSkills={skills.maxLoadoutSkills} active={loadout.position === skills.activeLoadout}
            onSave={onSave} onActivate={onActivate} />
    </div>;
}

interface LoadoutEditorProps {
    loadout: SkillLoadout;
    factionSkill: FactionSkill | null;
    learned: SkillEntry[];
    catalog: SkillEntry[];
    maxSkills: number;
    active: boolean;
    onSave: (position: number, name: string, skillIds: string[]) => Promise<void>;
    onActivate: (position: number) => Promise<void>;
}

function LoadoutEditor({ loadout, factionSkill, learned, catalog, maxSkills, active, onSave, onActivate }: LoadoutEditorProps) {
    const [name, setName] = useState(loadout.name);
    const [slots, setSlots] = useState(() => Array.from({ length: maxSkills }, (_, slot) => loadout.skillIds[slot] ?? ''));
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const chosen = slots.filter((id) => id !== '');
    const dirty = name !== loadout.name || chosen.join() !== loadout.skillIds.join();

    async function run(action: () => Promise<void>, done: string) {
        setPending(true);
        setError('');

        try {
            await action();
            showNotice(done);
        } catch (failure) {
            setError(errorMessage(failure));
        } finally {
            setPending(false);
        }
    }

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        void run(() => onSave(loadout.position, name.trim(), chosen), 'Loadout saved.');
    }

    return <form className={`grid min-w-0 content-start gap-4 rounded-lg bg-deep p-4 ${woodTexture} ${insetPanel}`} onSubmit={submit} aria-labelledby="loadout-heading">
        <h3 id="loadout-heading" className="sr-only">Edit {loadout.name}</h3>
        <Field label="Preset name" value={name} maxLength={24} required onChange={(event) => setName(event.target.value)} />
        <fieldset className="grid gap-2">
            <legend className={`${sectionHeading} mb-2`}>Skills</legend>
            {factionSkill && <div className="grid grid-cols-[3rem_minmax(0,1fr)] items-center gap-x-3 gap-y-1 text-xs font-medium text-muted">
                <span className="col-start-2">Faction slot · always equipped</span>
                <SkillIcon skillId={factionSkill.id} className="row-start-2 size-12" />
                <p className="row-start-2 rounded-md border border-line bg-ink px-3 py-2 text-sm text-text">
                    <strong>{factionSkill.name}</strong> <span className="text-muted">— {factionSkill.description}</span>
                </p>
            </div>}
            {learned.length === 0 && <p className="text-sm text-muted">Research skills in the Skill Research tab to equip them here.</p>}
            {slots.map((skillId, slot) => (
                <label key={slot} className="grid grid-cols-[3rem_minmax(0,1fr)] items-end gap-x-3 gap-y-1 text-xs font-medium text-muted">
                    <span className="col-start-2">Slot {slot + 1}</span>
                    {skillId ? <SkillIcon skillId={skillId} className="row-start-2 size-12" />
                        : <span className="row-start-2 size-12 rounded border border-dashed border-line" aria-hidden="true" />}
                    {/* A saved skill stays listed even if it is no longer learned, so the slot shows what is stored. */}
                    <Select className="py-1.5 text-sm" value={skillId} disabled={pending}
                        onChange={(value) => setSlots(slots.map((entry, index) => (index === slot ? value : entry)))}
                        options={[{ value: '', label: 'Empty' }, ...catalog
                            .filter((skill) => skill.id === skillId || (learned.includes(skill) && !slots.includes(skill.id)))
                            .map((skill) => ({ value: skill.id, label: `${skill.name} — ${skill.description}` }))]} />
                </label>
            ))}
        </fieldset>
        <div className="flex flex-wrap items-center gap-3">
            <Button type="submit" variant="primary" disabled={pending || !dirty || name.trim() === ''}><SwapLabel current={pending ? 'Saving…' : 'Save Loadout'} labels={['Save Loadout', 'Saving…']} /></Button>
            <Button disabled={pending || active} onClick={() => void run(() => onActivate(loadout.position), `${loadout.name} is now active in battle.`)}>
                <SwapLabel current={active ? 'Active in Battle' : 'Use in Battle'} labels={['Use in Battle', 'Active in Battle']} />
            </Button>
            {error && <ErrorText>{error}</ErrorText>}
        </div>
    </form>;
}
