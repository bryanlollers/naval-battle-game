import { Suspense, lazy, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Outlet, useLocation, useNavigate, useOutletContext } from 'react-router';
import { GameBanner } from './GameBanner';
import { CaptainsQuartersPage } from '../features/captains-quarters/CaptainsQuartersPage';
import { researchState } from '../features/captains-quarters/skillData';
import type { Skills } from '../features/captains-quarters/skillData';
import { ChallengesPage } from '../features/challenges/ChallengesPage';
import { ExpeditionPage } from '../features/expedition/ExpeditionPage';
import { Docks } from '../features/docks/Docks';
import type { DockPlayer } from '../features/docks/Docks';
import { ExplorationPage } from '../features/exploration/ExplorationPage';
import { FleetPage } from '../features/fleet-management/FleetPage';
import type { Fleet } from '../features/fleet-management/FleetPage';
import { SettingsPage } from '../features/settings/SettingsPage';
import { ShipsPage, underConstruction } from '../features/ship-management/ShipsPage';
import { FoundryPage } from '../features/foundry/FoundryPage';
import { ShipyardPage } from '../features/shipyard/ShipyardPage';
import { WeaponsPage } from '../features/weapon-management/WeaponsPage';
import { rarities } from '../shared/weaponData';
import type { Foundry, Weapon } from '../shared/weaponData';
import { ImageGate } from '../shared/imageLoading';
import { errorMessage, request, requestPrefetched } from '../shared/request';
import { serverNow, useNow } from '../shared/serverClock';
import { showTimerNotice } from '../shared/notice';
import { isBuilt } from '../shared/shipData';
import type { Ship, Shipyard } from '../shared/shipData';
import type { MasteryDraft, MasteryShipType } from '../shared/masteryData';
import { Button, ErrorText, Panel, PanelLoading } from '../shared/ui';

interface GameData {
    player: DockPlayer;
    ships: Ship[];
    weapons: Weapon[];
    fleets: Fleet[];
    /** Ships in the active battle. */
    battleShipIds: number[];
    maxFleets: number;
    stashCapacity: number;
    inventoryCapacity: number;
    shipyard: Shipyard;
    foundry: Foundry;
    skills: Skills;
}

/**
 * What a change sends back: only the sections it touched. Ships and weapons hold just the changed entries, merged by id;
 * the other sections are whole.
 */
type GameUpdate = Partial<Pick<GameData, 'player' | 'ships' | 'weapons' | 'fleets' | 'skills'>>;

/** Replace entries by id and add new ones, keeping the list in id order like the server sends it. */
function mergeById<T extends { id: number }>(list: T[], changed: T[] | undefined) {
    if (!changed?.length) return list;
    const byId = new Map(list.map((entry) => [entry.id, entry]));
    for (const entry of changed) byId.set(entry.id, entry);
    return [...byId.values()].sort((a, b) => a.id - b.id);
}

function applyUpdate(data: GameData, update: GameUpdate): GameData {
    return {
        ...data,
        player: update.player ?? data.player,
        ships: mergeById(data.ships, update.ships),
        weapons: mergeById(data.weapons, update.weapons),
        fleets: update.fleets ?? data.fleets,
        skills: update.skills ?? data.skills,
    };
}

const placeholderData: GameData = {
    player: {
        id: 0, name: '',
        faction: { id: '', name: '', shortName: '', classification: 'naval', motto: '', description: '', selectable: false },
        level: 1, experience: 0, experienceToNextLevel: null, gold: 0,
        mastery: {
            earned: 0, allocated: 0, available: 0, resetCost: 0, caps: {}, maxPerStat: 0, shipTypes: [],
            perPoint: { hullPoints: 0, attack: 0, defense: 0, accuracy: 0, evasion: 0, speed: 0, criticalChance: 0, criticalDamage: 0, criticalResistance: 0 },
        },
    },
    ships: [], weapons: [], fleets: [], battleShipIds: [], maxFleets: 0, stashCapacity: 0, inventoryCapacity: 0,
    shipyard: { designs: [], maxUpgradeLevel: 0, upgradeBonusPercent: {} as Shipyard['upgradeBonusPercent'] },
    foundry: { types: [], designs: [], maxEnhancement: 0 },
    skills: { catalog: [], factionSkill: null, loadouts: [], activeLoadout: 1, maxLoadoutSkills: 0 },
};

/** Banner title of each game page, by path. */
const pageTitles: Record<string, string> = {
    '/docks': 'Docks',
    '/ships': 'Ship Management',
    '/fleet': 'Fleet Management',
    '/weapons': 'Weapons Management',
    '/shipyard': 'Shipyard',
    '/foundry': 'Foundry',
    '/quarters': 'Captain’s Quarters',
    '/exploration': 'Exploration',
    '/tavern': 'Tavern',
    '/challenges': 'Faction Challenge',
    '/expedition': 'The Endless Voyage',
    '/battle': 'Battle',
    '/settings': 'Settings',
};


interface GameContext {
    data: GameData;
    /** Ships that have finished construction, and the weapons not held by an unfinished ship. */
    builtShips: Ship[];
    usableWeapons: Weapon[];
    renameShip: (id: number, name: string) => void;
    renamePlayer: (name: string) => void;
    equipWeapon: (shipId: number, weaponId: number) => Promise<void>;
    buildShip: (type: string) => Promise<void>;
    upgradeShip: (shipId: number, part: string) => Promise<void>;
    buyWeapon: (designId: string) => Promise<void>;
    enhanceWeapon: (weaponId: number) => Promise<void>;
    stashWeapon: (weaponId: number) => Promise<void>;
    unstashWeapon: (weaponId: number) => Promise<void>;
    sellWeapon: (weaponId: number) => Promise<void>;
    createFleet: () => Promise<void>;
    saveFleet: (fleetId: number, name: string, shipIds: number[]) => Promise<void>;
    deleteFleet: (fleetId: number) => Promise<void>;
    researchSkill: (skillId: string) => Promise<void>;
    saveLoadout: (position: number, name: string, skillIds: string[]) => Promise<void>;
    activateLoadout: (position: number) => Promise<void>;
    allocateMastery: (allocations: MasteryDraft) => Promise<void>;
    resetMastery: (shipType: MasteryShipType | 'all') => Promise<void>;
    setGold: (gold: number) => void;
    /** Reload the player's data, e.g. after a battle changed what is locked or under repair. */
    reload: () => void;
}

function takeFreshUnlocks(kind: string, playerId: number, ids: string[]): Set<string> {
    try {
        const key = `seen-${kind}:${playerId}`;
        const saved = localStorage.getItem(key);
        const parsed: unknown = saved === null ? [] : JSON.parse(saved);
        const seen = new Set(Array.isArray(parsed) ? parsed.filter((id): id is string => typeof id === 'string') : []);
        const fresh = ids.filter((id) => !seen.has(id));
        if (fresh.length > 0) localStorage.setItem(key, JSON.stringify([...seen, ...fresh]));
        return new Set(saved === null ? [] : fresh);
    } catch {
        return new Set();
    }
}

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

/** Longest wait between clock updates in the layout, in milliseconds. */
const MAX_CLOCK_WAIT = 60_000;

/** Layout route for the signed-in game pages: loads the player's data once and shares it with every page. */
export function GameLayout() {
    const [data, setData] = useState<GameData | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    // Advances when a timer ends, not every second: the layout and pages without countdowns rerender only then.
    // Pages that show countdowns tick on their own with useNow.
    const [now, setNow] = useState(serverNow);
    const pathname = useLocation().pathname;
    const title = pageTitles[pathname] ?? 'Naval Battle';
    // A battle fills the screen: no banner.
    const showBanner = pathname !== '/battle';
    // Stable so pages can depend on it in effects.
    const setGold = useCallback((gold: number) => {
        setData((current) => current && current.player.gold !== gold ? { ...current, player: { ...current.player, gold } } : current);
    }, []);

    // Wake at the next timer end so ships leave construction and finished timers are announced without a reload.
    // The wait is capped, so a corrected server clock is picked up within a minute.
    useEffect(() => {
        if (!data) return;
        const ends = [
            ...data.ships.flatMap((ship) => ship.repair ? [ship.completesAt, ship.repair.completesAt] : [ship.completesAt]),
            ...data.fleets.flatMap((fleet) => fleet.salvage ? [fleet.salvage.completesAt] : []),
            ...data.skills.catalog.flatMap((skill) => skill.completesAt ? [skill.completesAt] : []),
        ].map(Date.parse).filter((end) => end > now);
        const next = Math.min(...ends, now + MAX_CLOCK_WAIT);
        const timer = setTimeout(() => setNow(serverNow()), Math.min(next - serverNow(), MAX_CLOCK_WAIT));
        return () => clearTimeout(timer);
    }, [data, now]);

    useEffect(() => {
        const controller = new AbortController();
        requestPrefetched<GameData>('/api/game', { signal: controller.signal })
            .then((result) => {
                if (controller.signal.aborted) return;
                setData(result);
                setError('');
            })
            .catch((failure: unknown) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, [attempt]);

    // Announce each timer that ran out since the last tick. Starts from the first tick, so timers that ended while away are not announced.
    // Each timer is announced once, by key: a clock correction can step `now` back and pass the same end time twice.
    const lastTick = useRef<number | null>(null);
    const announced = useRef(new Set<string>());
    useEffect(() => {
        const since = lastTick.current;
        lastTick.current = since === null ? now : Math.max(since, now);
        if (data === null || since === null) return;
        const announce = (key: string, completesAt: string, notice: Parameters<typeof showTimerNotice>[0]) => {
            const end = Date.parse(completesAt);
            if (end <= since || end > now || announced.current.has(key)) return;
            announced.current.add(key);
            showTimerNotice(notice);
        };
        for (const ship of data.ships) {
            announce(`build:${ship.id}`, ship.completesAt, { title: 'Ship Built', message: `${ship.name} is ready to join a fleet.` });
            if (ship.repair) {
                announce(`repair:${ship.id}:${ship.repair.completesAt}`, ship.repair.completesAt,
                    { title: 'Repairs Complete', message: `${ship.name} is repaired and ready to sail.` });
            }
        }
        for (const fleet of data.fleets) {
            if (fleet.salvage) {
                announce(`salvage:${fleet.id}:${fleet.salvage.completesAt}`, fleet.salvage.completesAt,
                    { title: 'Salvage Complete', message: `${fleet.name} has returned from ${fleet.salvage.regionName}.` });
            }
        }
        for (const skill of data.skills.catalog) {
            if (skill.completesAt) announce(`research:${skill.id}`, skill.completesAt, { title: 'Research Complete', message: `${skill.name} is learned.` });
        }
    }, [data, now]);

    useEffect(() => {
        if (!data) return;
        const freshDesigns = takeFreshUnlocks('foundry-designs', data.player.id, data.foundry.designs.map((design) => design.designId));
        if (freshDesigns.size > 0) {
            const freshRarities = rarities.filter((rarity) => data.foundry.designs
                .some((design) => design.rarity === rarity && freshDesigns.has(design.designId))).map(capitalize);
            showTimerNotice({
                title: 'New Weapons Available',
                message: `${freshRarities.join(', ')} weapons are now for sale in the Foundry.`,
            });
        }
        const unlockedSkills = data.skills.catalog.filter((skill) => skill.state !== 'locked');
        const freshSkillIds = takeFreshUnlocks('research', data.player.id, unlockedSkills.map((skill) => skill.id));
        const freshSkills = unlockedSkills.filter((skill) => freshSkillIds.has(skill.id));
        if (freshSkills.length > 0) {
            const others = freshSkills.length - 1;
            showTimerNotice({
                title: 'New Research Available',
                message: `${freshSkills[0].name}${others > 0 ? ` and ${others} more` : ''} can be researched in the Captain’s Quarters.`,
            });
        }
    }, [data]);

    // Reload once a fleet returns from salvage so the server pays out its gold.
    const returned = data?.fleets.filter((fleet) => fleet.salvage && Date.parse(fleet.salvage.completesAt) <= now).length ?? 0;
    useEffect(() => {
        if (returned > 0) setAttempt((current) => current + 1);
    }, [returned]);

    const retry = () => { setError(''); setAttempt((current) => current + 1); };

    // Memoized so pages rerender only when the data changes or a timer ends.
    const context = useMemo((): GameContext | null => {
        if (!data) return null;
        const builtShips = data.ships.filter((ship) => isBuilt(ship, now));
        const builtIds = new Set(builtShips.map((ship) => ship.id));
        const update = (changes: GameUpdate) => setData((current) => current && applyUpdate(current, changes));
        return {
            data,
            builtShips,
            usableWeapons: data.weapons.filter((weapon) => !weapon.stashed && (weapon.shipId === null || builtIds.has(weapon.shipId))),
            renameShip(id, name) {
                setData((current) => current && ({
                    ...current, ships: current.ships.map((ship) => ship.id === id ? { ...ship, name } : ship),
                }));
            },
            renamePlayer(name) {
                setData((current) => current && ({ ...current, player: { ...current.player, name } }));
            },
            async equipWeapon(shipId, weaponId) {
                update(await request<GameUpdate>(`/api/ships/${shipId}/weapon`, { method: 'PUT', data: { weaponId } }));
            },
            async buildShip(type) {
                update(await request<GameUpdate>('/api/ships', { method: 'POST', data: { type } }));
            },
            async upgradeShip(shipId, part) {
                update(await request<GameUpdate>(`/api/ships/${shipId}/upgrades`, { method: 'POST', data: { part } }));
            },
            async buyWeapon(designId) {
                update(await request<GameUpdate>('/api/weapons', { method: 'POST', data: { designId } }));
            },
            async unstashWeapon(weaponId) {
                update(await request<GameUpdate>(`/api/weapons/${weaponId}/stash`, { method: 'DELETE' }));
            },
            async sellWeapon(weaponId) {
                const changes = await request<GameUpdate>(`/api/weapons/${weaponId}`, { method: 'DELETE' });
                setData((current) => current && applyUpdate({ ...current, weapons: current.weapons.filter((weapon) => weapon.id !== weaponId) }, changes));
            },
            async stashWeapon(weaponId) {
                update(await request<GameUpdate>(`/api/weapons/${weaponId}/stash`, { method: 'POST' }));
            },
            async enhanceWeapon(weaponId) {
                update(await request<GameUpdate>(`/api/weapons/${weaponId}/enhancements`, { method: 'POST' }));
            },
            async createFleet() {
                update(await request<GameUpdate>('/api/fleets', { method: 'POST' }));
            },
            async saveFleet(fleetId, name, shipIds) {
                update(await request<GameUpdate>(`/api/fleets/${fleetId}`, { method: 'PUT', data: { name, shipIds } }));
            },
            async deleteFleet(fleetId) {
                update(await request<GameUpdate>(`/api/fleets/${fleetId}`, { method: 'DELETE' }));
            },
            async researchSkill(skillId) {
                update(await request<GameUpdate>('/api/skills/research', { method: 'POST', data: { skillId } }));
            },
            async saveLoadout(position, name, skillIds) {
                update(await request<GameUpdate>(`/api/skill-loadouts/${position}`, { method: 'PUT', data: { name, skillIds } }));
            },
            async allocateMastery(allocations) {
                update(await request<GameUpdate>('/api/mastery', { method: 'PUT', data: { allocations } }));
            },
            async resetMastery(shipType) {
                update(await request<GameUpdate>('/api/mastery/reset', { method: 'POST', data: { shipType } }));
            },
            setGold,
            reload: () => setAttempt((current) => current + 1),
            async activateLoadout(position) {
                update(await request<GameUpdate>('/api/skill-loadouts/active', { method: 'PUT', data: { position } }));
            },
        };
    }, [data, now, setGold]);
    const placeholderContext = useMemo((): GameContext => {
        const wait = async () => {};
        return {
            data: placeholderData, builtShips: [], usableWeapons: [],
            renameShip() {}, renamePlayer() {},
            equipWeapon: wait, buildShip: wait, upgradeShip: wait, buyWeapon: wait, enhanceWeapon: wait, stashWeapon: wait, unstashWeapon: wait, sellWeapon: wait,
            createFleet: wait, saveFleet: wait, deleteFleet: wait, researchSkill: wait, saveLoadout: wait, activateLoadout: wait, allocateMastery: wait, resetMastery: wait,
            setGold, reload: () => setAttempt((current) => current + 1),
        };
    }, [setGold]);

    if (error && !context) {
        return <>
            {showBanner && <GameBanner title={title} />}
            <Panel className="grid justify-items-start gap-4">
                <ErrorText>{error}</ErrorText>
                <Button onClick={retry}>Try Again</Button>
            </Panel>
        </>;
    }

    return <>
        {showBanner && <GameBanner title={title} player={data?.player} />}
        {error && <Panel className="mb-4 flex flex-wrap items-center gap-4">
            <ErrorText>Could not refresh your game: {error}</ErrorText>
            <Button onClick={retry}>Try Again</Button>
        </Panel>}
        {pathname === '/exploration' || pathname === '/challenges' || pathname === '/expedition' || pathname === '/tavern' ? <Outlet context={context ?? placeholderContext} />
            : pathname === '/battle' ? (context ? <Outlet context={context} /> : <p className="text-muted" role="status">Loading {title}…</p>)
            : pathname === '/settings' && !context ? <Panel loading={`Loading ${title}…`}>{null}</Panel>
            : !context ? <PanelLoading.Provider value={`Loading ${title}…`}><Outlet context={placeholderContext} /></PanelLoading.Provider>
            : <ImageGate key={pathname} label={`Loading ${title}…`}><Outlet context={context} /></ImageGate>}
    </>;
}

const useGame = () => useOutletContext<GameContext>();

export function DocksRoute() {
    const { data, builtShips, usableWeapons } = useGame();
    const now = useNow();
    const research = data.skills.catalog.flatMap((skill) => researchState(skill, now) === 'researching' && skill.startedAt && skill.completesAt
        ? [{ name: skill.name, startedAt: skill.startedAt, completesAt: skill.completesAt }]
        : []);
    return <Docks research={research} player={data.player} fleets={data.fleets} now={now} shipCount={builtShips.length} fleetCount={data.fleets.length} maxFleets={data.maxFleets} weaponCount={usableWeapons.length} ships={data.ships} buildHours={data.shipyard.designs} />;
}

/**
 * Ships at sea, by id, with the reason: in the active battle or in a fleet away on salvage. The server refuses to
 * upgrade them or change their weapons until they are back in port.
 */
function lockedShips(data: GameData, now: number): ReadonlyMap<number, string> {
    const locked = new Map<number, string>();
    for (const { salvage, shipIds } of data.fleets) {
        if (salvage && Date.parse(salvage.completesAt) > now) shipIds.forEach((id) => locked.set(id, 'Away on salvage'));
    }
    data.battleShipIds.forEach((id) => locked.set(id, 'In battle'));
    return locked;
}

export function ShipsRoute() {
    const { data, builtShips, usableWeapons, renameShip, equipWeapon } = useGame();
    const now = useNow();
    // Ships whose fleet is away on salvage, with that trip.
    const away = Object.fromEntries(data.fleets.flatMap(({ name, salvage, shipIds }) => salvage && Date.parse(salvage.completesAt) > now
        ? shipIds.map((id) => [id, { fleetName: name, salvage }])
        : []));
    const navigate = useNavigate();
    const locked = new Map(lockedShips(data, now));
    for (const ship of data.ships) {
        if (!builtShips.includes(ship)) locked.set(ship.id, underConstruction);
    }
    return <ShipsPage ships={data.ships} away={away} locked={locked} now={now} buildHours={data.shipyard.designs} mastery={data.player.mastery} onRename={renameShip}
        weapons={usableWeapons} onEquip={equipWeapon}
        onUpgrade={(shipId) => navigate('/shipyard', { state: { upgradeShipId: shipId } })} />;
}

export function FleetRoute() {
    const { data, builtShips, createFleet, saveFleet, deleteFleet } = useGame();
    const now = useNow();
    return <FleetPage ships={builtShips} fleets={data.fleets} maxFleets={data.maxFleets} now={now}
        onCreate={createFleet} onSave={saveFleet} onDelete={deleteFleet} />;
}

function inventoryWeapons(data: GameData): Weapon[] {
    return data.weapons.filter((weapon) => !weapon.stashed);
}

export function WeaponsRoute() {
    const { data, builtShips, equipWeapon, stashWeapon, unstashWeapon, sellWeapon } = useGame();
    const now = useNow();
    const navigate = useNavigate();
    const building = new Set(data.ships.filter((ship) => !builtShips.includes(ship)).map((ship) => ship.id));
    const locked = new Map(lockedShips(data, now));
    for (const id of building) locked.set(id, 'Under construction');
    return <WeaponsPage ships={data.ships} weapons={inventoryWeapons(data)} inventoryCapacity={data.inventoryCapacity}
        stash={data.weapons.filter((weapon) => weapon.stashed)} stashCapacity={data.stashCapacity}
        locked={locked} building={building} onEquip={equipWeapon} onStash={stashWeapon} onUnstash={unstashWeapon} onSell={sellWeapon}
        onUpgrade={(weaponId) => navigate('/foundry', { state: { upgradeWeaponId: weaponId } })} />;
}

export function ShipyardRoute() {
    const { data, builtShips, buildShip, upgradeShip } = useGame();
    const now = useNow();
    // Sent from Ship Management: open the Upgrade tab on that ship.
    const shipId = (useLocation().state as { upgradeShipId?: number } | null)?.upgradeShipId ?? null;
    return <ShipyardPage ships={builtShips} underConstruction={data.ships.filter((ship) => !builtShips.includes(ship))} now={now}
        shipyard={data.shipyard} mastery={data.player.mastery} gold={data.player.gold} locked={lockedShips(data, now)}
        inventoryFull={inventoryWeapons(data).length >= data.inventoryCapacity} onBuild={buildShip} onUpgrade={upgradeShip} initialUpgradeShipId={shipId} />;
}

export function FoundryRoute() {
    const { data, builtShips, buyWeapon, enhanceWeapon } = useGame();
    const now = useNow();
    // Sent from Weapons Management: open the Upgrade tab on that weapon.
    const weaponId = (useLocation().state as { upgradeWeaponId?: number } | null)?.upgradeWeaponId ?? null;
    return <FoundryPage foundry={data.foundry} weapons={inventoryWeapons(data)} ships={builtShips} gold={data.player.gold} locked={lockedShips(data, now)}
        inventoryFull={inventoryWeapons(data).length >= data.inventoryCapacity} inventoryCapacity={data.inventoryCapacity} onBuy={buyWeapon} onEnhance={enhanceWeapon} initialUpgradeWeaponId={weaponId} />;
}

export function QuartersRoute() {
    const { data, researchSkill, saveLoadout, activateLoadout, allocateMastery, resetMastery } = useGame();
    const now = useNow();
    return <CaptainsQuartersPage skills={data.skills} faction={data.player.faction} gold={data.player.gold} now={now}
        mastery={data.player.mastery} ships={data.ships} designs={data.shipyard.designs}
        onResearch={researchSkill} onSaveLoadout={saveLoadout} onActivateLoadout={activateLoadout}
        onAllocateMastery={allocateMastery} onResetMastery={resetMastery} />;
}

export function ExplorationRoute() {
    const { setGold, reload } = useGame();
    const now = useNow();
    const navigate = useNavigate();
    return <ExplorationPage now={now} onGold={setGold} onSalvage={reload} onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

export function ChallengesRoute() {
    const { data, setGold } = useGame();
    const now = useNow();
    const navigate = useNavigate();
    // After a challenge battle the page reopens on the faction just fought.
    const initialFactionId = new URLSearchParams(useLocation().search).get('faction');
    return <ChallengesPage initialFactionId={initialFactionId} playerFactionId={data.player.faction.id} now={now}
        onGold={setGold} onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

export function ExpeditionRoute() {
    const navigate = useNavigate();
    return <ExpeditionPage onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

// The battle pulls in PixiJS: load it only when a battle opens, so the other pages start without it.
const BattlePage = lazy(() => import('../features/combat/BattlePage').then((module) => ({ default: module.BattlePage })));

export function BattleRoute() {
    const { reload } = useGame();
    const navigate = useNavigate();
    // The battle just started, when a mission page sent the player here; otherwise the one in progress.
    const battleId = (useLocation().state as { battleId?: number } | null)?.battleId ?? null;
    return <Suspense fallback={<p className="text-muted" role="status">Loading Battle…</p>}>
        {/* Keyed by the requested battle, so moving between two battles in history starts a fresh view. */}
        <BattlePage key={battleId ?? 'active'} battleId={battleId} onExit={(exit) => {
            reload();
            if (exit?.expedition) navigate('/expedition');
            else if (exit?.challengeFaction) navigate(`/challenges?faction=${encodeURIComponent(exit.challengeFaction)}`);
            else if (exit === null || exit.victory) navigate('/exploration');
            else navigate('/docks');
        }} />
    </Suspense>;
}

export function SettingsRoute() {
    const { data, renamePlayer } = useGame();
    return <SettingsPage playerName={data.player.name} onRename={renamePlayer} />;
}
