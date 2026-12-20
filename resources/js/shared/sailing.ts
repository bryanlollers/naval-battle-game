/** A fleet as mission pickers see it (Fleet::sailingSummary). */
export interface SailingFleet {
    id: number;
    name: string;
    ships: { id: number; name: string }[];
}

export const canSail = (fleet: SailingFleet) => fleet.ships.length > 0;
