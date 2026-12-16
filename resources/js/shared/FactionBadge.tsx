/** A faction, as the server's faction catalog sends it. Factions are cosmetic only. */
export interface Faction {
    id: string;
    name: string;
    shortName: string;
    /** Cell in the badge sheet, read left to right, top to bottom. */
    badge: number;
    classification: 'pirate' | 'naval' | 'undead';
    motto: string;
    description: string;
    /** Whether a new player may join it. */
    selectable: boolean;
}

const badgeSheetUrl = '/assets/factions/faction-selection-icons.webp';
/** The badge sheet is 4 columns by 2 rows of square cells. */
const badgeColumns = 4;
const badgeRows = 2;

/** The faction's heraldic badge. Decorative: show the faction's name beside it. */
export function FactionBadge({ faction, className = '' }: { faction: Faction; className?: string }) {
    const column = faction.badge % badgeColumns;
    const row = Math.floor(faction.badge / badgeColumns);

    return <div className={`aspect-square shrink-0 bg-no-repeat ${className}`} aria-hidden="true" style={{
        backgroundImage: `url(${badgeSheetUrl})`,
        backgroundSize: `${badgeColumns * 100}% ${badgeRows * 100}%`,
        backgroundPosition: `${column / (badgeColumns - 1) * 100}% ${row / (badgeRows - 1) * 100}%`,
    }} />;
}
