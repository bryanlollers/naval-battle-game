import { Link } from 'react-router';

export interface DockPlayer {
    name: string;
    faction: string;
    level: number;
    /** Experience earned toward the next level. */
    experience: number;
    /** Experience the next level needs, or null at the maximum level. */
    experienceToNextLevel: number | null;
    gold: number;
}

interface DocksProps {
    player: DockPlayer;
    shipCount: number;
    fleetCount: number;
    weaponCount: number;
}

export function Docks({ player, shipCount, fleetCount, weaponCount }: DocksProps) {
    const cards = [
        ['/ships', 'Ships', `${shipCount} owned`],
        ['/fleet', 'Fleet', `${fleetCount} of 3 slots filled`],
        ['/weapons', 'Weapons', `${weaponCount} owned`],
        ['/shipyard', 'Shipyard', 'Build and upgrade ships'],
        ['/quarters', 'Captain’s Quarters', 'Research skills and set battle loadouts'],
    ] as const;

    const next = player.experienceToNextLevel;

    return <>
        <section className="mb-4 grid gap-2 rounded-lg border border-line bg-surface p-5" aria-labelledby="docks-experience-heading">
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="docks-experience-heading" className="text-lg font-bold">Level {player.level}</h2>
                <span className="text-sm text-muted">
                    {next === null ? 'Maximum level' : `${player.experience.toLocaleString()} / ${next.toLocaleString()} XP`}
                </span>
            </div>
            <meter min={0} max={next ?? 1} value={next === null ? 1 : player.experience} aria-label="Experience toward the next level"
                className="m-0 block h-3 w-full appearance-none [&::-webkit-meter-bar]:rounded-full [&::-webkit-meter-bar]:border-0 [&::-webkit-meter-bar]:bg-abyss
                    [&::-webkit-meter-optimum-value]:rounded-full [&::-webkit-meter-optimum-value]:bg-gold [&::-moz-meter-bar]:rounded-full [&::-moz-meter-bar]:bg-gold" />
        </section>
        <section aria-labelledby="docks-overview-heading">
            <h2 id="docks-overview-heading" className="sr-only">Overview</h2>
            <ul className="grid gap-3 sm:grid-cols-2">
                {cards.map(([to, title, summary]) => <li key={to}>
                    <Link to={to} className="grid gap-1 rounded-lg border border-line bg-surface p-5 no-underline hover:border-gold hover:no-underline">
                        <strong className="text-lg text-text">{title}</strong>
                        <span className="text-sm text-muted">{summary}</span>
                    </Link>
                </li>)}
            </ul>
        </section>
    </>;
}
