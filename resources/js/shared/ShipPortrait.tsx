import { Spinner, useImageLoaded } from './imageLoading';
import { shipSprites } from './shipSprites';
import type { ShipSpriteId } from './shipSprites';

export function ShipPortrait({ faction, type, className = '' }: { faction: string; type: string; className?: string }) {
    const sheet = shipSprites[`${faction}-${type}` as ShipSpriteId] as (typeof shipSprites)[string] | undefined;
    const loaded = useImageLoaded(sheet?.portrait ?? '');
    if (!sheet) return null;
    const frame = sheet.se;

    return <div className={`grid place-items-center bg-contain bg-center bg-no-repeat ${className}`} aria-hidden="true" style={{
        aspectRatio: `${frame.width} / ${frame.height}`,
        backgroundImage: loaded ? `url(${sheet.portrait})` : undefined,
    }}>
        {!loaded && <Spinner className="size-6" />}
    </div>;
}
