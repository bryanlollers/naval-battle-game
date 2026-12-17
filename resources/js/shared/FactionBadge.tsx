/** A faction, as the server's faction catalog sends it. Factions are cosmetic only. */
export interface Faction {
    id: string;
    name: string;
    shortName: string;
    classification: 'pirate' | 'naval' | 'undead';
    motto: string;
    description: string;
    /** Whether a new player may join it. */
    selectable: boolean;
}

/** The faction's heraldic badge (public/assets/factions/{id}.webp, 256px). Decorative: show the faction's name beside it. */
export function FactionBadge({ faction, className = '' }: { faction: Pick<Faction, 'id'>; className?: string }) {
    return <img src={`/assets/factions/${faction.id}.webp`} alt="" aria-hidden="true" decoding="async"
        className={`aspect-square shrink-0 object-contain ${className}`} />;
}
