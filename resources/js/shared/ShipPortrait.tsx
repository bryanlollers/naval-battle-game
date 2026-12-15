import { shipSheetUrl, shipSprites } from './shipSprites';
import type { ShipSpriteId } from './shipSprites';

export function ShipPortrait({ faction, type, className = '' }: { faction: string; type: string; className?: string }) {
    const id = `${faction}-${type}`;
    if (!(id in shipSprites)) return null;
    const sheet = shipSprites[id as ShipSpriteId];
    const frame = sheet.se;

    return <div className={`bg-no-repeat ${className}`} aria-hidden="true" style={{
        aspectRatio: `${frame.width} / ${frame.height}`,
        backgroundImage: `url(${shipSheetUrl(id as ShipSpriteId)})`,
        backgroundSize: `${sheet.width / frame.width * 100}% ${sheet.height / frame.height * 100}%`,
        backgroundPosition: `${frame.x / (sheet.width - frame.width) * 100}% ${frame.y / (sheet.height - frame.height) * 100}%`,
    }} />;
}
