import { Circle } from 'lucide-react';
import { useCallback, useEffect, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { errorMessage, request, requestPrefetched } from '../../shared/request';
import { SalvageProgress } from '../../shared/salvage';
import { Button, ErrorText, FrameLayers, Panel, ParchmentEdge, framedBox, insetPanel, parchment, woodTexture } from '../../shared/ui';
import { Spinner } from '../../shared/imageLoading';
import { Modal } from '../../shared/Modal';
import { DefeatedStamp } from '../../shared/DefeatedStamp';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { BattleDialog } from '../../shared/BattleDialog';
import type { BattleChoice } from '../../shared/BattleDialog';
import { canSail } from '../../shared/sailing';
import type { SailingFleet } from '../../shared/sailing';
import { SalvageDialog } from './SalvageDialog';
import { composeExploration } from './explorationData';
import type { Exploration, ExplorationState, Mission, MissionType, Sea, SeaBoss, SeaDanger, World } from './explorationData';
import { Tooltip } from '../../shared/Tooltip';

const dangerLabels: Record<SeaDanger, string> = { low: 'Low', moderate: 'Moderate', high: 'High', 'very-high': 'Very high', extreme: 'Extreme' };
const maxDanger = 5;
const dangerCount: Record<SeaDanger, number> = { low: 1, moderate: 2, high: 3, 'very-high': 4, extreme: 5 };

function DangerLevel({ danger }: { danger: SeaDanger }) {
    return <Tooltip label={dangerLabels[danger]}>
        <span className="inline-flex items-center gap-1 text-gold" role="img" aria-label={`${dangerLabels[danger]} danger`}>
            {Array.from({ length: maxDanger }, (_, index) => <Circle key={index} className={`size-3 ${index < dangerCount[danger] ? 'fill-current' : 'opacity-50'}`} aria-hidden="true" />)}
        </span>
    </Tooltip>;
}

/** Each sea on the chart: its name and outline in the 644 × 483 chart coordinate space, by sea id. Drawn before the data arrives. */
const chartSeas: { id: string; name: string; points: string }[] = Object.entries({
    'trade-wind-sea': ['The Trade Wind Sea', '0,0 319,0 319,50 322,65 335,90 345,112 347,133 345,140 337,158 325,175 305,183 280,188 255,188 240,187 225,195 205,205 190,220 175,240 155,255 135,262 120,253 100,247 85,247 65,250 45,255 0,255'],
    'far-horizon-sea': ['The Far Horizon Sea', '644,0 319,0 319,50 322,65 335,90 345,112 347,133 360,142 385,152 415,160 440,172 455,190 458,215 470,240 487,252 510,253 530,258 550,265 565,278 600,278 644,270'],
    'ironwater-sea': ['The Ironwater Sea', '347,133 345,140 337,158 325,175 305,183 280,188 255,188 240,187 225,195 205,205 190,220 175,240 155,255 135,262 142,280 148,300 160,315 185,325 215,332 250,345 275,360 290,372 305,362 320,350 345,340 375,330 410,320 435,310 455,295 475,270 487,252 470,240 458,215 455,190 440,172 415,160 385,152 360,142'],
    'lantern-sea': ['The Lantern Sea', '0,255 45,255 65,250 85,247 100,247 120,253 135,262 142,280 148,300 160,315 185,325 215,332 250,345 275,360 290,372 300,395 305,420 312,450 315,483 0,483'],
    'stormglass-sea': ['The Stormglass Sea', '290,372 300,395 305,420 312,450 315,483 644,483 644,270 600,278 565,278 550,265 530,258 510,253 487,252 475,270 455,295 435,310 410,320 375,330 345,340 320,350 305,362'],
} satisfies Record<string, [string, string]>).map(([id, [name, points]]) => ({ id, name, points }));

/** Where each sea's status badge sits on the chart, in the same 644 × 483 space: the badge's bottom edge, centred just above the sea's name on the map. */
const badgePositions: Record<string, [number, number]> = {
    'trade-wind-sea': [174, 130],
    'far-horizon-sea': [503, 114],
    'ironwater-sea': [322, 230],
    'lantern-sea': [145, 356],
    'stormglass-sea': [471, 359],
};

const seaStatus = (sea: Sea) => !sea.unlocked ? 'Locked' : sea.boss?.defeated ? 'Conquered' : 'Available';

const missionLabels: Record<MissionType, string> = { salvage: 'Salvage', battle: 'Battle' };
/** Display order of missions within a subarea: Battle before Salvage. */
const missionOrder: Record<MissionType, number> = { battle: 0, salvage: 1 };

function missionReward(mission: Mission) {
    const first = mission.durations[0];
    const last = mission.durations[mission.durations.length - 1];
    if (first && last) return `${first.gold.toLocaleString()}–${last.gold.toLocaleString()} gold`;
    return mission.minEnemyLevel === mission.maxEnemyLevel
        ? `Enemy level ${mission.minEnemyLevel}`
        : `Enemy level ${mission.minEnemyLevel}–${mission.maxEnemyLevel}`;
}

interface ExplorationPageProps {
    now: number;
    /** Called with the player's gold whenever the server reports it, e.g. after salvage pays out. */
    onGold: (gold: number) => void;
    /** Called once a salvage has started, so the shared game data (e.g. the docks) picks up the fleet at sea. */
    onSalvage: () => void;
    /** Called once a battle has started, or to return to the one in progress. */
    /** With the id of the battle just started; without one, returns to the battle in progress. */
    onBattle: (battleId?: number) => void;
}

const seaChartUrl = '/maps/sea-map.webp';

let cachedExploration: Exploration | null = null;

export function clearExplorationCache() {
    cachedExploration = null;
}

let worldRequest: Promise<World> | null = null;

function loadWorld(): Promise<World> {
    worldRequest ??= requestPrefetched<World>('/api/world').catch((failure: unknown) => {
        worldRequest = null;
        throw failure;
    });
    return worldRequest;
}

/** Sea chart where the player picks a sea and sends fleets on salvage and battle missions. */
export function ExplorationPage({ now, onGold, onSalvage, onBattle }: ExplorationPageProps) {
    const [exploration, setExplorationState] = useState<Exploration | null>(() => cachedExploration);
    const setExploration = (result: Exploration) => {
        cachedExploration = result;
        setExplorationState(result);
    };
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [selectedId, setSelectedId] = useState<string | null>(null);
    /** The sea whose entry in the list is hovered or focused, tinted on the map too. */
    const [hoveredId, setHoveredId] = useState<string | null>(null);
    const [salvageMission, setSalvageMission] = useState<Mission | null>(null);
    const [battle, setBattle] = useState<BattleChoice | null>(null);
    // The chart stays hidden until its own map image has loaded and can be drawn, so the panel never shows empty.
    // A cached map is often complete before React attaches onLoad, so the ref checks it on mount.
    const [mapLoaded, setMapLoaded] = useState(false);
    const mapRef = useCallback((image: HTMLImageElement | null) => {
        if (image?.complete) setMapLoaded(true);
    }, []);
    const seas = exploration?.seas;
    const selected = seas?.find((sea) => sea.id === selectedId);
    const selectedChartSea = chartSeas.find((sea) => sea.id === selectedId);
    const previewed = seas?.find((sea) => sea.id === (hoveredId ?? selectedId));
    const fleets = exploration?.fleets ?? [];
    // How many fleets have returned; when it rises the server pays out their salvage.
    const returned = fleets.filter((fleet) => fleet.salvage && Date.parse(fleet.salvage.completesAt) <= now).length;
    const refresh = useRef<AbortController | null>(null);

    useEffect(() => {
        const controller = new AbortController();
        refresh.current = controller;
        Promise.all([loadWorld(), requestPrefetched<ExplorationState>('/api/exploration', { signal: controller.signal })])
            .then(([world, state]) => {
                if (controller.signal.aborted) return;
                setError('');
                setExploration(composeExploration(world, state));
                onGold(state.gold);
            })
            .catch((failure: unknown) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, [attempt, onGold]);

    // Reload once a fleet is back so the server pays out its salvage.
    useEffect(() => {
        if (returned > 0) setAttempt((current) => current + 1);
    }, [returned]);

    async function startSalvage(fleetId: number, missionId: string, hours: number) {
        const state = await request<ExplorationState>('/api/salvage', { method: 'POST', data: { fleetId, missionId, hours } });
        refresh.current?.abort();
        setError('');
        setExploration(composeExploration(await loadWorld(), state));
        onGold(state.gold);
        setSalvageMission(null);
        onSalvage();
    }

    async function startBattle(fleetId: number, missionId: string) {
        const started = await request<{ id: number }>('/api/battles', { method: 'POST', data: { fleetId, missionId } });
        onBattle(started.id);
    }

    function onKey(event: KeyboardEvent, id: string) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            setSelectedId(id);
        }
    }

    if (error && !exploration) {
        return <Panel className="grid justify-items-start gap-4">
            <ErrorText>{error}</ErrorText>
            <Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Try Again</Button>
        </Panel>;
    }

    // The chart and its seas are drawn before the data arrives; a sea opened early shows its details once they load.
    const inBattle = exploration?.activeBattleId != null;
    const chartReady = mapLoaded && exploration !== null;

    return <div className="grid gap-6">
        {error && <Panel className="flex flex-wrap items-center gap-4">
            <ErrorText>Could not refresh the charts: {error}</ErrorText>
            <Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Try Again</Button>
        </Panel>}
        {exploration?.gameCompleted && <Panel>
            <p role="status" className="font-semibold text-gold">Every sea boss has fallen. You have conquered the known world.</p>
        </Panel>}
        {inBattle && <Panel className="flex flex-wrap items-center justify-between gap-3">
            <p role="status">Your fleet is in battle. Its ships and your skill loadouts are locked until it ends.</p>
            <Button variant="primary" onClick={() => onBattle()}>Return to Battle</Button>
        </Panel>}
        <section aria-label="Sea chart" aria-busy={!chartReady || undefined} className={framedBox.panel}>
            <FrameLayers frame="panel" className={`bg-surface ${woodTexture}`} />
            {!chartReady && <div className="absolute inset-0 z-10 grid place-items-center content-center gap-3 text-sm text-muted">
                <Spinner className="size-10 border-4" />
                <p role="status">Loading the charts…</p>
            </div>}
            <div className={`relative grid gap-4 md:grid-cols-3 ${chartReady ? '' : 'invisible'}`}>
                {/* Stretches to the chart's height; the summary panel fills what the list leaves, so both columns end together. */}
                <div className="flex flex-col gap-4">
                <nav aria-label="Seas">
                    <ul className="grid gap-2">
                        {/* Lowest level first; until the data arrives, the chart's order. */}
                        {[...chartSeas].sort((a, b) => (seas?.find((sea) => sea.id === a.id)?.minLevel ?? 0) - (seas?.find((sea) => sea.id === b.id)?.minLevel ?? 0)).map(({ id, name }) => {
                            const sea = seas?.find((entry) => entry.id === id);
                            const status = sea && seaStatus(sea);
                            const locked = status === 'Locked';
                            return <li key={id}>
                                {/* A locked sea's entry still highlights on hover, but clicking it opens nothing. aria-disabled keeps it hoverable and focusable. */}
                                <button type="button" aria-pressed={id === selectedId} aria-disabled={locked || undefined}
                                    onClick={() => { if (!locked) setSelectedId(id); }}
                                    onMouseEnter={() => setHoveredId(id)} onMouseLeave={() => setHoveredId(null)}
                                    onFocus={() => setHoveredId(id)} onBlur={() => setHoveredId(null)}
                                    className={'grid min-h-[3.625rem] w-full content-center rounded-md border px-3 py-2 text-left transition-colors '
                                        + (locked
                                            ? 'cursor-not-allowed border-line bg-deep/85 opacity-60 hover:opacity-80 focus-visible:outline-2 focus-visible:outline-muted'
                                            : 'cursor-pointer border-line bg-deep/85 bg-linear-to-r from-gold/10 to-gold/10 hover:border-gold hover:from-gold/15 hover:to-gold/15 focus-visible:outline-2 focus-visible:outline-gold aria-pressed:border-gold aria-pressed:from-gold/20 aria-pressed:to-gold/20')}>
                                    <span className="font-semibold text-text">{name}</span>
                                </button>
                            </li>;
                        })}
                    </ul>
                </nav>
                {/* The hovered sea's summary, else the open one's; left out while there is neither. Hidden on small screens and touch devices, where nothing can be hovered. */}
                {previewed && <section aria-label="Sea summary" aria-live="polite" className={`hidden min-w-0 flex-1 grid-rows-[auto_1fr] md:grid [@media(hover:none)]:hidden gap-2 overflow-hidden rounded-md bg-deep p-3 ${insetPanel}`}>
                    <>
                            <h3 className="min-w-0 font-semibold leading-tight wrap-anywhere">{chartSeas.find((sea) => sea.id === previewed.id)?.name}</h3>
                            {/* The rows spread over the panel's height, each split by a faint rule. */}
                            <dl className="grid min-w-0 content-evenly divide-y divide-line/50 text-sm">
                                {([
                                    ['Levels', `${previewed.minLevel}–${previewed.maxLevel}`],
                                    ['Danger', <DangerLevel danger={previewed.danger} />],
                                    ['Status', seaStatus(previewed)],
                                ] as const).map(([label, value]) => <div key={label} className="flex min-w-0 flex-wrap justify-between gap-x-3 py-2">
                                    <dt className="text-muted">{label}</dt>
                                    {/* Status takes the map badge's color: gold while open, muted while locked. */}
                                    <dd className={'min-w-0 text-right font-semibold wrap-anywhere '
                                        + (label === 'Status' ? (value === 'Locked' ? 'text-muted' : 'text-gold') : '')}>{value}</dd>
                                </div>)}
                            </dl>
                        </>
                </section>}
                </div>
                <div className={`${parchment} self-start md:col-span-2`}>
                <ParchmentEdge />
                <div className="relative">
                    <img
                        ref={mapRef}
                        src={seaChartUrl}
                        onLoad={() => setMapLoaded(true)}
                        onError={() => setMapLoaded(true)}
                        alt="Chart of the five seas: the Trade Wind Sea, the Far Horizon Sea, the Ironwater Sea, the Lantern Sea and the Stormglass Sea"
                        className="block w-full mix-blend-multiply sepia saturate-150 contrast-110"
                    />
                    <svg className="absolute inset-0 size-full" viewBox="0 0 644 483" preserveAspectRatio="none" aria-label="Sea areas">
                        {chartSeas.map(({ id, name, points }) => {
                            // Until the data arrives every sea looks open; a locked one turns maroon once it is known.
                            const locked = seas?.find((sea) => sea.id === id)?.unlocked === false;
                            // A locked sea still tints maroon on hover (or when its list entry is hovered), but cannot be opened.
                            if (locked) return <polygon key={id} points={points} aria-hidden="true" data-hovered={id === hoveredId || undefined}
                                className="fill-transparent transition-colors hover:fill-maroon/35 data-hovered:fill-maroon/35" />;
                            return <polygon
                                key={id}
                                points={points}
                                role="button"
                                tabIndex={0}
                                aria-label={name}
                                aria-pressed={id === selectedId}
                                // Hover, keyboard focus and selection tint the sea without outlining it; so does hovering its entry in the list.
                                data-hovered={id === hoveredId || undefined}
                                className="cursor-pointer fill-transparent outline-none transition-colors hover:fill-gold/30 focus-visible:fill-gold/30 data-hovered:fill-gold/30 aria-pressed:fill-gold/30"
                                onClick={() => setSelectedId(id)}
                                onKeyDown={(event) => onKey(event, id)}
                            />;
                        })}
                    </svg>
                    {seas?.map((sea) => {
                        const position = badgePositions[sea.id];
                        if (!position) return null;
                        const status = seaStatus(sea);
                        return <span key={sea.id} aria-hidden="true"
                            className={'pointer-events-none absolute -translate-x-1/2 -translate-y-full rounded-full border bg-deep/85 px-2 py-0.5 text-[clamp(.6rem,1.2vw,.75rem)] font-semibold tracking-wider uppercase '
                                + (status === 'Locked' ? 'border-maroon text-muted' : 'border-gold/70 text-gold')}
                            style={{ left: `${position[0] / 644 * 100}%`, top: `${position[1] / 483 * 100}%` }}>{status}</span>;
                    })}
                </div>
                </div>
            </div>
        </section>
        {/* A locked sea never opens, even one picked before the data showed it was locked. */}
        {selectedChartSea && selected?.unlocked !== false && <SeaDialog name={selectedChartSea.name} onClose={() => setSelectedId(null)}>
            {selected
                ? <SeaDetails sea={selected} fleets={fleets} now={now} inBattle={inBattle} onSalvage={setSalvageMission} onBattle={setBattle} />
                : <div className="grid min-h-48 place-items-center content-center gap-3 text-sm text-muted">
                    <Spinner className="size-10 border-4" />
                    <p role="status">Loading the sea’s details…</p>
                </div>}
        </SeaDialog>}
        {exploration && salvageMission && <SalvageDialog
            mission={salvageMission}
            fleets={exploration.fleets}
            now={now}
            onConfirm={startSalvage}
            onClose={() => setSalvageMission(null)}
        />}
        {exploration && battle && <BattleDialog
            battle={battle}
            fleets={exploration.fleets}
            now={now}
            onConfirm={startBattle}
            onClose={() => setBattle(null)}
        />}
    </div>;
}

interface MissionActions {
    fleets: SailingFleet[];
    now: number;
    /** A battle is in progress, so no other can start. */
    inBattle: boolean;
    onSalvage: (mission: Mission) => void;
    onBattle: (battle: BattleChoice) => void;
}

/** The selected sea's modal. It opens at once with the sea's name; its body updates in place once the details load. */
function SeaDialog({ name, onClose, children }: { name: string; onClose: () => void; children: ReactNode }) {
    return <Modal wide labelledBy="sea-heading" onCancel={onClose}>
        <div className="flex items-start justify-between gap-3">
            <h2 id="sea-heading" className="font-display text-xl font-bold text-gold">{name}</h2>
            <button type="button" className="cursor-pointer rounded-md p-1 text-muted hover:bg-raised hover:text-text" aria-label="Close" onClick={onClose}>
                <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
        {children}
    </Modal>;
}

/** The selected sea's details and missions. */
function SeaDetails({ sea, ...actions }: MissionActions & { sea: Sea }) {
    return <>
        <p className="text-muted">{sea.description}</p>
        {/* The sea summary beside the chart is hidden on small screens and touch devices; show its details here instead. */}
        <dl className="flex flex-wrap gap-x-6 gap-y-1 text-sm md:hidden [@media(hover:none)]:flex">
            {([
                ['Levels', `${sea.minLevel}–${sea.maxLevel}`],
                ['Danger', <DangerLevel danger={sea.danger} />],
            ] as const).map(([label, value]) => <div key={label} className="flex items-center gap-2">
                <dt className="text-muted">{label}</dt>
                <dd className="flex items-center font-semibold">{value}</dd>
            </div>)}
        </dl>
        {sea.unlocked
            ? <section aria-labelledby="missions-heading" className="grid gap-3">
                <h3 id="missions-heading" className="text-sm font-semibold uppercase tracking-wider text-gold">Available Missions</h3>
                {sea.subareas.map((subarea) => <div key={subarea.id} className="grid gap-2">
                    <h4 className="font-semibold">{subarea.name} <span className="text-sm font-normal text-muted">· levels {subarea.minLevel}–{subarea.maxLevel}</span></h4>
                    <MissionList missions={sea.missions.filter((mission) => mission.subareaId === subarea.id)} {...actions} />
                </div>)}
                {sea.boss && <BossCard boss={sea.boss} {...actions} />}
            </section>
            : <p className="text-sm text-muted">Defeat the boss of the previous sea to unlock these waters.</p>}
    </>;
}

function MissionList({ missions, fleets, now, inBattle, onSalvage, onBattle }: MissionActions & { missions: Mission[] }) {
    // A fleet in port with ships, none of them under repair.
    const ready = fleets.some((fleet) => canSail(fleet, now));

    return <ul className="grid gap-2 sm:grid-cols-2">
        {[...missions].sort((a, b) => missionOrder[a.type] - missionOrder[b.type]).map((mission) => {
            const away = fleets.filter((fleet) => fleet.salvage?.missionId === mission.id);
            return <li key={mission.id} className={`grid gap-2 rounded-md bg-deep px-3 py-2 ${insetPanel}`}>
                <div>
                    <span className="font-semibold">{missionLabels[mission.type]}</span>
                    <span className="block text-sm">{mission.summary}</span>
                    <span className="block text-sm text-muted">{missionReward(mission)}</span>
                </div>
                {away.map((fleet) => fleet.salvage && <SalvageProgress key={fleet.id} fleetName={fleet.name} salvage={fleet.salvage} now={now} />)}
                {/* While a fleet is on this salvage, its progress bar takes the button's place. */}
                {mission.type === 'salvage' && away.length === 0 && <Button className="self-end justify-self-start" disabled={!ready || !mission.levelReached} onClick={() => onSalvage(mission)}>
                    {!mission.levelReached ? `Requires Level ${mission.minLevel}` : ready ? 'Start Salvage' : 'No Fleet Available'}
                </Button>}
                {mission.type === 'battle' && <Button className="self-end justify-self-start" disabled={inBattle || !ready || !mission.levelReached}
                    onClick={() => onBattle({
                        missionId: mission.id,
                        title: 'Start Battle',
                        summary: mission.summary,
                        enemyLevels: `${mission.minEnemyLevel}–${mission.maxEnemyLevel}`,
                    })}>
                    {!mission.levelReached ? `Requires Level ${mission.minLevel}` : inBattle ? 'Battle in Progress'
                        : ready ? 'Start Battle' : 'No Fleet Available'}
                </Button>}
            </li>;
        })}
    </ul>;
}

/** The sea's boss: its requirements and first-victory rewards, set apart from the repeatable missions. */
function BossCard({ boss, fleets, now, inBattle, onBattle }: MissionActions & { boss: SeaBoss }) {
    const ready = fleets.some((fleet) => canSail(fleet, now));
    const fleetSize = boss.shipCount === 1 ? 'Sails alone' : `Flagship and ${boss.shipCount - 1} escort${boss.shipCount === 2 ? '' : 's'}`;
    const rewards = [boss.xp > 0 && `${boss.xp.toLocaleString()} XP`, `${boss.gold.toLocaleString()} gold`].filter(Boolean).join(' · ');

    return <section aria-labelledby="boss-heading" className={`grid gap-2 rounded-md bg-deep px-3 py-2 ${insetPanel}`}>
        <h4 id="boss-heading" className="text-sm font-semibold uppercase tracking-wider text-gold">Boss Battle</h4>
        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
            <div className="relative grid w-32 shrink-0 place-items-center self-center">
                <ShipPortrait faction={boss.sprite.faction} type={boss.sprite.type} className={`w-full ${boss.defeated ? 'opacity-60 grayscale' : ''}`} />
                {boss.defeated && <DefeatedStamp />}
            </div>
            <div className="min-w-0 text-center sm:text-left">
                <span className="font-display text-lg font-bold">{boss.name}</span>
                <span className="block text-sm">{boss.description}</span>
                <span className="block text-sm text-muted">Level {boss.level} · {fleetSize}</span>
                <span className="block text-sm text-muted">Reward: {rewards}</span>
            </div>
        </div>
        {!boss.defeated && <Button className="self-end justify-self-center sm:justify-self-start" disabled={inBattle || !ready || !boss.levelReached}
                onClick={() => onBattle({
                    missionId: boss.missionId,
                    title: `Challenge ${boss.name}`,
                    summary: boss.description,
                    enemyLevels: `up to ${boss.level}`,
                })}>
                {!boss.levelReached ? `Requires Level ${boss.minLevel}` : inBattle ? 'Battle in Progress'
                    : ready ? 'Challenge Boss' : 'No Fleet Available'}
            </Button>}
    </section>;
}
