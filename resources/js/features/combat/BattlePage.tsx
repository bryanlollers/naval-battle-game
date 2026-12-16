import { useEffect, useRef, useState } from 'react';
import { BookOpen, Hourglass, LocateFixed, Shield, Swords } from 'lucide-react';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { errorMessage, request } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { WeaponIcon } from '../../shared/WeaponIcon';
import { WeaponName } from '../../shared/WeaponName';
import { targetingLabel } from '../../shared/weaponData';
import { Button, ErrorText, FrameLayers, Panel, framedBox, woodTexture } from '../../shared/ui';
import type { Battle } from './battle';
import { activeUnit, unitById } from './battle';
import { battleBackground, chooseBackground } from './backgrounds';
import { BattleScene } from './BattleScene';
import { loadCatalog } from './catalog';
import type { CaptainSkill, Catalog } from './catalog';
import { SkillPopup } from './SkillPopup';
import { playAttack, playSkill } from './sounds';
import { beats, describeAll, openingBattle, outcomeLabels, playBeat, toBattle, volleysOf, withBossSkills } from './serverBattle';
import type { ActionType, ServerBattle } from './serverBattle';

const actionButton = 'size-[72px] shrink-0 flex-col gap-1 px-1 py-1 text-[.78rem] max-[510px]:size-14 max-[510px]:gap-0.5 max-[510px]:text-[.7rem]';
const label = 'text-[.72rem] font-bold uppercase tracking-[.12em]';
/** How long a beat with hits stays on screen before the next one, matching the hit animation; quieter beats pass faster. */
const hitBeatMs = 1500;
const quietBeatMs = 400;

type Choosing = { kind: 'attack' } | { kind: 'skill'; skill: CaptainSkill };

interface Submission {
    type: ActionType;
    targets: string[];
    skillId: string | null;
}

/** A unique id per submission, so a retried request is never applied twice. */
function actionId(): string {
    return typeof crypto.randomUUID === 'function' ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`;
}

/** How the player left the battle screen: after a finished battle (won or not), or with no battle to show. */
export type BattleExit = { victory: boolean; seaId: string } | null;

/** The player's battle, resolved by the server. Loads the active battle, so it also resumes one after a refresh. */
export function BattlePage({ onExit }: { onExit: (exit: BattleExit) => void }) {
    const [loaded, setLoaded] = useState<{ catalog: Catalog; battle: ServerBattle | null } | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        Promise.all([
            loadCatalog(controller.signal),
            request<{ battle: ServerBattle | null }>('/api/battles/active', { signal: controller.signal }),
        ])
            .then(([catalog, active]) => {
                if (controller.signal.aborted) return;
                setLoaded({ catalog: active.battle ? withBossSkills(catalog, active.battle) : catalog, battle: active.battle });
            })
            .catch((failure: unknown) => { if (!controller.signal.aborted) setError(errorMessage(failure)); });
        return () => controller.abort();
    }, [attempt]);

    if (error) {
        return <Panel className="grid justify-items-start gap-4">
            <ErrorText>{error}</ErrorText>
            <Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Try Again</Button>
        </Panel>;
    }

    if (!loaded) return <p className="text-muted" role="status">Joining the battle…</p>;

    if (!loaded.battle) {
        return <Panel className="grid justify-items-start gap-4">
            <p>No battle is in progress. Choose a battle mission on the sea chart.</p>
            <Button variant="primary" onClick={() => onExit(null)}>Return to Exploration</Button>
        </Panel>;
    }

    return <Encounter catalog={loaded.catalog} initial={loaded.battle} onExit={onExit} />;
}

function Encounter({ catalog, initial, onExit }: { catalog: Catalog; initial: ServerBattle; onExit: (exit: BattleExit) => void }) {
    // Enemies that moved before the player's first turn are played back once the battlefield is on screen.
    const [opening] = useState(() => openingBattle(initial, catalog));
    const openingPlayed = useRef(false);
    const [server, setServer] = useState(initial);
    const [display, setDisplay] = useState<Battle>(() => {
        if (opening) return opening;
        const battle = toBattle(initial, catalog, []);
        return { ...battle, log: describeAll(initial.events, battle, catalog) };
    });
    const [aimed, setAimed] = useState<string[] | undefined>(undefined);
    const [animating, setAnimating] = useState(opening !== null);
    const [pending, setPending] = useState(false);
    const [error, setError] = useState('');
    const [failed, setFailed] = useState<Submission & { clientActionId: string } | null>(null);
    const [targeting, setTargeting] = useState<Choosing | null>(null);
    const [skillsOpen, setSkillsOpen] = useState(false);
    const [selected, setSelected] = useState<string[]>([]);
    const [escaping, setEscaping] = useState(false);
    const attackButton = useRef<HTMLButtonElement>(null);
    // Latest values for the async playback, which outlives a render.
    const current = useRef({ server, display });
    current.current = { server, display };
    const disposed = useRef(false);
    useEffect(() => {
        disposed.current = false;
        return () => { disposed.current = true; };
    }, []);

    const active = activeUnit(display);
    const controls = animating || pending ? null : server.controls;
    const playerTurn = controls !== null && active?.side === 'player';
    const needed = !targeting ? 0 : targeting.kind === 'skill' ? (targeting.skill.target === 'enemy' ? 1 : 0) : controls?.attackTargets ?? 0;
    const selecting = targeting !== null && playerTurn;
    const ready = selecting && selected.length === needed;
    const skillOptions = server.skills.flatMap((entry) => catalog.skills.filter((skill) => skill.id === entry.id)
        .map((skill) => ({ skill, blocker: entry.blocker ?? (entry.used ? `${skill.name} has been used this battle.` : null) })));
    const skillUsable = skillOptions.some((option) => option.blocker === null);
    const enemies = display.units.filter((unit) => unit.side === 'enemy');
    const outcome = animating ? null : server.outcome;

    /** Show each beat of new events in turn, then settle on the server's state. */
    async function play(next: ServerBattle) {
        setAnimating(true);
        let shown = current.current.display;
        for (const beat of beats(next.events)) {
            if (beat.some((event) => event.type === 'skill_activated')) playSkill();
            playAttack(volleysOf(beat));
            const played = playBeat(shown, beat, catalog);
            shown = played.battle;
            setDisplay(shown);
            setAimed(played.aimed);
            await new Promise((resolve) => window.setTimeout(resolve, shown.hits.length > 0 ? hitBeatMs : quietBeatMs));
            if (disposed.current) return;
        }
        setServer(next);
        setDisplay(toBattle(next, catalog, shown.log));
        setAimed(undefined);
        setAnimating(false);
        if (next.controls) attackButton.current?.focus();
    }

    async function send(submission: Submission & { clientActionId: string }) {
        const { server: before } = current.current;
        cancelTargeting();
        setPending(true);
        setError('');
        try {
            const next = await request<ServerBattle>(`/api/battles/${before.id}/actions`, {
                method: 'POST',
                data: { ...submission, version: before.version, afterSequence: before.lastSequence },
            });
            setFailed(null);
            setPending(false);
            await play(next);
        } catch (failure) {
            setPending(false);
            setError(errorMessage(failure));
            setFailed(submission);
            await resync(before);
        }
    }

    /** After a failure, catch up with anything the server did accept (a lost response, another tab). */
    async function resync(before: ServerBattle) {
        try {
            const latest = await request<ServerBattle>(`/api/battles/${before.id}?afterSequence=${before.lastSequence}`);
            if (latest.lastSequence === before.lastSequence) {
                setServer(latest);
                return;
            }
            setError('');
            setFailed(null);
            await play(latest);
        } catch {
            // Keep the error and the retry; the player can try again.
        }
    }

    function sceneReady() {
        if (!opening || openingPlayed.current) return;
        openingPlayed.current = true;
        void play(initial);
    }

    function submit(type: ActionType, targets: string[] = [], skillId: string | null = null) {
        void send({ type, targets, skillId, clientActionId: actionId() });
    }

    function cancelTargeting() {
        setTargeting(null);
        setSelected([]);
        setSkillsOpen(false);
    }

    function startAttack() {
        if (!playerTurn) return;
        if (controls.attackTargets === 0) submit('attack');
        else if (targeting?.kind === 'attack') cancelTargeting();
        else { cancelTargeting(); setTargeting({ kind: 'attack' }); }
    }

    function chooseSkill(skill: CaptainSkill) {
        setSkillsOpen(false);
        if (skill.target === 'enemy') { setTargeting({ kind: 'skill', skill }); setSelected([]); }
        else submit('skill', [], skill.id);
    }

    function confirmTargets() {
        if (!ready || !targeting) return;
        if (targeting.kind === 'skill') submit('skill', selected, targeting.skill.id);
        else submit('attack', selected);
    }

    function select(id: string) {
        setSelected((chosen) => chosen.includes(id) ? chosen.filter((entry) => entry !== id) : [...chosen, id].slice(-needed));
    }

    const status = pending ? 'Sending orders…'
        : animating ? (active?.side === 'enemy' ? 'Enemy action' : 'Resolving')
        : playerTurn ? selecting ? (needed > 1 ? `${selected.length}/${needed}` : 'Choose a target')
            : controls.skillUsedThisTurn ? 'Skill used: Attack or Defend' : 'Choose an action'
        : 'Encounter ended';
    const destroyed = server.repairs.length;

    return <>
        <div className="flex flex-wrap items-center justify-between gap-4 pb-4 max-[510px]:px-1">
            <div>
                <p className={`${label} mb-1 text-gold`}>{enemies.length === 1 ? 'Single enemy' : 'Fleet encounter'}</p>
                <h1 className="text-3xl font-bold">{enemies.length === 1 ? enemies[0].name : `${enemies.length} Enemy Ships`}</h1>
            </div>
            {!server.outcome && <Button className="whitespace-nowrap text-[.82rem]" disabled={pending || animating} onClick={() => setEscaping(true)}>
                Escape Battle
            </Button>}
        </div>

        {error && <div className="mb-3 flex flex-wrap items-center gap-3" role="alert">
            <ErrorText>{error}</ErrorText>
            {failed && <Button disabled={pending || animating} onClick={() => void send(failed)}>Try Again</Button>}
        </div>}

        <div className="flex flex-col gap-3 lg:flex-row">
            <section className="mx-auto w-full max-w-[min(100%,calc(100svh-12rem))] shrink-0 overflow-hidden rounded-[9px] border border-brass bg-deep
                lg:mx-0 lg:w-[min(calc(100%-20rem),calc(100svh-12rem))] lg:max-w-none" aria-label="Battlefield" onKeyDown={(event) => {
                if (event.key !== 'Escape' || (!selecting && !skillsOpen)) return;
                cancelTargeting();
                attackButton.current?.focus();
            }}>
                <div className="relative">
                    <BattleScene battle={display} background={server.boss ? chooseBackground(server.boss.background) : battleBackground(server.id, server.combatants.some((ship) => ship.side === 'enemy' && ship.designId.startsWith('dreadtide-legion-')))} selecting={selecting} selected={selected} onSelect={select} aimed={aimed} onReady={sceneReady} />
                    <div className="absolute top-[15px] left-[15px] flex items-center gap-2 rounded border border-brass bg-deep/95 px-2 py-[5px]
                        max-[510px]:top-[5px] max-[510px]:left-[5px] max-[510px]:gap-[5px] max-[510px]:px-[5px] max-[510px]:py-[3px]">
                        <span className={`${label} whitespace-nowrap text-gold max-[510px]:text-[.62rem]`}>Round {display.round} / {server.maxRounds}</span>
                        {display.queue.length > 0 && <ol className="flex gap-1" aria-label="Turn order">
                            {display.queue.map((id, index) => {
                                const unit = unitById(display, id);
                                if (!unit) return null;
                                return <li key={id} aria-current={index === 0 ? 'step' : undefined} title={unit.name}
                                    className={`grid size-9 shrink-0 place-items-center overflow-hidden rounded border border-line p-0.5 aria-[current]:border-gold max-[510px]:size-7 ${unit.side === 'enemy' ? 'bg-enemy-deep' : 'bg-raised'}`}>
                                    <ShipPortrait faction={unit.faction} type={unit.type} className="h-full max-w-full" />
                                    <span className="sr-only">{unit.name}</span>
                                </li>;
                            })}
                        </ol>}
                    </div>
                    <div className="pointer-events-none absolute inset-x-[15px] bottom-[15px] flex items-stretch justify-between gap-3
                        max-[760px]:pointer-events-auto max-[760px]:static max-[760px]:flex-col max-[760px]:items-stretch max-[760px]:gap-2 max-[760px]:border-t max-[760px]:border-brass max-[760px]:p-2">
                        <section className="pointer-events-auto w-min rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2" aria-label="Actions">
                            <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5">
                                <h2 className="text-lg font-bold" aria-live="polite">{active ? `${active.name}’s Turn` : 'Battle Over'}</h2>
                                <span className="text-xs text-muted" aria-live="polite">{status}</span>
                            </div>
                            <div className="mt-1.5 flex gap-1.5">
                                <Button ref={attackButton} variant="primary" className={actionButton} disabled={!playerTurn}
                                    aria-pressed={playerTurn && controls.attackTargets > 0 ? targeting?.kind === 'attack' : undefined}
                                    onClick={startAttack}><Swords className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Attack</Button>
                                <Button className={actionButton} disabled={!playerTurn || !skillUsable}
                                    title={skillOptions.length === 0 ? 'No skills in the loadout' : !skillUsable ? 'No usable skills now' : undefined}
                                    aria-haspopup="dialog" aria-expanded={skillsOpen || targeting?.kind === 'skill'}
                                    onClick={() => { const open = !skillsOpen; cancelTargeting(); setSkillsOpen(open); }}>
                                    <BookOpen className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Skill</Button>
                                <Button className={actionButton} disabled={!playerTurn} onClick={() => submit('defend')}>
                                    <Shield className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Defend</Button>
                                <Button className={actionButton} disabled={!playerTurn || !controls.canWait} onClick={() => submit('wait')}>
                                    <Hourglass className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Wait</Button>
                                <Button variant="confirm" className={`${actionButton} ${selecting ? '' : 'invisible'}`} disabled={!ready} inert={!selecting}
                                    onClick={confirmTargets}><LocateFixed className="size-7 shrink-0 max-[510px]:size-6" aria-hidden="true" /> Confirm</Button>
                            </div>
                        </section>
                        {active && <section className="pointer-events-auto flex w-[22rem] items-center rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2"
                            aria-labelledby="battle-weapon-heading">
                            <div className="flex w-full items-center gap-3">
                                <WeaponIcon icon={active.weapon.icon} className="h-24 w-28 shrink-0 max-[510px]:h-16 max-[510px]:w-20" />
                                <div className="min-w-0 flex-1">
                                    <h2 id="battle-weapon-heading" className="font-bold"><WeaponName name={active.weapon.name} rarity={active.weapon.rarity} enhancement={active.weapon.enhancement} /></h2>
                                    <dl className="mt-1.5 grid grid-cols-[auto_1fr] gap-x-3 gap-y-0.5 text-xs">
                                        <dt className="text-muted">Damage</dt><dd className="text-right font-semibold">{Math.round(active.weapon.damage * 10) / 10}</dd>
                                        <dt className="text-muted">Accuracy</dt><dd className="text-right font-semibold">{active.weapon.accuracy}%</dd>
                                        <dt className="text-muted">Targeting</dt><dd className="text-right font-semibold">{targetingLabel(active.weapon)}</dd>
                                    </dl>
                                </div>
                            </div>
                        </section>}
                    </div>
                    {skillsOpen && playerTurn && <SkillPopup skills={skillOptions} onChoose={chooseSkill} onClose={() => setSkillsOpen(false)} />}
                    {outcome && <div className="absolute inset-0 grid content-center justify-items-center gap-2.5 bg-ink/80 p-4 text-center">
                        <p>{server.boss?.defeated ? `${server.boss.name} has fallen` : outcome === 'victory' ? 'Passage secured'
                            : outcome === 'escaped' ? 'Your fleet escaped' : 'Your fleet has fallen back'}</p>
                        <h2 className="text-[clamp(1.8rem,5vw,3.6rem)] font-bold text-gold">{server.boss?.defeated ? 'Boss Defeated' : outcomeLabels[outcome]}</h2>
                        {outcome === 'victory' && <ul className="grid justify-items-center gap-0.5 font-semibold" aria-label="Rewards">
                            <li>+{server.rewards.xp.toLocaleString()} XP</li>
                            <li>+{server.rewards.gold.toLocaleString()} gold</li>
                            {server.rewards.levelsGained > 0 && <li className="text-gold">
                                {server.rewards.levelsGained === 1 ? 'Level up!' : `${server.rewards.levelsGained} levels gained!`}
                            </li>}
                        </ul>}
                        {server.boss?.unlockedSea && <p className="font-semibold text-gold">{server.boss.unlockedSea.name} is now open.</p>}
                        {server.boss?.gameCompleted && <p className="font-semibold text-gold">Every sea boss has fallen. You have conquered the known world.</p>}
                        {outcome !== 'victory' && <p className="text-sm text-muted">No experience or gold is earned.</p>}
                        {destroyed > 0 && <p className="text-sm text-muted">{destroyed === 1 ? 'One ship was' : `${destroyed} ships were`} sent for repairs.</p>}
                        <Button variant="primary" onClick={() => onExit({ victory: outcome === 'victory', seaId: server.seaId })}>
                            {outcome === 'victory' ? 'Return to Exploration' : 'Return to Docks'}
                        </Button>
                    </div>}
                </div>
            </section>

            <div className="relative min-w-0 lg:flex-1">
                <section className={`flex flex-col ${framedBox.panel} lg:absolute lg:inset-0`} aria-labelledby="battle-log-heading">
                    <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
                    <h2 id="battle-log-heading" className="text-lg font-bold">Battle Log</h2>
                    <ol className="grid max-h-[min(60svh,32rem)] min-h-0 flex-1 content-start gap-[3px] overflow-y-auto pt-1.5 pr-1 text-[.8rem] text-muted lg:max-h-none" aria-live="polite">
                        {display.log.slice().reverse().map((entry, index) => <li key={display.log.length - index}>{entry}</li>)}
                    </ol>
                </section>
            </div>
        </div>

        {escaping && <ConfirmDialog title="Escape the Battle?" confirmLabel="Escape" pendingLabel="Escaping…" destructive
            onConfirm={async () => { setEscaping(false); submit('escape'); }} onClose={() => setEscaping(false)}>
            Your fleet withdraws and earns nothing from this battle. Ships already sunk still go for repairs.
        </ConfirmDialog>}
    </>;
}
