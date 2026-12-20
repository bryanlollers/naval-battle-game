import { Spinner, useImageLoaded } from './imageLoading';

export interface SalvageDispatch {
    missionId: string;
    regionName: string;
    days: number;
    gold: number;
    completesOnDay: number;
}

export interface SalvageShip {
    id: number;
    size: string;
    name: string;
    completesOnDay: number;
    sellPrice: number;
    dispatch: SalvageDispatch | null;
}

export const salvageSizes = ['small', 'medium', 'large', 'extra-large'] as const;

export const isSalvageShipBuilt = (ship: Pick<SalvageShip, 'completesOnDay'>, currentDay: number) => currentDay >= ship.completesOnDay;

export function SalvagePortrait({ size, className = '' }: { size: string; className?: string }) {
    const url = `/assets/portraits/salvage-${size}.webp`;
    const loaded = useImageLoaded(url);

    return <div className={`grid aspect-square place-items-center bg-contain bg-center bg-no-repeat ${className}`} aria-hidden="true" style={{
        backgroundImage: loaded ? `url(${url})` : undefined,
    }}>
        {!loaded && <Spinner className="size-6" />}
    </div>;
}
