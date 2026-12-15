import { Link } from 'react-router';

export interface DockPlayer {
    name: string;
    faction: string;
    level: number;
    gold: number;
}

interface DocksProps {
    shipCount: number;
    fleetCount: number;
    weaponCount: number;
}

export function Docks({ shipCount, fleetCount, weaponCount }: DocksProps) {
    const cards = [
        ['/ships', 'Ships', `${shipCount} owned`],
        ['/fleet', 'Fleet', `${fleetCount} of 3 slots filled`],
        ['/weapons', 'Weapons', `${weaponCount} owned`],
        ['/shipyard', 'Shipyard', 'Build and upgrade ships'],
    ] as const;

    return <>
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
