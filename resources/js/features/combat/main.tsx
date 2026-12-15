import { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Anchor, Hourglass, LocateFixed, Shield, BookOpen, Swords, X } from 'lucide-react';
import { errorMessage } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { SkillIcon } from '../../shared/SkillIcon';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { WeaponName } from '../../shared/WeaponName';
import { targetingLabel } from '../../shared/weaponData';
import { Button, ErrorText, FrameLayers, framedBox, woodTexture } from '../../shared/ui';
import { chooseBackground } from './backgrounds';
import { activateSkill, activeUnit, attack, buildLoadouts, buildUnits, canWait, enemySkill, enemyTargets, guard, skillBlocker, skillTargetsToSelect, startBattle, targetsToSelect, unitById, wait } from './battle';
import type { Battle, Unit } from './battle';
import { BattleScene } from './BattleScene';
import { BattleSetup } from './BattleSetup';
import { loadCatalog } from './catalog';
import type { CaptainSkill, Catalog } from './catalog';
import { loadConfig, saveConfig } from './config';
import type { BattleConfig } from './config';
import '../../../css/app.css';

const actionButton = 'size-[72px] shrink-0 flex-col gap-1 px-1 py-1 text-[.78rem] max-[510px]:size-14 max-[510px]:gap-0.5 max-[510px]:text-[.7rem]';
const label = 'text-[.72rem] font-bold uppercase tracking-[.12em]';

/** The action the player is choosing targets for. */
type Choosing = { kind: 'attack' } | { kind: 'skill'; skill: CaptainSkill };

const newBattle = (catalog: Catalog, config: BattleConfig) => startBattle(buildUnits(catalog, config), buildLoadouts(catalog, config));

function CombatPage() {
    const [catalog, setCatalog] = useState<Catalog | null>(null);
    const [error, setError] = useState('');

    useEffect(() => {
        const controller = new AbortController();
        loadCatalog(controller.signal)
            .then((result) => { if (!controller.signal.aborted) setCatalog(result); })
            .catch((failure: unknown) => { if (!controller.signal.aborted) setError(errorMessage(failure)); });
        return () => controller.abort();
    }, []);

    return (
        <main className="mx-auto max-w-[1520px] px-8 pb-9 max-[820px]:px-3.5 max-[510px]:px-2">
            <header className="flex items-center justify-between gap-4 py-4 max-[510px]:px-1">
                <span className="flex items-center font-display text-lg font-bold text-gold">
                    <span className="mr-2 inline-grid size-8 place-items-center border border-brass bg-raised" aria-hidden="true"><Anchor className="size-4" /></span> Naval Battle
                </span>
                <span className={`${label} text-right text-muted`}>Blackwater Passage</span>
            </header>
            {error ? <ErrorText>{error}</ErrorText>
                : catalog ? <Encounter catalog={catalog} />
                : <p className="text-muted" role="status">Preparing the battle…</p>}
        </main>
    );
}

function Encounter({ catalog }: { catalog: Catalog }) {
    const [config, setConfig] = useState(() => loadConfig(catalog));
    const [battle, setBattle] = useState(() => newBattle(catalog, config));
    const [battleKey, setBattleKey] = useState(0);
    const [configuring, setConfiguring] = useState(false);
    const [targeting, setTargeting] = useState<Choosing | null>(null);
    const [skillsOpen, setSkillsOpen] = useState(false);
    const [selected, setSelected] = useState<string[]>([]);
    const attackButton = useRef<HTMLButtonElement>(null);
    const active = activeUnit(battle);
    const playerTurn = active?.side === 'player';
    const enemyTurn = active?.side === 'enemy';
    const needed = !active || !targeting ? 0
        : targeting.kind === 'skill' ? skillTargetsToSelect(battle, active, targeting.skill) : targetsToSelect(battle, active);
    const loadout = battle.loadouts.player;
    /** At least one loadout skill can still be activated by the active ship this turn. */
    const skillUsable = !!active && battle.loadouts[active.side].some((skill) => skillBlocker(battle, active, skill) === null);
    const selecting = targeting !== null && playerTurn;
    const ready = selecting && selected.length === needed;
    const enemies = config.enemy;
    const background = chooseBackground(config.background);

    useEffect(() => {
        if (!enemyTurn || configuring) return;
        const timer = window.setTimeout(() => setBattle((state) => {
            // The enemy activates its first usable loadout skill, which does not end its turn, then attacks.
            const plan = enemySkill(state);
            const next = plan ? activateSkill(state, plan.skillId, plan.targets) : state;
            return next.outcome ? next : attack(next, enemyTargets(next));
        }), 1600);
        return () => window.clearTimeout(timer);
    }, [enemyTurn, configuring, battle]);

    function restart(next: BattleConfig = config) {
        setBattle(newBattle(catalog, next));
        setBattleKey((key) => key + 1);
        cancelTargeting();
    }

    function apply(next: BattleConfig) {
        saveConfig(next);
        setConfig(next);
        setConfiguring(false);
        restart(next);
    }

    function finish(next: Battle) {
        setBattle(next);
        cancelTargeting();
        if (activeUnit(next)?.side === 'player') attackButton.current?.focus();
    }

    function cancelTargeting() {
        setTargeting(null);
        setSelected([]);
        setSkillsOpen(false);
    }

    function startAttack() {
        if (!playerTurn) return;
        if (targetsToSelect(battle, active) === 0) finish(attack(battle, []));
        else if (targeting?.kind === 'attack') cancelTargeting();
        else { cancelTargeting(); setTargeting({ kind: 'attack' }); }
    }

    /** Opening or closing the popup changes nothing in the battle. */
    function toggleSkills() {
        if (!playerTurn) return;
        const open = !skillsOpen;
        cancelTargeting();
        setSkillsOpen(open);
    }

    function chooseSkill(skill: CaptainSkill) {
        if (!playerTurn || skillBlocker(battle, active, skill)) return;
        setSkillsOpen(false);
        if (skillTargetsToSelect(battle, active, skill) === 0) activated(activateSkill(battle, skill.id, []));
        else { setTargeting({ kind: 'skill', skill }); setSelected([]); }
    }

    /** A skill keeps the ship's turn: stay on it, ready to Attack or Guard. */
    function activated(next: Battle) {
        setBattle(next);
        setTargeting(null);
        setSelected([]);
        attackButton.current?.focus();
    }

    function confirmTargets() {
        if (!ready || !targeting) return;
        if (targeting.kind === 'skill') activated(activateSkill(battle, targeting.skill.id, selected));
        else finish(attack(battle, selected));
    }

    function select(id: string) {
        setSelected((current) => current.includes(id)
            ? current.filter((entry) => entry !== id)
            : [...current, id].slice(-needed));
    }

    const status = playerTurn
        ? selecting ? (needed > 1 ? `${selected.length}/${needed}` : '')
        : battle.skillThisTurn ? 'Skill used: Attack or Guard' : 'Choose an action'
        : enemyTurn ? 'Enemy action' : 'Encounter ended';

    return <>
        <div className="flex flex-wrap items-center justify-between gap-4 pt-4 pb-4 max-[510px]:px-1">
            <div>
                <p className={`${label} mb-1 text-gold`}>{enemies.length === 1 ? 'Boss encounter' : 'Fleet encounter'}</p>
                <h1 className="text-3xl font-bold">{enemies.length === 1 ? enemies[0].name : `${enemies.length} Enemy Ships`}</h1>
            </div>
            <div className="flex flex-wrap gap-2">
                <Button className="whitespace-nowrap text-[.82rem]" aria-expanded={configuring} onClick={() => setConfiguring((value) => !value)}>Configure Battle</Button>
                <Button className="whitespace-nowrap text-[.82rem]" onClick={() => restart()}>Restart Battle</Button>
            </div>
        </div>

        {configuring && <div className="mb-4">
            <BattleSetup catalog={catalog} config={config} onApply={apply} onCancel={() => setConfiguring(false)} />
        </div>}

        {/* Hidden, not unmounted, while configuring so the battle scene keeps its state. Battlefield left, log right on wide screens. */}
        {/* On wide screens the battlefield keeps its viewport-fitted width and the log fills the rest, matching its height. */}
        <div className={`flex flex-col gap-3 lg:flex-row ${configuring ? 'hidden' : ''}`}>
        <section className="mx-auto w-full max-w-[min(100%,calc(100svh-9rem))] shrink-0 overflow-hidden rounded-[9px] border border-brass bg-deep
            lg:mx-0 lg:w-[min(calc(100%-20rem),calc(100svh-9rem))] lg:max-w-none" aria-label="Battlefield" onKeyDown={(event) => {
            if (event.key !== 'Escape' || (!selecting && !skillsOpen)) return;
            cancelTargeting();
            attackButton.current?.focus();
        }}>
            <div className="relative">
                <BattleScene key={battleKey} battle={battle} background={background} selecting={selecting} selected={selected} onSelect={select} />
                <div className="absolute top-[15px] left-[15px] flex items-center gap-2 rounded border border-brass bg-deep/95 px-2 py-[5px]
                    max-[510px]:top-[5px] max-[510px]:left-[5px] max-[510px]:gap-[5px] max-[510px]:px-[5px] max-[510px]:py-[3px]">
                    <span className={`${label} whitespace-nowrap text-gold max-[510px]:text-[.62rem]`}>Round {String(battle.round).padStart(2, '0')}</span>
                    {battle.queue.length > 0 && (
                        <ol className="flex gap-1" aria-label="Turn order">
                            {battle.queue.map((id, index) => {
                                const unit = unitById(battle, id)!;
                                return <li key={id} aria-current={index === 0 ? 'step' : undefined} title={unit.name}
                                    className={`grid size-9 shrink-0 place-items-center overflow-hidden rounded border border-line p-0.5 aria-[current]:border-gold max-[510px]:size-7 ${unit.side === 'enemy' ? 'bg-enemy-deep' : 'bg-raised'}`}>
                                    <ShipPortrait faction={unit.faction} type={unit.type} className="h-full max-w-full" />
                                    <span className="sr-only">{unit.name}</span>
                                </li>;
                            })}
                        </ol>
                    )}
                </div>
                {/* Bottom row over the battlefield: actions on the left, the acting ship's weapon on the right. Stacks below it on narrow screens. */}
                <div className="pointer-events-none absolute inset-x-[15px] bottom-[15px] flex items-stretch justify-between gap-3
                    max-[760px]:pointer-events-auto max-[760px]:static max-[760px]:flex-col max-[760px]:items-stretch max-[760px]:gap-2 max-[760px]:border-t max-[760px]:border-brass max-[760px]:p-2">
                <section className="pointer-events-auto w-min rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2"
                    aria-label="Actions">
                    <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5">
                        <h2 className="text-lg font-bold" aria-live="polite">{active ? `${active.name}’s Turn` : battle.outcome}</h2>
                        <span className="text-xs text-muted" aria-live="polite">{status}</span>
                    </div>
                    <div className="mt-1.5 flex gap-1.5">
                        <Button ref={attackButton} variant="primary" className={actionButton} disabled={!playerTurn} aria-pressed={active && targetsToSelect(battle, active) > 0 ? targeting?.kind === 'attack' : undefined}
                            onClick={startAttack}><Swords className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Attack</Button>
                        <Button className={actionButton} disabled={!playerTurn || !skillUsable}
                            title={loadout.length === 0 ? 'No skills in the loadout' : battle.skillThisTurn ? 'A skill has already been used this turn'
                                : !skillUsable ? 'No usable skills left' : undefined}
                            aria-haspopup="dialog" aria-expanded={skillsOpen || targeting?.kind === 'skill'}
                            onClick={toggleSkills}><BookOpen className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Skill</Button>
                        <Button className={actionButton} disabled={!playerTurn} onClick={() => finish(guard(battle))}><Shield className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Guard</Button>
                        <Button className={actionButton} disabled={!playerTurn || !canWait(battle)} onClick={() => finish(wait(battle))}><Hourglass className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Wait</Button>
                        <Button variant="confirm" className={`${actionButton} ${selecting ? '' : 'invisible'}`} disabled={!ready} aria-hidden={!selecting} onClick={confirmTargets}><LocateFixed className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Confirm</Button>
                    </div>
                </section>
                {active && <section className="pointer-events-auto flex w-[22rem] items-center rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2"
                    aria-labelledby="combat-weapon-heading">
                    <div className="flex w-full items-center gap-3">
                        <WeaponIcon icon={active.weapon.icon} className="h-24 w-28 shrink-0 max-[510px]:h-16 max-[510px]:w-20" />
                        <div className="min-w-0 flex-1">
                            <h2 id="combat-weapon-heading" className="font-bold"><WeaponName name={active.weapon.name} rarity={active.weapon.rarity} enhancement={active.weapon.enhancement} /></h2>
                        <dl className="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs">
                            <dt className="text-muted">Damage</dt><dd className="text-right font-semibold">{Math.round(active.weapon.damage * 10) / 10}</dd>
                            <dt className="text-muted">Accuracy</dt><dd className="text-right font-semibold">{active.weapon.accuracy}%</dd>
                            <dt className="text-muted">Targeting</dt><dd className="text-right font-semibold">{targetingLabel(active.weapon)}</dd>
                        </dl>
                        </div>
                    </div>
                </section>}
                </div>
                {skillsOpen && playerTurn && <SkillPopup battle={battle} unit={active} onChoose={chooseSkill} onClose={() => setSkillsOpen(false)} />}
                {battle.outcome && (
                    <div className="absolute inset-0 grid content-center justify-items-center gap-2.5 bg-ink/80">
                        <p>{battle.outcome === 'Victory' ? 'Passage secured' : 'Your fleet has fallen'}</p>
                        <h2 className="text-[clamp(1.8rem,5vw,3.6rem)] font-bold text-gold">{battle.outcome}</h2>
                        <Button variant="primary" onClick={() => restart()}>Play Again</Button>
                    </div>
                )}
            </div>
        </section>

        {/* Positioned out of flow on wide screens so the row takes the battlefield's height and the log scrolls within it. */}
        <div className="relative min-w-0 lg:flex-1">
        <section className={`flex flex-col ${framedBox.panel} lg:absolute lg:inset-0`} aria-labelledby="battle-log-heading">
            <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
            <h2 id="battle-log-heading" className="text-lg font-bold">Battle Log</h2>
            {/* Newest first. */}
            <ol className="grid max-h-[min(60svh,32rem)] min-h-0 flex-1 content-start gap-[3px] overflow-y-auto pt-1.5 pr-1 text-[.8rem] text-muted lg:max-h-none" aria-live="polite">
                {battle.log.slice().reverse().map((entry, index) => <li key={battle.log.length - index}>{entry}</li>)}
            </ol>
        </section>
        </div>
        </div>
    </>;
}

interface SkillPopupProps {
    battle: Battle;
    unit: Unit;
    onChoose: (skill: CaptainSkill) => void;
    onClose: () => void;
}

/** The side's loadout. Consumed and ineligible skills stay listed, disabled, with the reason. Picking a skill only selects it; Confirm activates it. */
function SkillPopup({ battle, unit, onChoose, onClose }: SkillPopupProps) {
    const first = useRef<HTMLButtonElement>(null);
    const [picked, setPicked] = useState<CaptainSkill | null>(null);
    useEffect(() => first.current?.focus(), []);

    return <div role="dialog" aria-labelledby="skill-popup-heading" data-scroll-lock
        className="absolute top-1/2 left-1/2 z-10 grid max-h-[calc(100%-1rem)] w-[26rem] max-w-[calc(100%-1rem)] -translate-x-1/2 -translate-y-1/2 gap-2 overflow-y-auto rounded border border-brass bg-deep/95 p-3">
        <div className="flex items-center justify-between gap-2">
            <h2 id="skill-popup-heading" className="text-lg font-bold">Skills</h2>
            <button type="button" className="grid size-8 place-items-center rounded text-muted hover:text-text" aria-label="Close skills" onClick={onClose}>
                <X className="size-5" aria-hidden="true" />
            </button>
        </div>
        <ul className="grid gap-1.5">
            {battle.loadouts[unit.side].map((skill, index) => {
                const blocker = skillBlocker(battle, unit, skill);
                return <li key={skill.id}>
                    <button ref={index === 0 ? first : undefined} type="button" disabled={blocker !== null} aria-pressed={picked?.id === skill.id}
                        onClick={() => setPicked(picked?.id === skill.id ? null : skill)}
                        className="flex w-full items-start gap-3 rounded border border-line bg-raised px-3 py-2 text-left enabled:hover:border-gold disabled:opacity-50 aria-pressed:border-gold aria-pressed:bg-gold/15">
                        <SkillIcon skillId={skill.id} className="size-12 shrink-0" />
                        <span className="grid gap-0.5">
                            <strong className="text-sm">{skill.name}</strong>
                            <span className="text-xs text-muted">{skill.description}</span>
                            {blocker && <span className="text-xs font-semibold text-enemy">{blocker}</span>}
                        </span>
                    </button>
                </li>;
            })}
        </ul>
        <Button variant="confirm" disabled={picked === null} onClick={() => picked && onChoose(picked)}>
            Confirm
        </Button>
    </div>;
}

createRoot(document.getElementById('app')!).render(<CombatPage />);
