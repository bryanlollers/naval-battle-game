import { useCallback, useEffect, useState, type KeyboardEvent, type ReactNode } from 'react';
import { errorMessage, request } from '../../shared/request';
import { SalvageProgress } from '../../shared/salvage';
import { Button, Details, ErrorText, Panel, insetPanel } from '../../shared/ui';
import { Spinner } from '../../shared/imageLoading';
import { Modal } from '../../shared/Modal';
import { ShipPortrait } from '../../shared/ShipPortrait';
import { BattleDialog } from './BattleDialog';
import type { BattleChoice } from './BattleDialog';
import { SalvageDialog } from './SalvageDialog';
import { canSail } from './explorationData';
import type { Exploration, Fleet, Mission, MissionType, Sea, SeaBoss, SeaDanger } from './explorationData';

const dangerLabels: Record<SeaDanger, string> = { low: 'Low', moderate: 'Moderate', high: 'High', 'very-high': 'Very high', extreme: 'Extreme' };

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
    onBattle: () => void;
    /** The sea whose details open first, e.g. the one just fought in. */
    initialSeaId?: string | null;
}

/** Sea chart where the player picks a sea and sends fleets on salvage and battle missions. */
/** The chart's images, so the game can fetch them before the page opens. The parchment and burnt edge are also written out in their classes, which Tailwind needs literally. */
const chartImages = { map: '/maps/sea-map.webp', parchment: '/textures/parchment.webp', frame: '/textures/chart-frame.webp' };

export function ExplorationPage({ now, onGold, onSalvage, onBattle, initialSeaId = null }: ExplorationPageProps) {
    const [exploration, setExploration] = useState<Exploration | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [selectedId, setSelectedId] = useState<string | null>(initialSeaId);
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
    const fleets = exploration?.fleets ?? [];
    // How many fleets have returned; when it rises the server pays out their salvage.
    const returned = fleets.filter((fleet) => fleet.salvage && Date.parse(fleet.salvage.completesAt) <= now).length;

    useEffect(() => {
        const controller = new AbortController();
        request<Exploration>('/api/exploration', { signal: controller.signal })
            .then((result) => {
                if (controller.signal.aborted) return;
                setExploration(result);
                onGold(result.gold);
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
        const result = await request<Exploration>('/api/salvage', { method: 'POST', data: { fleetId, missionId, hours } });
        setExploration(result);
        onGold(result.gold);
        setSalvageMission(null);
        onSalvage();
    }

    async function startBattle(fleetId: number, missionId: string) {
        await request('/api/battles', { method: 'POST', data: { fleetId, missionId } });
        onBattle();
    }

    function onKey(event: KeyboardEvent, id: string) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            setSelectedId(id);
        }
    }

    if (error) {
        return <Panel className="grid justify-items-start gap-4">
            <ErrorText>{error}</ErrorText>
            <Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Try Again</Button>
        </Panel>;
    }

    // The chart and its seas are drawn before the data arrives; a sea opened early shows its details once they load.
    const inBattle = exploration?.activeBattleId != null;

    return <div className="grid gap-6">
        {exploration?.gameCompleted && <Panel>
            <p role="status" className="font-semibold text-gold">Every sea boss has fallen. You have conquered the known world.</p>
        </Panel>}
        {inBattle && <Panel className="flex flex-wrap items-center justify-between gap-3">
            <p role="status">Your fleet is in battle. Its ships and your skill loadouts are locked until it ends.</p>
            <Button variant="primary" onClick={onBattle}>Return to Battle</Button>
        </Panel>}
        {!mapLoaded && <p className="text-muted" role="status">Loading the charts…</p>}
        <section aria-label="Sea chart" hidden={!mapLoaded} className="relative isolate overflow-hidden bg-[url('/textures/parchment.webp')] bg-cover bg-center p-[clamp(16px,3vw,32px)] shadow-[0_6px_18px_color-mix(in_srgb,var(--color-abyss)_70%,transparent)]">
            {/* Burnt parchment edge: corners 140px of the source, sides repeated so they never stretch; multiplied over the paper and map. */}
            <span aria-hidden="true" className="pointer-events-none absolute -inset-px z-10 border-[clamp(16px,3vw,32px)] border-transparent [border-image:url('/textures/chart-frame.webp')_140_round] mix-blend-multiply" />
            <div className="relative">
                <img
                    ref={mapRef}
                    src={chartImages.map}
                    onLoad={() => setMapLoaded(true)}
                    onError={() => setMapLoaded(true)}
                    alt="Chart of the five seas: the Trade Wind Sea, the Far Horizon Sea, the Ironwater Sea, the Lantern Sea and the Stormglass Sea"
                    className="block w-full mix-blend-multiply sepia saturate-150 contrast-110"
                />
                <svg className="absolute inset-0 size-full" viewBox="0 0 644 483" preserveAspectRatio="none" aria-label="Sea areas">
                    {chartSeas.map(({ id, name, points }) => {
                        // Until the data arrives every sea looks open; a locked one turns maroon once it is known.
                        const locked = seas?.find((sea) => sea.id === id)?.unlocked === false;
                        return <polygon
                            key={id}
                            points={points}
                            role="button"
                            tabIndex={0}
                            aria-label={locked ? `${name} (locked)` : name}
                            aria-pressed={id === selectedId}
                            // Hover, keyboard focus and selection tint the sea without outlining it.
                            className={'cursor-pointer fill-transparent outline-none transition-colors '
                                + (locked
                                    ? 'hover:fill-maroon/35 focus-visible:fill-maroon/35 aria-pressed:fill-maroon/50'
                                    : 'hover:fill-gold/30 focus-visible:fill-gold/30 aria-pressed:fill-gold/30')}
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
        </section>
        {selectedChartSea && <SeaDialog name={selectedChartSea.name} onClose={() => setSelectedId(null)}>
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
    fleets: Fleet[];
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
    const status = seaStatus(sea);

    return <>
        <p className="text-muted">{sea.description}</p>
        <Details columns items={[
            ['Levels', `${sea.minLevel}–${sea.maxLevel}`],
            ['Danger', dangerLabels[sea.danger]],
            ['Status', status],
        ]} />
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
                {mission.type === 'salvage' && <Button className="self-end justify-self-start" disabled={!ready || !mission.levelReached} onClick={() => onSalvage(mission)}>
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
        <div className="flex items-center gap-3">
            <ShipPortrait faction={boss.sprite.faction} type={boss.sprite.type} className="w-24 shrink-0 sm:w-32" />
            <div className="min-w-0">
                <span className="font-display text-lg font-bold">{boss.name}</span>
                <span className="block text-sm">{boss.description}</span>
                <span className="block text-sm text-muted">Level {boss.level} · {fleetSize}</span>
                <span className="block text-sm text-muted">First victory: {rewards}</span>
            </div>
        </div>
        {boss.defeated
            ? <p className="text-sm font-semibold text-gold">Defeated</p>
            : <Button className="self-end justify-self-start" disabled={inBattle || !ready || !boss.levelReached}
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
