import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { BookOpen, Hourglass, LocateFixed, Shield, Swords } from 'lucide-react';
import { CaptainPortrait } from '../../shared/CaptainPortrait';
import { ConfirmDialog } from '../../shared/ConfirmDialog';
import { errorMessage, request } from '../../shared/request';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { WeaponName } from '../../shared/WeaponName';
import { targetingLabel } from '../../shared/weaponData';
import { Button, ErrorText, FrameLayers, Panel, ParchmentEdge, framedBox, parchment } from '../../shared/ui';
import type { Battle } from './battle';
import { activeUnit, unitById } from './battle';
import { battleBackground, chooseBackground } from './backgrounds';
import type { BackgroundId } from './backgrounds';
import { BattleScene } from './BattleScene';
import { loadCatalog } from './catalog';
import type { CaptainSkill, Catalog } from './catalog';
import { SkillPopup } from './SkillPopup';
import { playFire, playShot, playSkill } from './sounds';
import { beats, describeAll, openingBattle, outcomeLabels, playBeat, timeline, toBattle, withBossSkills } from './serverBattle';
import type { ActionType, ServerBattle, Volley } from './serverBattle';

const actionButton = 'size-[72px] shrink-0 flex-col gap-1 px-1 py-1 text-[.78rem] max-[510px]:size-14 max-[510px]:gap-0.5 max-[510px]:text-[.7rem]';
const label = 'text-[.72rem] font-bold uppercase tracking-[.12em]';
const hitHoldMs = 1000;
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

/**
 * How the player left the battle screen: after a finished battle (won or not), or with no battle to show.
 * seaId: the sea an exploration battle was fought in, so a victory reopens it.
 * challengeFaction: the faction of the Faction Challenge fought, so the player returns to its roster; null otherwise.
 */
export type BattleExit = { victory: boolean; seaId: string | null; challengeFaction: string | null } | null;

/**
 * The player's battle, resolved by the server. Loads the battle just started when given its id, so one that ended on
 * the enemies' opening turns still shows its result; otherwise the active battle, so it also resumes one after a refresh.
 */
export function BattlePage({ battleId = null, onExit }: { battleId?: number | null; onExit: (exit: BattleExit) => void }) {
    const [loaded, setLoaded] = useState<{ catalog: Catalog; battle: ServerBattle | null } | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        const controller = new AbortController();
        Promise.all([
            loadCatalog(controller.signal),
            battleId === null
                ? request<{ battle: ServerBattle | null }>('/api/battles/active', { signal: controller.signal })
                : request<ServerBattle>(`/api/battles/${battleId}`, { signal: controller.signal }).then((battle) => ({ battle })),
        ])
            .then(([catalog, active]) => {
                if (controller.signal.aborted) return;
                setLoaded({ catalog: active.battle ? withBossSkills(catalog, active.battle) : catalog, battle: active.battle });
            })
            .catch((failure: unknown) => { if (!controller.signal.aborted) setError(errorMessage(failure)); });
        return () => controller.abort();
    }, [attempt, battleId]);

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

    return <Encounter key={loaded.battle.id} catalog={loaded.catalog} initial={loaded.battle} url={`/api/battles/${loaded.battle.id}`}
        onExit={(battle) => onExit({ victory: battle.outcome === 'victory', seaId: battle.seaId, challengeFaction: battle.challenge?.faction ?? null })} />;
}

interface EncounterProps {
    catalog: Catalog;
    initial: ServerBattle;
    /** The battle's endpoint: GET it to resync, POST to `<url>/actions` to act. */
    url: string;
    /** A combat simulator battle: no rewards or repairs, and the exit button plays again. */
    practice?: boolean;
    /** Overrides the battle's own background. */
    background?: BackgroundId;
    onExit: (battle: ServerBattle) => void;
    /** Extra controls beside Escape Battle. */
    children?: ReactNode;
}

/** A server-resolved battle on screen: plays back each response's events, and sends the player's orders. */
export function Encounter({ catalog, initial, url, practice = false, background, onExit, children }: EncounterProps) {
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
    const [volleys, setVolleys] = useState<Volley[]>([]);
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
    const timers = useRef(new Set<number>());
    useEffect(() => {
        disposed.current = false;
        const pending = timers.current;
        return () => {
            disposed.current = true;
            pending.forEach((timer) => window.clearTimeout(timer));
            pending.clear();
        };
    }, []);

    function wait(ms: number) {
        return new Promise<void>((resolve) => {
            if (disposed.current) return;
            const timer = window.setTimeout(() => { timers.current.delete(timer); resolve(); }, ms);
            timers.current.add(timer);
        });
    }

    const active = activeUnit(display);
    // The queue can be empty between beats of playback (a round turning over); keep the last turn's name until the battle has ended.
    const lastActive = useRef(active);
    if (active) lastActive.current = active;
    const turnOf = active ?? (display.outcome || (!animating && server.outcome) ? null : lastActive.current);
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

    async function play(next: ServerBattle) {
        setAnimating(true);
        let shown = current.current.display;
        for (const beat of beats(next.events)) {
            const cues = timeline(beat);
            const aimedAt = new Set<string>();
            let clock = 0;
            let first = true;
            setVolleys([]);
            for (const cue of cues) {
                if (cue.at > clock) await wait(cue.at - clock);
                clock = cue.at;
                if (cue.events.some((event) => event.type === 'skill_activated')) playSkill();
                if (cue.launch) {
                    const launch = cue.launch;
                    playFire();
                    setVolleys((fired) => [...fired, launch]);
                }
                if (cue.landing) playShot(cue.landing.result);
                const played = playBeat(shown, cue.events, catalog, !first);
                first = false;
                shown = played.battle;
                played.aimed.forEach((id) => aimedAt.add(id));
                setDisplay(shown);
                setAimed([...aimedAt]);
            }
            await wait(shown.hits.length > 0 ? hitHoldMs : quietBeatMs);
        }
        setServer(next);
        setDisplay(toBattle(next, catalog, shown.log));
        setAimed(undefined);
        setVolleys([]);
        setAnimating(false);
        if (next.controls) attackButton.current?.focus();
    }

    async function send(submission: Submission & { clientActionId: string }) {
        const { server: before } = current.current;
        cancelTargeting();
        setPending(true);
        setError('');
        try {
            const next = await request<ServerBattle>(`${url}/actions`, {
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
            const latest = await request<ServerBattle>(`${url}?afterSequence=${before.lastSequence}`);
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
                <p className={`${label} mb-1 text-gold`}>{server.challenge ? 'Challenge' : enemies.length === 1 ? 'Single enemy' : 'Fleet encounter'}</p>
                <h1 className="text-3xl font-bold">{server.challenge ? server.challenge.name : enemies.length === 1 ? enemies[0].name : `${enemies.length} Enemy Ships`}</h1>
            </div>
            <div className="flex flex-wrap gap-2">
                {children}
                {!server.outcome && <Button className="whitespace-nowrap text-[.82rem]" disabled={pending || animating} onClick={() => setEscaping(true)}>
                    Escape Battle
                </Button>}
            </div>
        </div>

        {error && <div className="mb-3 flex flex-wrap items-center gap-3" role="alert">
            <ErrorText>{error}</ErrorText>
            {failed && <Button disabled={pending || animating} onClick={() => void send(failed)}>Try Again</Button>}
        </div>}

        <div className="flex flex-col gap-3 lg:flex-row">
            <section className={`mx-auto w-full max-w-[min(100%,calc(100svh-12rem))] shrink-0 ${framedBox.panel}
                lg:mx-0 lg:w-[min(calc(100%-20rem),calc(100svh-12rem))] lg:max-w-none`} aria-label="Battlefield" onKeyDown={(event) => {
                if (event.key !== 'Escape' || (!selecting && !skillsOpen)) return;
                cancelTargeting();
                attackButton.current?.focus();
            }}>
                <FrameLayers frame="panel" className="bg-deep" />
                <div className="relative -z-[5] -m-[calc(var(--frame-w)-3px)] overflow-hidden bg-deep">
                    <BattleScene battle={display} background={background ?? (server.boss ? chooseBackground(server.boss.background) : battleBackground(server.id, server.combatants.some((ship) => ship.side === 'enemy' && ship.designId.startsWith('dreadtide-legion-'))))} selecting={selecting} selected={selected} onSelect={select} aimed={aimed} volleys={volleys} onReady={sceneReady} />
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
                    <div className="pointer-events-none absolute inset-x-[15px] top-[12%] grid justify-items-center gap-0.5 text-center max-[510px]:top-[48px]">
                        <h2 className="text-xl font-bold text-gold [text-shadow:0_2px_4px_rgb(0_0_0),0_0_12px_rgb(0_0_0/.9)] max-[510px]:text-lg" aria-live="polite">{turnOf ? `${turnOf.name}’s Turn` : 'Battle Over'}</h2>
                        <p className="text-sm font-bold [text-shadow:0_1px_3px_rgb(0_0_0),0_0_10px_rgb(0_0_0/.9)] max-[510px]:text-xs" aria-live="polite">{status}</p>
                    </div>
                    <div className="pointer-events-none absolute inset-x-[15px] bottom-[15px] flex flex-col gap-2
                        max-[760px]:pointer-events-auto max-[760px]:static max-[760px]:border-t max-[760px]:border-brass max-[760px]:p-2">
                    <div className="flex items-stretch justify-between gap-3 max-[760px]:flex-col max-[760px]:items-stretch max-[760px]:gap-2">
                        <section className="pointer-events-auto w-min rounded border border-brass bg-deep/95 px-4 py-3 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-2" aria-label="Actions">
                            <div className="flex gap-1.5">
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
                        {active && <section className="pointer-events-auto flex w-[22rem] items-center rounded border border-brass bg-deep/95 px-3 py-2 max-[760px]:w-auto max-[510px]:px-2 max-[510px]:py-1.5"
                            aria-labelledby="battle-weapon-heading">
                            <div className="grid w-full gap-1">
                                <h2 id="battle-weapon-heading" className="text-sm font-bold leading-tight"><WeaponName name={active.weapon.name} rarity={active.weapon.rarity} enhancement={active.weapon.enhancement} /></h2>
                                    <dl className="grid grid-cols-[auto_1fr] gap-x-3 text-xs leading-snug">
                                        <dt className="text-muted">Damage</dt><dd className="text-right font-semibold">{Math.round((active.stats.attack + active.weapon.damage) * 10) / 10}</dd>
                                        <dt className="text-muted">Accuracy</dt><dd className="text-right font-semibold">{active.weapon.accuracy}%</dd>
                                        <dt className="text-muted">Targeting</dt><dd className="text-right font-semibold">{targetingLabel(active.weapon)}</dd>
                                    </dl>
                            </div>
                        </section>}
                    </div>
                    </div>
                    {skillsOpen && playerTurn && <SkillPopup skills={skillOptions} onChoose={chooseSkill} onClose={() => setSkillsOpen(false)} />}
                    {outcome && <div className="absolute inset-0 grid content-center justify-items-center gap-2.5 bg-ink/80 p-4 text-center">
                        {/* A beaten captain's portrait fades to grayscale, as on the challenge roster. */}
                        {server.challenge && <CaptainPortrait captainId={server.challenge.captainId} small
                            className={`size-24 rounded-md bg-ink/60 sm:size-32 ${outcome === 'victory' ? 'grayscale' : ''}`} />}
                        <p>{server.boss?.defeated ? `${server.boss.name} has fallen`
                            : server.challenge && outcome === 'victory' ? `${server.challenge.name} has struck their colors`
                            : server.challenge ? `${server.challenge.name} holds the sea`
                            : outcome === 'victory' ? 'Passage secured'
                            : outcome === 'escaped' ? 'Your fleet escaped' : 'Your fleet has fallen back'}</p>
                        <h2 className="text-[clamp(1.8rem,5vw,3.6rem)] font-bold text-gold">
                            {server.boss?.defeated ? 'Boss Defeated' : server.challenge && outcome === 'victory' ? 'Captain Defeated' : outcomeLabels[outcome]}
                        </h2>
                        {outcome === 'victory' && !practice && <ul className="grid justify-items-center gap-0.5 font-semibold" aria-label="Rewards">
                            <li>+{server.rewards.xp.toLocaleString()} XP</li>
                            <li>+{server.rewards.gold.toLocaleString()} gold</li>
                            {server.rewards.levelsGained > 0 && <li className="text-gold">
                                {server.rewards.levelsGained === 1 ? 'Level up!' : `${server.rewards.levelsGained} levels gained!`}
                            </li>}
                        </ul>}
                        {server.boss?.unlockedSea && <p className="font-semibold text-gold">{server.boss.unlockedSea.name} is now open.</p>}
                        {server.challenge?.firstVictory && !server.challenge.boss && <p className="font-semibold text-gold">The next captain is revealed.</p>}
                        {server.challenge?.firstVictory && server.challenge.boss && <p className="font-semibold text-gold">The faction's flagship has been conquered.</p>}
                        {server.boss?.gameCompleted && <p className="font-semibold text-gold">Every sea boss has fallen. You have conquered the known world.</p>}
                        {outcome !== 'victory' && !practice && <p className="text-sm text-muted">No experience or gold is earned.</p>}
                        {destroyed > 0 && <p className="text-sm text-muted">{destroyed === 1 ? 'One ship was' : `${destroyed} ships were`} sent for repairs.</p>}
                        <Button variant="primary" onClick={() => onExit(server)}>
                            {practice ? 'Play Again' : server.challenge ? 'Return to Challenges' : outcome === 'victory' ? 'Return to Exploration' : 'Return to Docks'}
                        </Button>
                    </div>}
                </div>
            </section>

            <div className="relative min-w-0 lg:flex-1">
                <section className={`${parchment} flex flex-col text-ink lg:absolute lg:inset-0`} aria-labelledby="battle-log-heading">
                    <ParchmentEdge />
                    <h2 id="battle-log-heading" className="text-lg font-bold">Battle Log</h2>
                    <ol className="grid max-h-[min(60svh,32rem)] min-h-0 flex-1 content-start gap-[3px] overflow-y-auto pt-1.5 pr-1 text-[.8rem] text-ink/80 [scrollbar-color:var(--color-line)_transparent] lg:max-h-none [&::-webkit-scrollbar-thumb]:border-transparent [&::-webkit-scrollbar-thumb]:bg-clip-padding [&::-webkit-scrollbar-thumb]:bg-line [&::-webkit-scrollbar-track]:bg-transparent" aria-live="polite">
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
