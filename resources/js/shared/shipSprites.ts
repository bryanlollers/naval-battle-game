// Ship sprites under public/assets/battle. Every ship is drawn facing SE.
// Faction sheets (<sheet>-se.webp) hold sloop, brig, frigate and galleon in one row of 1024px cells, with identical
// geometry across factions.
// Boss sheets (boss-<boss id>-se.webp) use the same layout, but their pennants and bow spikes reach further, so they
// have wider frames; scaleHeight keeps their ships drawn at the faction ships' size.
// anchor: the hull's footprint center as a fraction of the frame; it is placed on the grid cell center.

interface Frame {
    x: number; y: number; width: number; height: number; anchor: { x: number; y: number };
    /** The frame height that is drawn at the ship type's sprite height; defaults to height. */
    scaleHeight?: number;
}
interface ShipSheet {
    url: string; width: number; height: number; se: Frame;
    /** This ship's frame alone, scaled down for menus (public/assets/portraits, cropped from the sheet). */
    portrait: string;
}

const factionFrames: Record<string, Frame> = {
    sloop: { x: 217, y: 167, width: 638, height: 738, anchor: { x: 0.443, y: 0.788 } },
    brig: { x: 1168, y: 73, width: 791, height: 877, anchor: { x: 0.45, y: 0.788 } },
    frigate: { x: 2160, y: 64, width: 850, height: 890, anchor: { x: 0.469, y: 0.788 } },
    galleon: { x: 3120, y: 26, width: 935, height: 949, anchor: { x: 0.472, y: 0.788 } },
};

const bossFrames: Record<string, Frame> = {
    sloop: { x: 173, y: 133, width: 685, height: 793, anchor: { x: 0.468, y: 0.785 }, scaleHeight: 738 },
    brig: { x: 1110, y: 3, width: 852, height: 1020, anchor: { x: 0.481, y: 0.73 }, scaleHeight: 877 },
    frigate: { x: 2114, y: 31, width: 900, height: 935, anchor: { x: 0.491, y: 0.786 }, scaleHeight: 890 },
    galleon: { x: 3097, y: 1, width: 962, height: 1022, anchor: { x: 0.482, y: 0.753 }, scaleHeight: 949 },
};

/** Boss ids with their own sheet; the whole boss fleet, escorts included, sails it. */
const bossSheets = ['black-lantern', 'windreaver', 'iron-tyrant', 'stormbreaker', 'dread-sovereign'];

/** Faction id to its sheet name. */
const factionSheets: Record<string, string> = {
    'crimson-corsairs': 'pirate-crimson',
    'blackwake-brotherhood': 'pirate-black',
    'violet-covenant': 'pirate-violet',
    'sapphire-marauders': 'pirate-sapphire',
    'emerald-reavers': 'pirate-emerald',
    'royal-lion-armada': 'naval-royal',
    'dreadtide-legion': 'dreadtide-legion',
};

export const shipSprites: Record<string, ShipSheet> = {
    ...Object.fromEntries(Object.entries(factionSheets).flatMap(([faction, sheet]) => Object.entries(factionFrames).map(([type, se]) =>
        [`${faction}-${type}`, { url: `/assets/battle/${sheet}-se.webp`, width: 4096, height: 1024, se, portrait: `/assets/portraits/${sheet}-${type}.webp` }]))),
    ...Object.fromEntries(bossSheets.flatMap((boss) => Object.entries(bossFrames).map(([type, se]) =>
        [`boss-${boss}-${type}`, { url: `/assets/battle/boss-${boss}-se.webp`, width: 4096, height: 1024, se, portrait: `/assets/portraits/boss-${boss}-${type}.webp` }]))),
};

/** A ship sprite id: `<faction>-<type>`, or `boss-<boss id>-<type>`. */
export type ShipSpriteId = string;

export const shipSheetUrl = (id: ShipSpriteId) => shipSprites[id]?.url ?? '';
