import { Spinner, useImageLoaded } from './imageLoading';
import { shipSheetUrl, shipSprites } from './shipSprites';
import type { ShipSpriteId } from './shipSprites';

export function ShipPortrait({ faction, type, className = '' }: { faction: string; type: string; className?: string }) {
    const id = `${faction}-${type}`;
    const known = id in shipSprites;
    const url = known ? shipSheetUrl(id as ShipSpriteId) : '';
    const loaded = useImageLoaded(url);
    if (!known) return null;
    const sheet = shipSprites[id as ShipSpriteId];
    const frame = sheet.se;

    return <div className={`grid place-items-center bg-no-repeat ${className}`} aria-hidden="true" style={{
        aspectRatio: `${frame.width} / ${frame.height}`,
        backgroundImage: loaded ? `url(${url})` : undefined,
        backgroundSize: `${sheet.width / frame.width * 100}% ${sheet.height / frame.height * 100}%`,
        backgroundPosition: `${frame.x / (sheet.width - frame.width) * 100}% ${frame.y / (sheet.height - frame.height) * 100}%`,
    }}>
        {!loaded && <Spinner className="size-6" />}
    </div>;
}
