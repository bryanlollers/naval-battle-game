import type { Salvage } from './salvage';

/** A fleet as mission pickers see it (Fleet::sailingSummary): its ships, their repairs and any salvage it is away on. */
export interface SailingFleet {
    id: number;
    name: string;
    ships: {
        id: number;
        name: string;
        /** Destroyed in battle: the ship cannot sail until this time. */
        repairCompletesAt: string | null;
    }[];
    /** The salvage the fleet is away on; null while in port. */
    salvage: Salvage | null;
}

/** When the last ship of the fleet under repair is ready, or null when none is. */
export function repairedAt(fleet: SailingFleet, now: number): string | null {
    return fleet.ships.map((ship) => ship.repairCompletesAt)
        .filter((at): at is string => at !== null && Date.parse(at) > now)
        .sort().at(-1) ?? null;
}

/** A fleet that can sail on a mission: in port, with ships, none of them under repair. */
export const canSail = (fleet: SailingFleet, now: number) => fleet.salvage === null && fleet.ships.length > 0 && repairedAt(fleet, now) === null;
