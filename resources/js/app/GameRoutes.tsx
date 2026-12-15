import { useEffect, useState } from 'react';
import { Outlet, useLocation, useOutletContext } from 'react-router';
import { GameBanner } from './GameBanner';
import { CaptainsQuartersPage } from '../features/captains-quarters/CaptainsQuartersPage';
import type { Skills } from '../features/captains-quarters/skillData';
import { Docks } from '../features/docks/Docks';
import type { DockPlayer } from '../features/docks/Docks';
import { FleetPage } from '../features/fleet-management/FleetPage';
import { ShipsPage } from '../features/ship-management/ShipsPage';
import { FoundryPage } from '../features/foundry/FoundryPage';
import { ShipyardPage } from '../features/shipyard/ShipyardPage';
import { WeaponsPage } from '../features/weapon-management/WeaponsPage';
import type { Foundry, Weapon } from '../shared/weaponData';
import { errorMessage, request } from '../shared/request';
import { isBuilt } from '../shared/shipData';
import type { Ship, Shipyard } from '../shared/shipData';
import { Button, ErrorText, Panel } from '../shared/ui';

interface GameData {
    player: DockPlayer;
    ships: Ship[];
    weapons: Weapon[];
    fleet: number[];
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
};

interface GameContext {
    data: GameData;
    /** Ships that have finished construction, and the weapons not held by an unfinished ship. */
    builtShips: Ship[];
    usableWeapons: Weapon[];
    now: number;
    renameShip: (id: number, name: string) => void;
    equipWeapon: (shipId: number, weaponId: number) => Promise<void>;
    buildShip: (type: string) => Promise<void>;
    upgradeShip: (shipId: number, part: string) => Promise<void>;
    buyWeapon: (designId: string, rarity: string) => Promise<void>;
    enhanceWeapon: (weaponId: number) => Promise<void>;
    saveFleet: (fleet: number[]) => void;
    researchSkill: (skillId: string) => Promise<void>;
    saveLoadout: (position: number, name: string, skillIds: string[]) => Promise<void>;
    activateLoadout: (position: number) => Promise<void>;
}

/** Layout route for the signed-in game pages: loads the player's data once and shares it with every page. */
export function GameLayout() {
    const [data, setData] = useState<GameData | null>(null);
    const [error, setError] = useState('');
    const [attempt, setAttempt] = useState(0);
    const [now, setNow] = useState(Date.now);
    const title = pageTitles[useLocation().pathname] ?? 'Naval Battle';

    // Tick so ships leave construction and countdowns update without a reload.
    useEffect(() => {
        const timer = setInterval(() => setNow(Date.now()), 1000);
        return () => clearInterval(timer);
    }, []);

    useEffect(() => {
        const controller = new AbortController();
        request<GameData>('/api/game', { signal: controller.signal })
            .then((result) => {
                if (!controller.signal.aborted) setData(result);
            })
            .catch((failure: unknown) => {
                if (!controller.signal.aborted) setError(errorMessage(failure));
            });
        return () => controller.abort();
    }, [attempt]);

    if (error || !data) {
        return <>
            <GameBanner title={title} />
            {error ? <Panel className="grid justify-items-start gap-4">
                <ErrorText>{error}</ErrorText>
                <Button onClick={() => { setError(''); setAttempt(attempt + 1); }}>Try Again</Button>
            </Panel> : <p className="text-muted" role="status">Loading your docks…</p>}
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
        async equipWeapon(shipId, weaponId) {
            setData(await request<GameData>(`/api/ships/${shipId}/weapon`, { method: 'PUT', data: { weaponId } }));
        },
        async buildShip(type) {
            setData(await request<GameData>('/api/ships', { method: 'POST', data: { type } }));
        },
        async upgradeShip(shipId, part) {
            setData(await request<GameData>(`/api/ships/${shipId}/upgrades`, { method: 'POST', data: { part } }));
        },
        async buyWeapon(designId, rarity) {
            setData(await request<GameData>('/api/weapons', { method: 'POST', data: { designId, rarity } }));
        },
        async enhanceWeapon(weaponId) {
            setData(await request<GameData>(`/api/weapons/${weaponId}/enhancements`, { method: 'POST' }));
        },
        saveFleet(fleet) {
            setData((current) => current && ({ ...current, fleet }));
        },
        async researchSkill(skillId) {
            setData(await request<GameData>('/api/skills/research', { method: 'POST', data: { skillId } }));
        },
        async saveLoadout(position, name, skillIds) {
            setData(await request<GameData>(`/api/skill-loadouts/${position}`, { method: 'PUT', data: { name, skillIds } }));
        },
        async activateLoadout(position) {
            setData(await request<GameData>('/api/skill-loadouts/active', { method: 'PUT', data: { position } }));
        },
    };

    return <>
        <GameBanner title={title} player={data.player} />
        <Outlet context={context} />
    </>;
}

const useGame = () => useOutletContext<GameContext>();

export function DocksRoute() {
    const { data } = useGame();
    return <Docks player={data.player} shipCount={data.ships.length} fleetCount={data.fleet.length} weaponCount={data.weapons.length} />;
}

export function ShipsRoute() {
    const { builtShips, renameShip } = useGame();
    return <ShipsPage ships={builtShips} onRename={renameShip} />;
}

export function FleetRoute() {
    const { data, builtShips, saveFleet } = useGame();
    return <FleetPage ships={builtShips} fleet={data.fleet} onSave={saveFleet} />;
}

export function WeaponsRoute() {
    const { builtShips, usableWeapons, equipWeapon } = useGame();
    return <WeaponsPage ships={builtShips} weapons={usableWeapons} onEquip={equipWeapon} />;
}

export function ShipyardRoute() {
    const { data, builtShips, now, buildShip, upgradeShip } = useGame();
    return <ShipyardPage ships={builtShips} underConstruction={data.ships.filter((ship) => !builtShips.includes(ship))} now={now}
        shipyard={data.shipyard} gold={data.player.gold} onBuild={buildShip} onUpgrade={upgradeShip} />;
}

export function FoundryRoute() {
    const { data, builtShips, buyWeapon, enhanceWeapon } = useGame();
    return <FoundryPage foundry={data.foundry} weapons={data.weapons} ships={builtShips} gold={data.player.gold}
        onBuy={buyWeapon} onEnhance={enhanceWeapon} />;
}

export function QuartersRoute() {
    const { data, now, researchSkill, saveLoadout, activateLoadout } = useGame();
    return <CaptainsQuartersPage skills={data.skills} gold={data.player.gold} now={now}
        onResearch={researchSkill} onSaveLoadout={saveLoadout} onActivateLoadout={activateLoadout} />;
}
