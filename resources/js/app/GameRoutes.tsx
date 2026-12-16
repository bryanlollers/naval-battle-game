import { useCallback, useEffect, useRef, useState } from 'react';
import { Outlet, useLocation, useNavigate, useOutletContext } from 'react-router';
import { GameBanner } from './GameBanner';
import { BattlePage } from '../features/combat/BattlePage';
import { CaptainsQuartersPage } from '../features/captains-quarters/CaptainsQuartersPage';
import { researchState } from '../features/captains-quarters/skillData';
import type { Skills } from '../features/captains-quarters/skillData';
import { Docks } from '../features/docks/Docks';
import type { DockPlayer } from '../features/docks/Docks';
import { ExplorationPage, chartImages } from '../features/exploration/ExplorationPage';
import { preloadImages } from '../shared/imageLoading';
import { shipSheetUrl } from '../shared/shipSprites';
import { skillIconUrl } from '../shared/SkillIcon';
import { weaponIconUrl } from '../shared/WeaponIcon';
import { FleetPage } from '../features/fleet-management/FleetPage';
import type { Fleet } from '../features/fleet-management/FleetPage';
import { SettingsPage } from '../features/settings/SettingsPage';
import { ShipsPage } from '../features/ship-management/ShipsPage';
import { FoundryPage } from '../features/foundry/FoundryPage';
import { ShipyardPage } from '../features/shipyard/ShipyardPage';
import { WeaponsPage } from '../features/weapon-management/WeaponsPage';
import type { Foundry, Weapon } from '../shared/weaponData';
import { errorMessage, request } from '../shared/request';
import { serverNow } from '../shared/serverClock';
import { showTimerNotice } from '../shared/notice';
import { isBuilt } from '../shared/shipData';
import type { Ship, Shipyard } from '../shared/shipData';
import { Button, ErrorText, Panel } from '../shared/ui';

interface GameData {
    player: DockPlayer;
    ships: Ship[];
    weapons: Weapon[];
    fleets: Fleet[];
    maxFleets: number;
    shipyard: Shipyard;
    foundry: Foundry;
    skills: Skills;
}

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
    '/battle': 'Battle',
    '/settings': 'Settings',
};

/** Loading text for pages that say more than "Loading <title>…", matching the page's own loading text. */
const loadingTexts: Record<string, string> = {
    '/exploration': 'Loading the charts…',
};

interface GameContext {
    data: GameData;
    /** Ships that have finished construction, and the weapons not held by an unfinished ship. */
    builtShips: Ship[];
    usableWeapons: Weapon[];
    now: number;
    renameShip: (id: number, name: string) => void;
    renamePlayer: (name: string) => void;
    equipWeapon: (shipId: number, weaponId: number) => Promise<void>;
    buildShip: (type: string) => Promise<void>;
    upgradeShip: (shipId: number, part: string) => Promise<void>;
    buyWeapon: (designId: string) => Promise<void>;
    enhanceWeapon: (weaponId: number) => Promise<void>;
    createFleet: () => Promise<void>;
    saveFleet: (fleetId: number, name: string, shipIds: number[]) => Promise<void>;
    deleteFleet: (fleetId: number) => Promise<void>;
    researchSkill: (skillId: string) => Promise<void>;
    saveLoadout: (position: number, name: string, skillIds: string[]) => Promise<void>;
    activateLoadout: (position: number) => Promise<void>;
    setGold: (gold: number) => void;
    /** Reload the player's data, e.g. after a battle changed what is locked or under repair. */
    reload: () => void;
}

/** Layout route for the signed-in game pages: loads the player's data once and shares it with every page. */
export function GameLayout() {
    const [data, setData] = useState<GameData | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [now, setNow] = useState(serverNow);
    const pathname = useLocation().pathname;
    const title = pageTitles[pathname] ?? 'Naval Battle';
    // A battle fills the screen: no banner.
    const showBanner = pathname !== '/battle';
    // Stable so pages can depend on it in effects.
    const setGold = useCallback((gold: number) => {
        setData((current) => current && current.player.gold !== gold ? { ...current, player: { ...current.player, gold } } : current);
    }, []);

    // Fetch the sea chart in the background once the game opens, so pages show it at once.
    useEffect(() => {
        preloadImages(Object.values(chartImages));
    }, []);

    // Then the player's faction ship sheet and the icons of their weapons, the foundry's designs and the skills, once
    // the data names them. Rival sheets load with the battle that needs them.
    const iconUrls = data ? [
        shipSheetUrl(`${data.player.faction.id}-sloop`),
        ...data.weapons.map((weapon) => weaponIconUrl(weapon.icon)),
        ...data.foundry.designs.map((design) => weaponIconUrl(design.icon)),
        ...data.skills.catalog.map((skill) => skillIconUrl(skill.id)),
    ].join('|') : '';
    useEffect(() => {
        if (iconUrls) preloadImages(new Set(iconUrls.split('|')));
    }, [iconUrls]);

    // Tick so ships leave construction and countdowns update without a reload.
    useEffect(() => {
        const timer = setInterval(() => setNow(serverNow()), 1000);
        return () => clearInterval(timer);
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        request<GameData>('/api/game', { signal: controller.signal })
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

    // Reload once a fleet returns from salvage so the server pays out its gold.
    const returned = data?.fleets.filter((fleet) => fleet.salvage && Date.parse(fleet.salvage.completesAt) <= now).length ?? 0;
    useEffect(() => {
        if (returned > 0) setAttempt((current) => current + 1);
    }, [returned]);

    const retry = () => { setError(''); setAttempt((current) => current + 1); };

    // Only the first load replaces the page. A failed refresh keeps the page on the data it has and offers a retry.
    if (!data) {
        return <>
            {showBanner && <GameBanner title={title} />}
            {error ? <Panel className="grid justify-items-start gap-4">
                <ErrorText>{error}</ErrorText>
                <Button onClick={retry}>Try Again</Button>
            </Panel> : <p className="text-muted" role="status">{loadingTexts[pathname] ?? `Loading ${title}…`}</p>}
        </>;
    }

    const builtShips = data.ships.filter((ship) => isBuilt(ship, now));
    const context: GameContext = {
        data,
        builtShips,
        usableWeapons: data.weapons.filter((weapon) => weapon.shipId === null || builtShips.some((ship) => ship.id === weapon.shipId)),
        now,
        renameShip(id, name) {
            setData((current) => current && ({
                ...current, ships: current.ships.map((ship) => ship.id === id ? { ...ship, name } : ship),
            }));
        },
        renamePlayer(name) {
            setData((current) => current && ({ ...current, player: { ...current.player, name } }));
        },
        async equipWeapon(shipId, weaponId) {
            setData(await request<GameData>(`/api/ships/${shipId}/weapon`, { method: 'PUT', data: { weaponId } }));
        },
        async buildShip(type) {
            setData(await request<GameData>('/api/ships', { method: 'POST', data: { type } }));
        },
        async upgradeShip(shipId, part) {
            setData(await request<GameData>(`/api/ships/${shipId}/upgrades`, { method: 'POST', data: { part } }));
        },
        async buyWeapon(designId) {
            setData(await request<GameData>('/api/weapons', { method: 'POST', data: { designId } }));
        },
        async enhanceWeapon(weaponId) {
            setData(await request<GameData>(`/api/weapons/${weaponId}/enhancements`, { method: 'POST' }));
        },
        async createFleet() {
            setData(await request<GameData>('/api/fleets', { method: 'POST' }));
        },
        async saveFleet(fleetId, name, shipIds) {
            setData(await request<GameData>(`/api/fleets/${fleetId}`, { method: 'PUT', data: { name, shipIds } }));
        },
        async deleteFleet(fleetId) {
            setData(await request<GameData>(`/api/fleets/${fleetId}`, { method: 'DELETE' }));
        },
        async researchSkill(skillId) {
            setData(await request<GameData>('/api/skills/research', { method: 'POST', data: { skillId } }));
        },
        async saveLoadout(position, name, skillIds) {
            setData(await request<GameData>(`/api/skill-loadouts/${position}`, { method: 'PUT', data: { name, skillIds } }));
        },
        setGold,
        reload: () => setAttempt((current) => current + 1),
        async activateLoadout(position) {
            setData(await request<GameData>('/api/skill-loadouts/active', { method: 'PUT', data: { position } }));
        },
    };

    return <>
        {showBanner && <GameBanner title={title} player={data.player} />}
        {error && <Panel className="mb-4 flex flex-wrap items-center gap-4">
            <ErrorText>Could not refresh your game: {error}</ErrorText>
            <Button onClick={retry}>Try Again</Button>
        </Panel>}
        <Outlet context={context} />
    </>;
}

const useGame = () => useOutletContext<GameContext>();

export function DocksRoute() {
    const { data, now } = useGame();
    const research = data.skills.catalog.flatMap((skill) => researchState(skill, now) === 'researching' && skill.startedAt && skill.completesAt
        ? [{ name: skill.name, startedAt: skill.startedAt, completesAt: skill.completesAt }]
        : []);
    return <Docks research={research} player={data.player} fleets={data.fleets} now={now} shipCount={data.ships.length} fleetCount={data.fleets.length} maxFleets={data.maxFleets} weaponCount={data.weapons.length} ships={data.ships} />;
}

export function ShipsRoute() {
    const { data, builtShips, now, renameShip } = useGame();
    // Ships whose fleet is away on salvage, with that trip.
    const away = Object.fromEntries(data.fleets.flatMap(({ name, salvage, shipIds }) => salvage && Date.parse(salvage.completesAt) > now
        ? shipIds.map((id) => [id, { fleetName: name, salvage }])
        : []));
    const navigate = useNavigate();
    return <ShipsPage ships={builtShips} away={away} now={now} onRename={renameShip}
        onUpgrade={(shipId) => navigate('/shipyard', { state: { upgradeShipId: shipId } })} />;
}

export function FleetRoute() {
    const { data, builtShips, now, createFleet, saveFleet, deleteFleet } = useGame();
    return <FleetPage ships={builtShips} fleets={data.fleets} maxFleets={data.maxFleets} now={now}
        onCreate={createFleet} onSave={saveFleet} onDelete={deleteFleet} />;
}

export function WeaponsRoute() {
    const { builtShips, usableWeapons, equipWeapon } = useGame();
    const navigate = useNavigate();
    return <WeaponsPage ships={builtShips} weapons={usableWeapons} onEquip={equipWeapon}
        onUpgrade={(weaponId) => navigate('/foundry', { state: { upgradeWeaponId: weaponId } })} />;
}

export function ShipyardRoute() {
    const { data, builtShips, now, buildShip, upgradeShip } = useGame();
    // Sent from Ship Management: open the Upgrade tab on that ship.
    const shipId = (useLocation().state as { upgradeShipId?: number } | null)?.upgradeShipId ?? null;
    return <ShipyardPage ships={builtShips} underConstruction={data.ships.filter((ship) => !builtShips.includes(ship))} now={now}
        shipyard={data.shipyard} gold={data.player.gold} onBuild={buildShip} onUpgrade={upgradeShip} initialUpgradeShipId={shipId} />;
}

export function FoundryRoute() {
    const { data, builtShips, buyWeapon, enhanceWeapon } = useGame();
    // Sent from Weapons Management: open the Upgrade tab on that weapon.
    const weaponId = (useLocation().state as { upgradeWeaponId?: number } | null)?.upgradeWeaponId ?? null;
    return <FoundryPage foundry={data.foundry} weapons={data.weapons} ships={builtShips} gold={data.player.gold}
        onBuy={buyWeapon} onEnhance={enhanceWeapon} initialUpgradeWeaponId={weaponId} />;
}

export function QuartersRoute() {
    const { data, now, researchSkill, saveLoadout, activateLoadout } = useGame();
    return <CaptainsQuartersPage skills={data.skills} gold={data.player.gold} now={now}
        onResearch={researchSkill} onSaveLoadout={saveLoadout} onActivateLoadout={activateLoadout} />;
}

export function ExplorationRoute() {
    const { now, setGold, reload } = useGame();
    const navigate = useNavigate();
    // After a won battle, the chart reopens the sea it was fought in.
    const seaId = (useLocation().state as { seaId?: string } | null)?.seaId ?? null;
    return <ExplorationPage now={now} onGold={setGold} onSalvage={reload} onBattle={() => navigate('/battle')} initialSeaId={seaId} />;
}

export function BattleRoute() {
    const { reload } = useGame();
    const navigate = useNavigate();
    return <BattlePage onExit={(exit) => {
        reload();
        if (exit === null) navigate('/exploration');
        else if (exit.victory) navigate('/exploration', { state: { seaId: exit.seaId } });
        else navigate('/docks');
    }} />;
}

export function SettingsRoute() {
    const { data, renamePlayer } = useGame();
    return <SettingsPage playerName={data.player.name} onRename={renamePlayer} />;
}
