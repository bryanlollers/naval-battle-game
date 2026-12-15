import { useEffect, useState, type KeyboardEvent } from 'react';
import { errorMessage, request } from '../../shared/request';
import { SalvageProgress } from '../../shared/salvage';
import { Button, Details, ErrorText, FrameLayers, Panel, framedBox, insetPanel } from '../../shared/ui';
import { Modal } from '../../shared/Modal';
import { BattleDialog } from './BattleDialog';
import type { BattleChoice } from './BattleDialog';
import { SalvageDialog } from './SalvageDialog';
import { canSail } from './explorationData';
import type { Exploration, Fleet, Mission, MissionType, Sea, SeaBoss, SeaDanger } from './explorationData';

const dangerLabels: Record<SeaDanger, string> = { low: 'Low', moderate: 'Moderate', high: 'High', 'very-high': 'Very high', extreme: 'Extreme' };

/** Outline of each sea on the chart, in the 644 × 483 chart coordinate space, by sea id. */
const seaOutlines: Record<string, string> = {
    'trade-wind-sea': '0,0 319,0 319,50 322,65 335,90 345,112 347,133 345,140 337,158 325,175 305,183 280,188 255,188 240,187 225,195 205,205 190,220 175,240 155,255 135,262 120,253 100,247 85,247 65,250 45,255 0,255',
    'far-horizon-sea': '644,0 319,0 319,50 322,65 335,90 345,112 347,133 360,142 385,152 415,160 440,172 455,190 458,215 470,240 487,252 510,253 530,258 550,265 565,278 600,278 644,270',
    'ironwater-sea': '347,133 345,140 337,158 325,175 305,183 280,188 255,188 240,187 225,195 205,205 190,220 175,240 155,255 135,262 142,280 148,300 160,315 185,325 215,332 250,345 275,360 290,372 305,362 320,350 345,340 375,330 410,320 435,310 455,295 475,270 487,252 470,240 458,215 455,190 440,172 415,160 385,152 360,142',
    'lantern-sea': '0,255 45,255 65,250 85,247 100,247 120,253 135,262 142,280 148,300 160,315 185,325 215,332 250,345 275,360 290,372 300,395 305,420 312,450 315,483 0,483',
    'stormglass-sea': '290,372 300,395 305,420 312,450 315,483 644,483 644,270 600,278 565,278 550,265 530,258 510,253 487,252 475,270 455,295 435,310 410,320 375,330 345,340 320,350 305,362',
};

const missionLabels: Record<MissionType, string> = { salvage: 'Salvage', battle: 'Battle' };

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
    /** Called once a battle has started, or to return to the one in progress. */
    onBattle: () => void;
    /** The sea whose details open first, e.g. the one just fought in. */
    initialSeaId?: string | null;
}

/** Sea chart where the player picks a sea and sends fleets on salvage and battle missions. */
export function ExplorationPage({ now, onGold, onBattle, initialSeaId = null }: ExplorationPageProps) {
    const [exploration, setExploration] = useState<Exploration | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [selectedId, setSelectedId] = useState<string | null>(initialSeaId);
    const [salvageMission, setSalvageMission] = useState<Mission | null>(null);
    const [battle, setBattle] = useState<BattleChoice | null>(null);
    const seas = exploration?.seas;
    const selected = seas?.find((sea) => sea.id === selectedId);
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

    if (!seas) return <p className="text-muted" role="status">Loading the charts…</p>;

    const inBattle = exploration?.activeBattleId != null;

    return <div className="grid gap-6">
        {exploration?.gameCompleted && <Panel>
            <p role="status" className="font-semibold text-gold">Every sea boss has fallen. You have conquered the known world.</p>
        </Panel>}
        {inBattle && <Panel className="flex flex-wrap items-center justify-between gap-3">
            <p role="status">Your fleet is in battle. Its ships and your skill loadouts are locked until it ends.</p>
            <Button variant="primary" onClick={onBattle}>Return to Battle</Button>
        </Panel>}
        <section aria-label="Sea chart" className={framedBox.panel}>
            <FrameLayers frame="panel" className="bg-[url('/textures/parchment.webp')] bg-cover bg-center" />
            <div className="relative">
                <img
                    src="/maps/sea-map.webp"
                    alt="Chart of the five seas: the Trade Wind Sea, the Far Horizon Sea, the Ironwater Sea, the Lantern Sea and the Stormglass Sea"
                    className="block w-full mix-blend-multiply sepia saturate-150 contrast-110"
                />
                <svg className="absolute inset-0 size-full" viewBox="0 0 644 483" preserveAspectRatio="none" aria-label="Sea areas">
                    {seas.map((sea) => {
                        const points = seaOutlines[sea.id];
                        if (!points) return null;
                        return <polygon
                            key={sea.id}
                            points={points}
                            role="button"
                            tabIndex={0}
                            aria-label={sea.unlocked ? sea.name : `${sea.name} (locked)`}
                            aria-pressed={sea.id === selectedId}
                            className={'cursor-pointer fill-transparent stroke-transparent stroke-2 outline-none transition-colors '
                                + (sea.unlocked
                                    ? 'hover:fill-ally/30 hover:stroke-ally focus-visible:fill-ally/30 focus-visible:stroke-ally aria-pressed:fill-gold/30 aria-pressed:stroke-gold'
                                    : 'hover:fill-maroon/35 focus-visible:fill-maroon/35 aria-pressed:fill-maroon/50 aria-pressed:stroke-maroon')}
                            onClick={() => setSelectedId(sea.id)}
                            onKeyDown={(event) => onKey(event, sea.id)}
                        />;
                    })}
                </svg>
            </div>
        </section>
        {selected && <SeaDetails sea={selected} fleets={fleets} now={now} inBattle={inBattle}
            onSalvage={setSalvageMission} onBattle={setBattle} onClose={() => setSelectedId(null)} />}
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

/** The selected sea's details and missions, in a modal over the chart. */
function SeaDetails({ sea, onClose, ...actions }: MissionActions & { sea: Sea; onClose: () => void }) {
    const status = !sea.unlocked ? 'Locked' : sea.boss?.defeated ? 'Conquered' : 'Available';

    return <Modal wide labelledBy="sea-heading" onCancel={onClose}>
        <div className="flex items-start justify-between gap-3">
            <h2 id="sea-heading" className="font-display text-xl font-bold text-gold">{sea.name}</h2>
            <button type="button" className="cursor-pointer rounded-md p-1 text-muted hover:bg-raised hover:text-text" aria-label="Close" onClick={onClose}>
                <svg className="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                    <path d="M6 6l12 12M18 6L6 18" />
                </svg>
            </button>
        </div>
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
    </Modal>;
}

function MissionList({ missions, fleets, now, inBattle, onSalvage, onBattle }: MissionActions & { missions: Mission[] }) {
    // A fleet in port with ships, none of them under repair.
    const ready = fleets.some((fleet) => canSail(fleet, now));

    return <ul className="grid gap-2 sm:grid-cols-2">
        {missions.map((mission) => {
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

    return <section aria-labelledby="boss-heading" className={`grid gap-2 rounded-md border border-gold/60 bg-deep px-3 py-2 ${insetPanel}`}>
        <h4 id="boss-heading" className="text-sm font-semibold uppercase tracking-wider text-gold">Sea Boss</h4>
        <div>
            <span className="font-display text-lg font-bold">{boss.name}</span>
            <span className="block text-sm">{boss.description}</span>
            <span className="block text-sm text-muted">Level {boss.level} · {fleetSize}</span>
            <span className="block text-sm text-muted">First victory: {rewards}</span>
        </div>
        {boss.defeated
            ? <p className="text-sm font-semibold text-gold">Defeated</p>
            : <Button variant="primary" className="self-end justify-self-start" disabled={inBattle || !ready || !boss.levelReached}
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
