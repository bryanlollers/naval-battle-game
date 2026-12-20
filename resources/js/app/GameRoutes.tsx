import { Suspense, lazy, useCallback, useEffect, useMemo, useState } from 'react';
import { Outlet, useLocation, useNavigate, useOutletContext } from 'react-router';
import { GameBanner } from './GameBanner';
import { CaptainsQuartersPage } from '../features/captains-quarters/CaptainsQuartersPage';
import type { Skills } from '../features/captains-quarters/skillData';
import { ChallengesPage } from '../features/challenges/ChallengesPage';
import { ExpeditionPage } from '../features/expedition/ExpeditionPage';
import { Port } from '../features/port/Port';
import type { PortPlayer } from '../features/port/Port';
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
import { isBuilt, isCombatDesign } from '../shared/shipData';
import type { Ship, Shipyard } from '../shared/shipData';
import type { SalvageShip } from '../shared/salvage';
import type { MasteryDraft, MasteryShipType } from '../shared/masteryData';
import { Button, ErrorText, Panel, PanelLoading, Spinner } from '../shared/ui';
import { Modal } from '../shared/Modal';
import { dateLabel } from '../shared/DayProgress';

interface GameData {
    player: PortPlayer;
    ships: Ship[];
    weapons: Weapon[];
    fleets: Fleet[];
    salvageShips: SalvageShip[];
    /** Ships in the active battle. */
    battleShipIds: number[];
    maxFleets: number;
    maxSalvageShips: number;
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
type GameUpdate = Partial<Pick<GameData, 'player' | 'ships' | 'weapons' | 'fleets' | 'skills' | 'salvageShips'>>;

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
        salvageShips: update.salvageShips ?? data.salvageShips,
        skills: update.skills ?? data.skills,
    };
}

const placeholderData: GameData = {
    player: {
        id: 0, name: '',
        faction: { id: '', name: '', shortName: '', classification: 'naval', motto: '', description: '', selectable: false },
        level: 1, experience: 0, experienceToNextLevel: null, gold: 0, currentDay: 1,
        mastery: {
            earned: 0, allocated: 0, available: 0, resetCost: 0, caps: {}, maxPerStat: 0, shipTypes: [],
            perPoint: { hullPoints: 0, attack: 0, defense: 0, accuracy: 0, evasion: 0, speed: 0, criticalChance: 0, criticalDamage: 0, criticalResistance: 0 },
        },
    },
    ships: [], weapons: [], fleets: [], salvageShips: [], battleShipIds: [], maxFleets: 0, maxSalvageShips: 0, stashCapacity: 0, inventoryCapacity: 0,
    shipyard: { designs: [], maxUpgradeLevel: 0, partGains: {} },
    foundry: { types: [], designs: [], maxEnhancement: 0 },
    skills: { catalog: [], factionSkill: null, loadouts: [], activeLoadout: 1, maxLoadoutSkills: 0 },
};

/** Banner title of each game page, by path. */
const pageTitles: Record<string, string> = {
    '/port': 'Port',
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
    buildSalvageShip: (size: string) => Promise<void>;
    sellShip: (shipId: number) => Promise<void>;
    sellSalvageShip: (shipId: number) => Promise<void>;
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
    /** Reload the player's data, e.g. after a battle advanced the day. */
    reload: () => void;
}

function takeFreshUnlocks(kind: string, playerId: number, ids: string[]): Set<string> {
    try {
        const key = `seen-${kind}:${playerId}`;
        const saved = localStorage.getItem(key);
        const parsed: unknown = saved === null ? [] : JSON.parse(saved);
        const seen = new Set(Array.isArray(parsed) ? parsed.filter((id): id is string => typeof id === 'string') : []);
        const fresh = ids.filter((id) => !seen.has(id));
        if (saved === null || fresh.length > 0) localStorage.setItem(key, JSON.stringify([...seen, ...fresh]));
        return new Set(saved === null ? [] : fresh);
    } catch {
        return new Set();
    }
}

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

interface CompletedEvent {
    key: string;
    title: string;
    message: string;
}

function CompletedEventsModal({ day, events, onClose }: { day: number; events: CompletedEvent[]; onClose: () => void }) {
    return <Modal wide={events.length > 4} labelledBy="completed-events-heading" onCancel={onClose}>
        <h2 id="completed-events-heading" className="font-display text-xl font-bold text-gold">
            {events.length === 1 ? events[0].title : `${dateLabel(day)} Report`}
        </h2>
        {events.length === 1 ? <p className="font-body text-text">{events[0].message}</p>
            : <ul className="grid gap-2">
                {events.map((event) => <li key={event.key} className="grid gap-0.5 rounded-md border border-line bg-deep/40 px-3 py-2">
                    <strong className="font-display text-sm text-gold">{event.title}</strong>
                    <span className="font-body text-sm text-text">{event.message}</span>
                </li>)}
            </ul>}
        <Button variant="primary" className="justify-self-end" onClick={onClose}>Continue</Button>
    </Modal>;
}

type DaySnapshot = {
    player: Pick<GameData['player'], 'currentDay'>;
    ships: Pick<Ship, 'id' | 'name' | 'completesOnDay'>[];
    salvageShips: SalvageShip[];
    skills: { catalog: Pick<Skills['catalog'][number], 'id' | 'name' | 'state'>[] };
};

const daySnapshotKey = (playerId: number) => `day-snapshot:${playerId}`;

function takeDaySnapshot(data: GameData): DaySnapshot | null {
    const key = daySnapshotKey(data.player.id);
    let saved: DaySnapshot | null = null;
    try {
        const stored = localStorage.getItem(key);
        saved = stored === null ? null : JSON.parse(stored) as DaySnapshot;
        const snapshot: DaySnapshot = {
            player: { currentDay: data.player.currentDay },
            ships: data.ships.map(({ id, name, completesOnDay }) => ({ id, name, completesOnDay })),
            salvageShips: data.salvageShips,
            skills: { catalog: data.skills.catalog.map(({ id, name, state }) => ({ id, name, state })) },
        };
        localStorage.setItem(key, JSON.stringify(snapshot));
    } catch {
        return null;
    }
    return saved;
}

function completedActivities(before: DaySnapshot, after: DaySnapshot): CompletedEvent[] {
    const day = after.player.currentDay;
    if (day <= before.player.currentDay) return [];
    const wasBuilding = (completesOnDay: number) => before.player.currentDay < completesOnDay && day >= completesOnDay;
    const learned = new Set(after.skills.catalog.filter((skill) => skill.state === 'learned').map((skill) => skill.id));
    return [
        ...before.ships.filter((ship) => wasBuilding(ship.completesOnDay))
            .map((ship) => ({ key: `build:${ship.id}`, title: 'Ship Built', message: `${ship.name} is ready to join a fleet.` })),
        ...before.salvageShips.filter((ship) => wasBuilding(ship.completesOnDay))
            .map((ship) => ({ key: `salvage-build:${ship.id}`, title: 'Ship Built', message: `${ship.name} is ready to salvage.` })),
        ...before.salvageShips.flatMap((ship) => ship.dispatch && ship.dispatch.completesOnDay <= day ? [{
            key: `salvage:${ship.id}:${ship.dispatch.missionId}:${ship.dispatch.completesOnDay}`,
            title: 'Salvage Complete',
            message: `${ship.name} has returned from ${ship.dispatch.regionName} with ${ship.dispatch.gold.toLocaleString()} gold.`,
        }] : []),
        ...before.skills.catalog.filter((skill) => skill.state === 'researching' && learned.has(skill.id))
            .map((skill) => ({ key: `research:${skill.id}`, title: 'Research Complete', message: `${skill.name} is learned.` })),
    ];
}

function takeUnlockEvents(data: GameData): CompletedEvent[] {
    const events: CompletedEvent[] = [];
    const freshDesigns = takeFreshUnlocks('foundry-designs', data.player.id, data.foundry.designs.map((design) => design.designId));
    if (freshDesigns.size > 0) {
        const freshRarities = rarities.filter((rarity) => data.foundry.designs
            .some((design) => design.rarity === rarity && freshDesigns.has(design.designId))).map(capitalize);
        events.push({
            key: `weapons:${[...freshDesigns].join(',')}`,
            title: 'New Weapons Available',
            message: `${freshRarities.join(', ')} weapons are now for sale in the Foundry.`,
        });
    }
    const unlockedSkills = data.skills.catalog.filter((skill) => skill.state !== 'locked');
    const freshSkillIds = takeFreshUnlocks('research', data.player.id, unlockedSkills.map((skill) => skill.id));
    const freshSkills = unlockedSkills.filter((skill) => freshSkillIds.has(skill.id));
    if (freshSkills.length > 0) {
        const others = freshSkills.length - 1;
        events.push({
            key: `skills:${[...freshSkillIds].join(',')}`,
            title: 'New Research Unlocked',
            message: `${freshSkills[0].name}${others > 0 ? ` and ${others} more` : ''} can be researched in the Captain’s Quarters.`,
        });
    }
    return events;
}

/** Layout route for the signed-in game pages: loads the player's data once and shares it with every page. */
function showActivityCheck(dialog: HTMLDialogElement | null) {
    if (!dialog) return;
    dialog.showModal();
    return () => dialog.close();
}

function ActivityCheckOverlay() {
    return <dialog ref={showActivityCheck} onCancel={(event) => event.preventDefault()} aria-labelledby="activity-check"
        className="m-auto bg-transparent p-4 text-text backdrop:bg-black/80">
        <p id="activity-check" role="status" className="flex items-center gap-3 text-lg">
            <Spinner /> A new day dawns…
        </p>
    </dialog>;
}

export function GameLayout({ returningFromBattle }: { returningFromBattle: boolean }) {
    const { pathname, state } = useLocation();
    const [checkingActivities, setCheckingActivities] = useState(returningFromBattle && state?.dayAdvanced !== false);
    const [data, setData] = useState<GameData | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const title = pageTitles[pathname] ?? 'Naval Battle';
    // A battle fills the screen: no banner.
    const showBanner = pathname !== '/battle';
    // Stable so pages can depend on it in effects.
    const setGold = useCallback((gold: number) => {
        setData((current) => current && current.player.gold !== gold ? { ...current, player: { ...current.player, gold } } : current);
    }, []);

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

    const [completedEvents, setCompletedEvents] = useState<CompletedEvent[]>([]);
    useEffect(() => {
        if (data === null || !showBanner) return;
        const before = takeDaySnapshot(data);
        const fresh = before === null ? [] : completedActivities(before, data);
        fresh.push(...takeUnlockEvents(data));
        setCheckingActivities(false);
        if (fresh.length === 0) return;
        setCompletedEvents((current) => [...current, ...fresh.filter((event) => !current.some((shown) => shown.key === event.key))]);
    }, [data, showBanner]);

    const retry = () => { setError(''); setAttempt((current) => current + 1); };

    const context = useMemo((): GameContext | null => {
        if (!data) return null;
        const builtShips = data.ships.filter((ship) => isBuilt(ship, data.player.currentDay));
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
            async buildSalvageShip(size) {
                update(await request<GameUpdate>('/api/salvage-ships', { method: 'POST', data: { size } }));
            },
            async sellShip(shipId) {
                const changes = await request<GameUpdate>(`/api/ships/${shipId}`, { method: 'DELETE' });
                setData((current) => current && applyUpdate({ ...current, ships: current.ships.filter((ship) => ship.id !== shipId) }, changes));
            },
            async sellSalvageShip(shipId) {
                update(await request<GameUpdate>(`/api/salvage-ships/${shipId}`, { method: 'DELETE' }));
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
    }, [data, setGold]);
    const placeholderContext = useMemo((): GameContext => {
        const wait = async () => {};
        return {
            data: placeholderData, builtShips: [], usableWeapons: [],
            renameShip() {}, renamePlayer() {},
            equipWeapon: wait, buildShip: wait, buildSalvageShip: wait, sellShip: wait, sellSalvageShip: wait, upgradeShip: wait, buyWeapon: wait, enhanceWeapon: wait, stashWeapon: wait, unstashWeapon: wait, sellWeapon: wait,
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

    if (checkingActivities) return <ActivityCheckOverlay />;

    return <>
        {showBanner && <GameBanner title={title} player={data?.player} />}
        {pathname !== '/battle' && data && completedEvents.length > 0
            && <CompletedEventsModal day={data.player.currentDay} events={completedEvents} onClose={() => setCompletedEvents([])} />}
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

export function PortRoute() {
    const { data, builtShips, usableWeapons } = useGame();
    const research = data.skills.catalog.flatMap((skill) => skill.state === 'researching' && skill.completesOnDay !== null
        ? [{ name: skill.name, completesOnDay: skill.completesOnDay }]
        : []);
    return <Port research={research} player={data.player} shipCount={builtShips.length} fleetCount={data.fleets.length} maxFleets={data.maxFleets}
        weaponCount={usableWeapons.length} ships={data.ships} salvageShips={data.salvageShips} />;
}

function lockedShips(data: GameData): ReadonlyMap<number, string> {
    return new Map(data.battleShipIds.map((id) => [id, 'In battle']));
}

export function ShipsRoute() {
    const { data, builtShips, usableWeapons, renameShip, equipWeapon, sellShip, sellSalvageShip } = useGame();
    const navigate = useNavigate();
    const locked = new Map(lockedShips(data));
    for (const ship of data.ships) {
        if (!builtShips.includes(ship)) locked.set(ship.id, underConstruction);
    }
    return <ShipsPage ships={data.ships} locked={locked} currentDay={data.player.currentDay}
        salvageShips={data.salvageShips} salvageDesigns={data.shipyard.designs.filter((design) => design.category === 'salvage')}
        mastery={data.player.mastery} onRename={renameShip} weapons={usableWeapons} onEquip={equipWeapon}
        onSell={sellShip} onSellSalvage={sellSalvageShip}
        onUpgrade={(shipId) => navigate('/shipyard', { state: { upgradeShipId: shipId } })} />;
}

export function FleetRoute() {
    const { data, builtShips, createFleet, saveFleet, deleteFleet } = useGame();
    return <FleetPage ships={builtShips} fleets={data.fleets} maxFleets={data.maxFleets}
        onCreate={createFleet} onSave={saveFleet} onDelete={deleteFleet} />;
}

function inventoryWeapons(data: GameData): Weapon[] {
    return data.weapons.filter((weapon) => !weapon.stashed);
}

export function WeaponsRoute() {
    const { data, builtShips, equipWeapon, stashWeapon, unstashWeapon, sellWeapon } = useGame();
    const navigate = useNavigate();
    const building = new Set(data.ships.filter((ship) => !builtShips.includes(ship)).map((ship) => ship.id));
    const locked = new Map(lockedShips(data));
    for (const id of building) locked.set(id, 'Under construction');
    return <WeaponsPage ships={data.ships} weapons={inventoryWeapons(data)} inventoryCapacity={data.inventoryCapacity}
        stash={data.weapons.filter((weapon) => weapon.stashed)} stashCapacity={data.stashCapacity}
        locked={locked} building={building} onEquip={equipWeapon} onStash={stashWeapon} onUnstash={unstashWeapon} onSell={sellWeapon}
        onUpgrade={(weaponId) => navigate('/foundry', { state: { upgradeWeaponId: weaponId } })} />;
}

export function ShipyardRoute() {
    const { data, builtShips, buildShip, buildSalvageShip, upgradeShip } = useGame();
    const state = useLocation().state as { upgradeShipId?: number; buildDesign?: string } | null;
    return <ShipyardPage key={state?.buildDesign ?? state?.upgradeShipId ?? 'shipyard'} ships={builtShips} underConstruction={data.ships.filter((ship) => !builtShips.includes(ship))}
        salvageShips={data.salvageShips} maxSalvageShips={data.maxSalvageShips} currentDay={data.player.currentDay}
        shipyard={data.shipyard} mastery={data.player.mastery} gold={data.player.gold} locked={lockedShips(data)}
        inventoryFull={inventoryWeapons(data).length >= data.inventoryCapacity} onBuild={buildShip} onBuildSalvage={buildSalvageShip} onUpgrade={upgradeShip}
        initialUpgradeShipId={state?.upgradeShipId ?? null} initialBuildDesign={state?.buildDesign ?? null} />;
}

export function FoundryRoute() {
    const { data, builtShips, buyWeapon, enhanceWeapon } = useGame();
    // Sent from Weapons Management: open the Upgrade tab on that weapon.
    const weaponId = (useLocation().state as { upgradeWeaponId?: number } | null)?.upgradeWeaponId ?? null;
    return <FoundryPage foundry={data.foundry} weapons={inventoryWeapons(data)} ships={builtShips} gold={data.player.gold} locked={lockedShips(data)}
        inventoryFull={inventoryWeapons(data).length >= data.inventoryCapacity} inventoryCapacity={data.inventoryCapacity} onBuy={buyWeapon} onEnhance={enhanceWeapon} initialUpgradeWeaponId={weaponId} />;
}

export function QuartersRoute() {
    const { data, researchSkill, saveLoadout, activateLoadout, allocateMastery, resetMastery } = useGame();
    return <CaptainsQuartersPage skills={data.skills} faction={data.player.faction} gold={data.player.gold} currentDay={data.player.currentDay}
        mastery={data.player.mastery} ships={data.ships} designs={data.shipyard.designs.filter(isCombatDesign)}
        onResearch={researchSkill} onSaveLoadout={saveLoadout} onActivateLoadout={activateLoadout}
        onAllocateMastery={allocateMastery} onResetMastery={resetMastery} />;
}

export function ExplorationRoute() {
    const { data, setGold, reload } = useGame();
    const navigate = useNavigate();
    const salvageShipNames = Object.fromEntries(data.shipyard.designs.filter((design) => design.category === 'salvage').map((design) => [design.type, design.name]));
    return <ExplorationPage salvageShipNames={salvageShipNames} onGold={setGold} onSalvage={reload} onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

export function ChallengesRoute() {
    const { data, setGold } = useGame();
    const navigate = useNavigate();
    // After a challenge battle the page reopens on the faction just fought.
    const initialFactionId = new URLSearchParams(useLocation().search).get('faction');
    return <ChallengesPage initialFactionId={initialFactionId} playerFactionId={data.player.faction.id}
        onGold={setGold} onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

export function ExpeditionRoute() {
    const navigate = useNavigate();
    return <ExpeditionPage onBattle={(battleId) => navigate('/battle', { state: { battleId } })} />;
}

// The battle pulls in PixiJS: load it only when a battle opens, so the other pages start without it.
const BattlePage = lazy(() => import('../features/combat/BattlePage').then((module) => ({ default: module.BattlePage })));

export function BattleRoute() {
    const navigate = useNavigate();
    // The battle just started, when a mission page sent the player here; otherwise the one in progress.
    const battleId = (useLocation().state as { battleId?: number } | null)?.battleId ?? null;
    return <Suspense fallback={<p className="text-muted" role="status">Loading Battle…</p>}>
        {/* Keyed by the requested battle, so moving between two battles in history starts a fresh view. */}
        <BattlePage key={battleId ?? 'active'} battleId={battleId} onExit={(exit) => {
            const dayAdvanced = !!exit?.outcome && exit.outcome !== 'escaped' && !exit.expedition;
            const destination = exit?.expedition ? '/expedition'
                : exit?.challengeFaction ? `/challenges?faction=${encodeURIComponent(exit.challengeFaction)}`
                : exit === null || exit.outcome === 'victory' ? '/exploration' : '/port';
            navigate(destination, { state: { dayAdvanced } });
        }} />
    </Suspense>;
}

export function SettingsRoute() {
    const { data, renamePlayer } = useGame();
    return <SettingsPage playerName={data.player.name} onRename={renamePlayer} />;
}
