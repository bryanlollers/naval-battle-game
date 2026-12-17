import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { BattleDialog } from '../../shared/BattleDialog';
import type { BattleChoice } from '../../shared/BattleDialog';
import { CaptainPortrait } from '../../shared/CaptainPortrait';
import { FactionBadge } from '../../shared/FactionBadge';
import { ImageGate, LoadingPanel } from '../../shared/imageLoading';
import { errorMessage, request, requestPrefetched } from '../../shared/request';
import { canSail } from '../../shared/sailing';
import { Button, ErrorText, insetPanel, Panel } from '../../shared/ui';
import { composeChallenges } from './challengeData';
import type { ChallengeCaptain, ChallengeFaction, Challenges, ChallengeState, Roster } from './challengeData';

interface ChallengesPageProps {
    /** The tab to open on: a faction id, e.g. the one just fought; null opens the player's own faction. */
    initialFactionId: string | null;
    playerFactionId: string;
    now: number;
    /** The player's gold after fleets back from salvage were paid. */
    onGold: (gold: number) => void;
    /** Called once a battle has started, or to return to the one in progress. */
    /** With the id of the battle just started; without one, returns to the battle in progress. */
    onBattle: (battleId?: number) => void;
}

let cachedChallenges: Challenges | null = null;

export function clearChallengesCache() {
    cachedChallenges = null;
}

let rosterRequest: Promise<Roster> | null = null;

function loadRoster(): Promise<Roster> {
    rosterRequest ??= requestPrefetched<Roster>('/api/challenges/roster').catch((failure: unknown) => {
        rosterRequest = null;
        throw failure;
    });
    return rosterRequest;
}

/** Faction Challenge: every faction's captains and their preset fleets. Captains unlock in order; any can be replayed. */
export function ChallengesPage({ initialFactionId, playerFactionId, now, onGold, onBattle }: ChallengesPageProps) {
    const [challenges, setChallengesState] = useState<Challenges | null>(() => cachedChallenges);
    const setChallenges = (result: Challenges) => {
        cachedChallenges = result;
        setChallengesState(result);
    };
    const [error, setError] = useState('');
    const [pickedId, setPickedId] = useState<string | null>(null);
    const selectedId = pickedId ?? initialFactionId ?? playerFactionId;
    const [battle, setBattle] = useState<BattleChoice | null>(null);
    const [attempt, setAttempt] = useState(0);
    const tabs = useRef(new Map<string, HTMLButtonElement>());
    // How many fleets have returned; when it rises, reload so the server pays out their salvage and frees them to sail.
    const returned = challenges?.fleets.filter((fleet) => fleet.salvage && Date.parse(fleet.salvage.completesAt) <= now).length ?? 0;

    useEffect(() => {
        const controller = new AbortController();
        Promise.all([loadRoster(), requestPrefetched<ChallengeState>('/api/challenges', { signal: controller.signal })])
            .then(([roster, state]) => {
                if (controller.signal.aborted) return;
                setChallenges(composeChallenges(roster, state));
                setError('');
                onGold(state.gold);
            })
            .catch((failure: unknown) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, [attempt, onGold]);

    useEffect(() => {
        if (returned > 0) setAttempt((current) => current + 1);
    }, [returned]);

    async function startBattle(fleetId: number, missionId: string) {
        const started = await request<{ id: number }>('/api/battles', { method: 'POST', data: { fleetId, missionId } });
        onBattle(started.id);
    }

    const retry = <Button onClick={() => { setError(''); setAttempt((current) => current + 1); }}>Try Again</Button>;
    // Only a failed first load replaces the page; a failed refresh keeps the roster on screen above the error.
    if (error && !challenges) return <Panel className="grid justify-items-start gap-4"><ErrorText>{error}</ErrorText>{retry}</Panel>;
    if (!challenges) return <LoadingPanel>Loading the captains…</LoadingPanel>;

    const factions = challenges.factions;
    const inBattle = challenges.activeBattleId !== null;
    const ready = challenges.fleets.some((fleet) => canSail(fleet, now));
    const selected = factions.find((faction) => faction.id === selectedId) ?? factions[0];

    function onTabKey(event: KeyboardEvent, id: string) {
        const step = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
        if (step === 0) return;
        event.preventDefault();
        const index = factions.findIndex((faction) => faction.id === id);
        const next = factions[(index + step + factions.length) % factions.length];
        setPickedId(next.id);
        tabs.current.get(next.id)?.focus();
    }

    // The page's own gate: the route's gate saw only the loading panel and opened before the roster's art registered.
    return <ImageGate label="Loading the captains…"><Panel className="grid gap-5">
        {error && <div className="flex flex-wrap items-center justify-between gap-3">
            <ErrorText>Could not refresh the captains: {error}</ErrorText>
            {retry}
        </div>}
        {inBattle && <div className="flex flex-wrap items-center justify-between gap-3">
            <p role="status">Your fleet is in battle. Its ships and your skill loadouts are locked until it ends.</p>
            <Button variant="primary" onClick={() => onBattle()}>Return to Battle</Button>
        </div>}
        {/* Equal-width tabs: all seven in one row on wide screens, wrapping into equal columns below. */}
        <div role="tablist" aria-label="Factions" className="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-7">
            {factions.map((faction) => {
                const active = faction.id === selected.id;
                return <button key={faction.id} type="button" role="tab" id={`challenge-tab-${faction.id}`}
                    aria-selected={active} aria-controls="challenge-roster" tabIndex={active ? 0 : -1}
                    ref={(element) => { if (element) tabs.current.set(faction.id, element); else tabs.current.delete(faction.id); }}
                    onClick={() => setPickedId(faction.id)} onKeyDown={(event) => onTabKey(event, faction.id)}
                    className={`flex items-center justify-center gap-2 rounded-md border px-3 py-1.5 text-sm transition-colors ${active ? 'border-gold bg-deep text-gold' : 'border-line bg-ink/60 text-muted hover:text-text'}`}>
                    <FactionBadge faction={faction} className="size-6" />
                    {faction.shortName}
                </button>;
            })}
        </div>
        <section id="challenge-roster" role="tabpanel" aria-labelledby={`challenge-tab-${selected.id}`} className="grid gap-4">
            <FactionHeader faction={selected} />
            {/* One per row on phones, two on tablets (the boss pairs with the ninth captain), three on wide screens (the boss sits alone in the middle of the last row). */}
            <ul className="grid auto-rows-fr grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {selected.captains.map((captain) => <li key={captain.captainId} className={`grid ${captain.boss ? 'lg:col-start-2' : ''}`}>
                    <CaptainCard captain={captain} inBattle={inBattle} ready={ready} onChallenge={() => setBattle(battleChoice(captain))} />
                </li>)}
            </ul>
        </section>
        {battle && <BattleDialog battle={battle} fleets={challenges.fleets} now={now} onConfirm={startBattle} onClose={() => setBattle(null)} />}
    </Panel></ImageGate>;
}

function FactionHeader({ faction }: { faction: ChallengeFaction }) {
    return <header className="flex items-center gap-4">
        <FactionBadge faction={faction} className="size-14" />
        <div className="grid gap-0.5">
            <h2 className="text-xl text-gold">{faction.name}</h2>
            <p className="text-sm text-muted italic">“{faction.motto}”</p>
        </div>
    </header>;
}

/** What the fleet dialog shows for a captain: their fleet's levels and what a win pays now. */
function battleChoice(captain: ChallengeCaptain): BattleChoice {
    const levels = captain.ships.map((ship) => ship.level);
    const [min, max] = [Math.min(...levels), Math.max(...levels)];
    const [xp, gold] = captain.defeated ? [captain.replayXp, captain.replayGold] : [captain.xp, captain.gold];
    return {
        missionId: `challenge-${captain.captainId}`,
        title: `Challenge ${captain.name}`,
        summary: `${captain.defeated ? 'A rematch' : 'Victory'} pays ${xp.toLocaleString()} XP and ${gold.toLocaleString()} gold.`,
        enemyLevels: min === max ? `${max}` : `${min}–${max}`,
    };
}

interface CaptainCardProps {
    captain: ChallengeCaptain;
    /** A battle is in progress, so no other can start. */
    inBattle: boolean;
    /** At least one fleet can sail. */
    ready: boolean;
    onChallenge: () => void;
}

function CaptainCard({ captain, inBattle, ready, onChallenge }: CaptainCardProps) {
    const headingId = `captain-${captain.captainId}`;

    // A locked captain stays a mystery until the previous one is beaten.
    if (!captain.unlocked) return <LockedCaptainCard headingId={headingId} />;

    return <article aria-labelledby={headingId}
        className={`grid grid-rows-[auto_1fr_auto] gap-3 rounded-lg bg-deep p-3 ${insetPanel}`}>
        <div className="relative">
            {/* A beaten captain's portrait fades to grayscale. */}
            <CaptainPortrait captainId={captain.captainId} small
                className={`w-full rounded-md bg-ink/60 ${captain.defeated ? 'grayscale' : ''}`} />
            <span className="absolute top-1.5 left-1.5 rounded bg-ink/85 px-1.5 py-0.5 text-xs text-gold">Lv {captain.level}</span>
            {captain.defeated && <span className="absolute top-1.5 right-1.5 rounded bg-ink/85 px-1.5 py-0.5 text-xs text-muted">Defeated</span>}
        </div>
        <div className="grid content-start gap-0.5">
            <h3 id={headingId} className="leading-tight text-text">{captain.name}</h3>
            {/* Replays pay a share of the first victory's reward. */}
            <p className="text-xs text-muted">
                {captain.defeated
                    ? `Rematch: +${captain.replayXp.toLocaleString()} XP · +${captain.replayGold.toLocaleString()} gold`
                    : `+${captain.xp.toLocaleString()} XP · +${captain.gold.toLocaleString()} gold`}
            </p>
        </div>
        <Button variant="primary" disabled={inBattle || !ready} onClick={onChallenge}>
            {inBattle ? 'Battle in Progress' : !ready ? 'No Fleet Available' : captain.defeated ? 'Rematch' : 'Challenge'}
        </Button>
    </article>;
}

function LockedCaptainCard({ headingId }: { headingId: string }) {
    return <article aria-labelledby={headingId}
        className={`grid grid-rows-[auto_1fr] gap-3 rounded-lg bg-deep p-3 ${insetPanel}`}>
        <h3 id={headingId} className="sr-only">Locked captain</h3>
        {/* A faceless silhouette, served beside the real portraits as characters/{small/}unknown-captain.webp. */}
        <CaptainPortrait captainId="unknown-captain" small className="w-full rounded-md bg-ink/60" />
        <p className="self-center text-center text-xs text-muted">Defeat the previous captain to reveal</p>
    </article>;
}
