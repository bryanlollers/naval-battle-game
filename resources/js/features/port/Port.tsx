import { Link } from 'react-router';
import type { Faction } from '../../shared/FactionBadge';
import { DayProgress } from '../../shared/DayProgress';
import { isSalvageShipBuilt, SalvagePortrait, type SalvageShip } from '../../shared/salvage';
import { isBuilt, type Ship } from '../../shared/shipData';
import type { Mastery } from '../../shared/masteryData';
import { insetPanel, Panel, ProgressBar, woodTexture } from '../../shared/ui';

export interface PortPlayer {
    id: number;
    name: string;
    faction: Faction;
    level: number;
    /** Experience earned toward the next level. */
    experience: number;
    /** Experience the next level needs, or null at the maximum level. */
    experienceToNextLevel: number | null;
    gold: number;
    currentDay: number;
    mastery: Mastery;
}

export interface PortResearch {
    name: string;
    completesOnDay: number;
}

interface PortProps {
    player: PortPlayer;
    shipCount: number;
    fleetCount: number;
    maxFleets: number;
    weaponCount: number;
    ships: Ship[];
    salvageShips: SalvageShip[];
    research: PortResearch[];
}

export function Port({ player, shipCount, fleetCount, maxFleets, weaponCount, ships, salvageShips, research }: PortProps) {
    const cards = [
        ['/ships', 'Ships', `${shipCount} owned`],
        ['/fleet', 'Fleet', `${fleetCount} of ${maxFleets} fleets`],
        ['/weapons', 'Weapons', `${weaponCount} owned`],
        ['/shipyard', 'Shipyard', 'Build and upgrade ships'],
        ['/foundry', 'Foundry', 'Buy and enhance weapons'],
        ['/quarters', 'Captain’s Quarters', 'Research skills and set battle loadouts'],
        ['/tavern', 'Tavern', 'Game modes: take on the Faction Challenge'],
    ] as const;

    const next = player.experienceToNextLevel;
    const day = player.currentDay;
    const building = ships.filter((ship) => !isBuilt(ship, day));
    const salvageBuilding = salvageShips.filter((ship) => !isSalvageShipBuilt(ship, day));

    return <Panel>
        <section className={`mb-4 grid gap-2 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="port-experience-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="port-experience-heading" className="text-lg font-bold">Level {player.level}</h2>
                <span className="text-sm text-muted">
                    {next === null ? 'Maximum level' : `${player.experience.toLocaleString()} / ${next.toLocaleString()} XP`}
                </span>
            </div>
            <ProgressBar value={next === null ? 1 : player.experience} max={next ?? 1} label="Experience toward the next level" />
        </section>
        <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="port-salvage-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="port-salvage-heading" className="text-lg font-bold">Salvage Ships</h2>
                <Link to="/exploration" className="text-sm">Open the chart</Link>
            </div>
            {salvageShips.length === 0
                ? <p className="text-sm text-muted">No salvage ships. Build one in the shipyard.</p>
                : <ul className="grid gap-3">
                    {salvageShips.map((ship) => <li key={ship.id} className="flex items-center gap-3">
                        <SalvagePortrait size={ship.size} className="w-12 shrink-0" />
                        <div className="min-w-0 flex-1">
                            {ship.dispatch
                                ? <DayProgress label={`${ship.name} · Salvage at ${ship.dispatch.regionName}`} detail={`${ship.dispatch.gold.toLocaleString()} gold`}
                                    completesOnDay={ship.dispatch.completesOnDay} currentDay={day} />
                                : !isSalvageShipBuilt(ship, day)
                                    ? <div className="text-sm"><span className="text-gold">{ship.name}</span> <span className="text-muted">· Under construction</span></div>
                                    : <div className="text-sm"><span className="text-gold">{ship.name}</span> <span className="text-muted">· In port, ready to sail</span></div>}
                        </div>
                    </li>)}
                </ul>}
        </section>
        {(building.length > 0 || salvageBuilding.length > 0) && <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="port-construction-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="port-construction-heading" className="text-lg font-bold">Ships Under Construction</h2>
                <Link to="/shipyard" className="text-sm">Open the shipyard</Link>
            </div>
            <ul className="grid gap-3">
                {building.map((ship) => <li key={`combat-${ship.id}`}>
                    <DayProgress label={ship.name} completesOnDay={ship.completesOnDay} currentDay={day} />
                </li>)}
                {salvageBuilding.map((ship) => <li key={`salvage-${ship.id}`}>
                    <DayProgress label={ship.name} completesOnDay={ship.completesOnDay} currentDay={day} />
                </li>)}
            </ul>
        </section>}
        {research.length > 0 && <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="port-research-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="port-research-heading" className="text-lg font-bold">Research in Progress</h2>
                <Link to="/quarters" className="text-sm">Open the quarters</Link>
            </div>
            <ul className="grid gap-3">
                {research.map((skill) => <li key={skill.name}>
                    <DayProgress label={skill.name} completesOnDay={skill.completesOnDay} currentDay={day} />
                </li>)}
            </ul>
        </section>}
        <section aria-labelledby="port-overview-heading">
            <h2 id="port-overview-heading" className="sr-only">Overview</h2>
            <ul className="grid gap-3 sm:grid-cols-2">
                {cards.map(([to, title, summary]) => <li key={to}>
                    <Link to={to} className={`grid gap-1 rounded-lg bg-deep p-5 no-underline hover:no-underline hover:ring-1 hover:ring-gold focus-visible:ring-1 focus-visible:ring-gold ${woodTexture} ${insetPanel}`}>
                        <strong className="text-lg text-text">{title}</strong>
                        <span className="font-body text-sm text-muted">{summary}</span>
                    </Link>
                </li>)}
            </ul>
        </section>
    </Panel>;
}
