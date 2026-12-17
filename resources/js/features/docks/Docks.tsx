import { Link } from 'react-router';
import { countdown } from '../../shared/countdown';
import type { Faction } from '../../shared/FactionBadge';
import { RepairProgress } from '../../shared/RepairProgress';
import { SalvageProgress, type Salvage } from '../../shared/salvage';
import { isBuilt, isUnderRepair, type Ship, type ShipyardDesign } from '../../shared/shipData';
import { insetPanel, Panel, ProgressBar, woodTexture } from '../../shared/ui';

export interface DockPlayer {
    name: string;
    faction: Faction;
    level: number;
    /** Experience earned toward the next level. */
    experience: number;
    /** Experience the next level needs, or null at the maximum level. */
    experienceToNextLevel: number | null;
    gold: number;
}

/** A fleet, as far as the docks need it. */
interface DockFleet {
    id: number;
    name: string;
    salvage: Salvage | null;
}

/** A skill under research in the Captain's Quarters. */
export interface DockResearch {
    name: string;
    /** ISO timestamps. */
    startedAt: string;
    completesAt: string;
}

interface DocksProps {
    player: DockPlayer;
    fleets: DockFleet[];
    now: number;
    shipCount: number;
    fleetCount: number;
    maxFleets: number;
    weaponCount: number;
    /** The player's ships: those under construction are listed with a countdown, those under repair get a progress bar. */
    ships: Ship[];
    /** Skills under research. */
    research: DockResearch[];
    /** Build time of each shipyard design, to place a ship under construction on its progress bar. */
    buildHours: Pick<ShipyardDesign, 'type' | 'faction' | 'buildHours'>[];
}

export function Docks({ player, fleets, now, shipCount, fleetCount, maxFleets, weaponCount, ships, research, buildHours }: DocksProps) {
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
    const atSea = fleets.filter((fleet) => fleet.salvage !== null);
    const repairing = ships.filter((ship) => isUnderRepair(ship, now));
    const building = ships.filter((ship) => !isBuilt(ship, now));

    return <Panel>
        <section className={`mb-4 grid gap-2 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="docks-experience-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="docks-experience-heading" className="text-lg font-bold">Level {player.level}</h2>
                <span className="text-sm text-muted">
                    {next === null ? 'Maximum level' : `${player.experience.toLocaleString()} / ${next.toLocaleString()} XP`}
                </span>
            </div>
            <ProgressBar value={next === null ? 1 : player.experience} max={next ?? 1} label="Experience toward the next level" />
        </section>
        <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="docks-missions-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="docks-missions-heading" className="text-lg font-bold">Fleets at Sea</h2>
                <Link to="/exploration" className="text-sm">Open the chart</Link>
            </div>
            {atSea.length === 0
                ? <p className="text-sm text-muted">No fleets at sea. Send one out from Exploration.</p>
                : <ul className="grid gap-3">
                    {atSea.map((fleet) => fleet.salvage && <li key={fleet.id}>
                        <SalvageProgress fleetName={fleet.name} salvage={fleet.salvage} now={now}
                            label={`${fleet.name} · Salvage at ${fleet.salvage.regionName}`} />
                    </li>)}
                </ul>}
        </section>
        {building.length > 0 && <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="docks-construction-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="docks-construction-heading" className="text-lg font-bold">Ships Under Construction</h2>
                <Link to="/shipyard" className="text-sm">Open the shipyard</Link>
            </div>
            <ul className="grid gap-3">
                {building.map((ship) => {
                    const end = Date.parse(ship.completesAt);
                    // Ships carry no start time: it is the finish time less the design's build time.
                    const total = (buildHours.find((design) => design.type === ship.type && design.faction === ship.faction)
                        ?? buildHours.find((design) => design.type === ship.type))?.buildHours ?? 0;
                    const start = end - total * 3_600_000;
                    return <li key={ship.id} className="grid gap-1" role="status">
                        <div className="flex justify-between gap-3 text-sm">
                            <span className="text-gold">{ship.name}</span>
                            <span className="tabular-nums text-muted">{countdown(ship.completesAt, now)}</span>
                        </div>
                        <ProgressBar value={Math.min(now, end) - start} max={Math.max(1, end - start)} label={`${ship.name} construction progress`} />
                    </li>;
                })}
            </ul>
        </section>}
        {repairing.length > 0 && <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="docks-repairs-heading">
            <h2 id="docks-repairs-heading" className="text-lg font-bold">Ships Under Repair</h2>
            <p className="text-sm text-muted">Ships sunk in battle cannot sail into battle or on salvage until their repairs finish.</p>
            <ul className="grid gap-3">
                {repairing.map((ship) => ship.repair && <li key={ship.id}><RepairProgress ship={{ ...ship, repair: ship.repair }} now={now} label={ship.name} /></li>)}
            </ul>
        </section>}
        {research.length > 0 && <section className={`mb-4 grid gap-3 rounded-lg bg-deep p-5 ${woodTexture} ${insetPanel}`} aria-labelledby="docks-research-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="docks-research-heading" className="text-lg font-bold">Research in Progress</h2>
                <Link to="/quarters" className="text-sm">Open the quarters</Link>
            </div>
            <ul className="grid gap-3">
                {research.map((skill) => {
                    const start = Date.parse(skill.startedAt);
                    const end = Date.parse(skill.completesAt);
                    return <li key={skill.name} className="grid gap-1" role="status">
                        <div className="flex justify-between gap-3 text-sm">
                            <span className="text-gold">{skill.name}</span>
                            <span className="tabular-nums text-muted">{countdown(skill.completesAt, now)}</span>
                        </div>
                        <ProgressBar value={Math.min(now, end) - start} max={Math.max(1, end - start)} label={`${skill.name} research progress`} />
                    </li>;
                })}
            </ul>
        </section>}
        <section aria-labelledby="docks-overview-heading">
            <h2 id="docks-overview-heading" className="sr-only">Overview</h2>
            <ul className="grid gap-3 sm:grid-cols-2">
                {cards.map(([to, title, summary]) => <li key={to}>
                    <Link to={to} className={`grid gap-1 rounded-lg bg-deep p-5 no-underline hover:no-underline hover:ring-1 hover:ring-gold focus-visible:ring-1 focus-visible:ring-gold ${woodTexture} ${insetPanel}`}>
                        <strong className="text-lg text-text">{title}</strong>
                        <span className="text-sm text-muted">{summary}</span>
                    </Link>
                </li>)}
            </ul>
        </section>
    </Panel>;
}
