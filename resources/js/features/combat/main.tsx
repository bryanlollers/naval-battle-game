import { useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { Anchor, Hourglass, LocateFixed, Shield, Sparkles, Swords } from 'lucide-react';
import { errorMessage } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { targetingLabel } from '../../shared/weaponData';
import { Button, ErrorText } from '../../shared/ui';
import { chooseBackground } from './backgrounds';
import { activateSkill, activeUnit, attack, buildUnits, canWait, describeModifiers, enemyTargets, guard, skillBlocker, skillTargetsToSelect, startBattle, targetsToSelect, unitById, wait } from './battle';
import type { Battle } from './battle';
import { BattleScene } from './BattleScene';
import { BattleSetup } from './BattleSetup';
import { loadCatalog } from './catalog';
import type { Catalog } from './catalog';
import { loadConfig, saveConfig } from './config';
import type { BattleConfig } from './config';
import '../../../css/app.css';

const actionButton = 'size-[72px] shrink-0 flex-col gap-1 px-1 py-1 text-[.78rem] max-[510px]:size-14 max-[510px]:gap-0.5 max-[510px]:text-[.7rem]';
const label = 'text-[.72rem] font-bold uppercase tracking-[.12em]';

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
    const [battle, setBattle] = useState(() => startBattle(buildUnits(catalog, config)));
    const [battleKey, setBattleKey] = useState(0);
    const [configuring, setConfiguring] = useState(false);
    /** The action the player is choosing targets for. */
    const [targeting, setTargeting] = useState<'attack' | 'skill' | null>(null);
    const [selected, setSelected] = useState<string[]>([]);
    const attackButton = useRef<HTMLButtonElement>(null);
    const active = activeUnit(battle);
    const playerTurn = active?.side === 'player';
    const enemyTurn = active?.side === 'enemy';
    const needed = !active ? 0 : targeting === 'skill' ? skillTargetsToSelect(battle, active) : targetsToSelect(battle, active);
    const skillBlocked = active ? skillBlocker(battle, active) : 'No active ship';
    const selecting = targeting !== null && playerTurn;
    const ready = selecting && selected.length === needed;
    const enemies = config.enemy;
    const background = chooseBackground(config.background);

    useEffect(() => {
        if (!enemyTurn || configuring) return;
        const timer = window.setTimeout(() => setBattle((state) => attack(state, enemyTargets(state))), 1600);
        return () => window.clearTimeout(timer);
    }, [enemyTurn, configuring, battle]);

    function restart(next: BattleConfig = config) {
        setBattle(startBattle(buildUnits(catalog, next)));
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
    }

    function startAttack() {
        if (!playerTurn) return;
        if (targetsToSelect(battle, active) === 0) finish(attack(battle, []));
        else if (targeting === 'attack') cancelTargeting();
        else { setTargeting('attack'); setSelected([]); }
    }

    function startSkill() {
        if (!playerTurn || skillBlocked) return;
        if (skillTargetsToSelect(battle, active) === 0) finish(activateSkill(battle, active.id, []));
        else if (targeting === 'skill') cancelTargeting();
        else { setTargeting('skill'); setSelected([]); }
    }

    function confirmTargets() {
        if (!ready) return;
        finish(targeting === 'skill' ? activateSkill(battle, active.id, selected) : attack(battle, selected));
    }

    function select(id: string) {
        setSelected((current) => current.includes(id)
            ? current.filter((entry) => entry !== id)
            : [...current, id].slice(-needed));
    }

    const status = playerTurn
        ? selecting ? (needed > 1 ? `${selected.length}/${needed}` : '') : 'Choose an action'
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

        <section className="mx-auto w-full max-w-[min(100%,calc(100svh-9rem))] overflow-hidden rounded-[9px] border border-brass bg-deep" aria-label="Battlefield" onKeyDown={(event) => {
            if (event.key !== 'Escape' || !selecting) return;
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
                        <Button ref={attackButton} variant="primary" className={actionButton} disabled={!playerTurn} aria-pressed={active && targetsToSelect(battle, active) > 0 ? targeting === 'attack' : undefined}
                            onClick={startAttack}><Swords className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Attack</Button>
                        <Button className={actionButton} disabled={!playerTurn || skillBlocked !== null}
                            title={active?.skill ? `${active.skill.name}: ${skillBlocked ?? active.skill.description}` : 'No captain skill'}
                            aria-pressed={active && skillTargetsToSelect(battle, active) > 0 ? targeting === 'skill' : undefined}
                            onClick={startSkill}><Sparkles className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Skill</Button>
                        <Button className={actionButton} disabled={!playerTurn} onClick={() => finish(guard(battle))}><Shield className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Guard</Button>
                        <Button className={actionButton} disabled={!playerTurn || !canWait(battle)} onClick={() => finish(wait(battle))}><Hourglass className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Wait</Button>
                        <Button variant="confirm" className={`${actionButton} ${selecting ? '' : 'invisible'}`} disabled={!ready} aria-hidden={!selecting} onClick={confirmTargets}><LocateFixed className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Confirm</Button>
                    </div>
                </section>
                {active && <section className="pointer-events-auto flex w-[22rem] items-center rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2"
                    aria-labelledby="combat-weapon-heading">
                    <div className="flex w-full items-center gap-3">
                        <WeaponIcon designId={active.weapon.designId} className="h-24 w-28 shrink-0 max-[510px]:h-16 max-[510px]:w-20" />
                        <div className="min-w-0 flex-1">
                            <h2 id="combat-weapon-heading" className="font-bold">{active.weapon.name}</h2>
                        <dl className="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs">
                            <dt className="text-muted">Damage</dt><dd className="text-right font-semibold">{Math.round(active.weapon.damage * 10) / 10}</dd>
                            <dt className="text-muted">Accuracy</dt><dd className="text-right font-semibold">{active.weapon.accuracy}%</dd>
                            <dt className="text-muted">Targeting</dt><dd className="text-right font-semibold">{targetingLabel(active.weapon)}</dd>
                            {active.skill && <>
                                <dt className="text-muted">Skill</dt>
                                <dd className="text-right font-semibold">{active.skill.name}{battle.usedSkills.includes(active.id) ? ' (used)' : ''}</dd>
                            </>}
                            {battle.effects.some((effect) => effect.unit === active.id) && <>
                                <dt className="text-muted">Effects</dt>
                                <dd className="text-right font-semibold">{battle.effects.filter((effect) => effect.unit === active.id)
                                    .map((effect) => `${effect.name} (${describeModifiers(effect.modifiers)}, ${effect.turns}t)`).join('; ')}</dd>
                            </>}
                        </dl>
                        </div>
                    </div>
                </section>}
                </div>
                {battle.outcome && (
                    <div className="absolute inset-0 grid content-center justify-items-center gap-2.5 bg-ink/80">
                        <p>{battle.outcome === 'Victory' ? 'Passage secured' : 'Your fleet has fallen'}</p>
                        <h2 className="text-[clamp(1.8rem,5vw,3.6rem)] font-bold text-gold">{battle.outcome}</h2>
                        <Button variant="primary" onClick={() => restart()}>Play Again</Button>
                    </div>
                )}
            </div>
        </section>

        <section className="mt-3 min-w-0 rounded-md border border-line bg-surface px-4 py-3">
            <h2 className="text-lg font-bold">Battle Log</h2>
            <ol className="grid gap-[3px] pt-1.5 text-[.8rem] text-muted" aria-live="polite">
                {battle.log.slice(-6).reverse().map((entry, index) => <li key={battle.log.length - index}>{entry}</li>)}
            </ol>
        </section>
    </>;
}

createRoot(document.getElementById('app')!).render(<CombatPage />);
