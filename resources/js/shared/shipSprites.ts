// Frame bounds in the 2x2 facing sheets under public/assets/battle (<faction>-<type>-facings.webp).
// anchor: the hull's footprint center as a fraction of the frame; it is placed on the grid cell center.
export const shipSprites = {
    'naval-sloop': {
        width: 470, height: 528,
        se: { x: 4, y: 7, width: 227, height: 249, anchor: { x: 0.47, y: 0.74 } },
        sw: { x: 239, y: 8, width: 226, height: 248, anchor: { x: 0.53, y: 0.74 } },
        ne: { x: 6, y: 268, width: 222, height: 256, anchor: { x: 0.41, y: 0.73 } },
        nw: { x: 241, y: 268, width: 222, height: 256, anchor: { x: 0.59, y: 0.73 } },
    },
    'naval-brig': {
        width: 488, height: 524,
        se: { x: 4, y: 4, width: 235, height: 254, anchor: { x: 0.48, y: 0.73 } },
        sw: { x: 248, y: 4, width: 236, height: 254, anchor: { x: 0.52, y: 0.73 } },
        ne: { x: 6, y: 268, width: 231, height: 249, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 250, y: 268, width: 231, height: 249, anchor: { x: 0.62, y: 0.73 } },
    },
    'naval-frigate': {
        width: 522, height: 520,
        se: { x: 4, y: 7, width: 253, height: 246, anchor: { x: 0.49, y: 0.73 } },
        sw: { x: 265, y: 7, width: 253, height: 246, anchor: { x: 0.51, y: 0.73 } },
        ne: { x: 6, y: 264, width: 249, height: 251, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 267, y: 264, width: 249, height: 252, anchor: { x: 0.61, y: 0.73 } },
    },
    'naval-galleon': {
        width: 522, height: 548,
        se: { x: 4, y: 7, width: 253, height: 259, anchor: { x: 0.49, y: 0.73 } },
        sw: { x: 265, y: 7, width: 253, height: 260, anchor: { x: 0.50, y: 0.74 } },
        ne: { x: 6, y: 278, width: 248, height: 266, anchor: { x: 0.40, y: 0.72 } },
        nw: { x: 267, y: 278, width: 248, height: 265, anchor: { x: 0.60, y: 0.72 } },
    },
    'pirate-sloop': {
        width: 470, height: 526,
        se: { x: 4, y: 7, width: 227, height: 249, anchor: { x: 0.47, y: 0.74 } },
        sw: { x: 239, y: 7, width: 226, height: 249, anchor: { x: 0.53, y: 0.74 } },
        ne: { x: 7, y: 267, width: 221, height: 255, anchor: { x: 0.40, y: 0.73 } },
        nw: { x: 241, y: 267, width: 222, height: 255, anchor: { x: 0.59, y: 0.73 } },
    },
    'pirate-brig': {
        width: 488, height: 522,
        se: { x: 4, y: 4, width: 235, height: 253, anchor: { x: 0.48, y: 0.73 } },
        sw: { x: 248, y: 4, width: 236, height: 253, anchor: { x: 0.52, y: 0.73 } },
        ne: { x: 6, y: 267, width: 231, height: 248, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 250, y: 267, width: 232, height: 248, anchor: { x: 0.61, y: 0.73 } },
    },
    'pirate-frigate': {
        width: 522, height: 520,
        se: { x: 4, y: 6, width: 253, height: 247, anchor: { x: 0.49, y: 0.73 } },
        sw: { x: 265, y: 6, width: 253, height: 247, anchor: { x: 0.51, y: 0.73 } },
        ne: { x: 6, y: 264, width: 249, height: 252, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 267, y: 264, width: 249, height: 252, anchor: { x: 0.61, y: 0.73 } },
    },
    'pirate-galleon': {
        width: 522, height: 546,
        se: { x: 4, y: 7, width: 253, height: 259, anchor: { x: 0.49, y: 0.73 } },
        sw: { x: 265, y: 7, width: 252, height: 259, anchor: { x: 0.50, y: 0.74 } },
        ne: { x: 6, y: 277, width: 248, height: 265, anchor: { x: 0.40, y: 0.73 } },
        nw: { x: 267, y: 277, width: 248, height: 265, anchor: { x: 0.60, y: 0.73 } },
    },
    'ghost-sloop': {
        width: 470, height: 526,
        se: { x: 4, y: 7, width: 227, height: 248, anchor: { x: 0.47, y: 0.74 } },
        sw: { x: 239, y: 7, width: 226, height: 249, anchor: { x: 0.53, y: 0.74 } },
        ne: { x: 7, y: 267, width: 221, height: 255, anchor: { x: 0.40, y: 0.73 } },
        nw: { x: 241, y: 267, width: 222, height: 255, anchor: { x: 0.59, y: 0.73 } },
    },
    'ghost-brig': {
        width: 488, height: 522,
        se: { x: 4, y: 4, width: 235, height: 253, anchor: { x: 0.48, y: 0.73 } },
        sw: { x: 248, y: 4, width: 236, height: 253, anchor: { x: 0.52, y: 0.73 } },
        ne: { x: 6, y: 268, width: 231, height: 247, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 250, y: 267, width: 231, height: 248, anchor: { x: 0.61, y: 0.73 } },
    },
    'ghost-frigate': {
        width: 522, height: 520,
        se: { x: 4, y: 6, width: 253, height: 247, anchor: { x: 0.49, y: 0.74 } },
        sw: { x: 265, y: 6, width: 253, height: 247, anchor: { x: 0.51, y: 0.73 } },
        ne: { x: 6, y: 264, width: 249, height: 252, anchor: { x: 0.38, y: 0.73 } },
        nw: { x: 267, y: 264, width: 249, height: 252, anchor: { x: 0.61, y: 0.73 } },
    },
    'ghost-galleon': {
        width: 524, height: 546,
        se: { x: 4, y: 7, width: 254, height: 259, anchor: { x: 0.49, y: 0.73 } },
        sw: { x: 266, y: 7, width: 254, height: 259, anchor: { x: 0.50, y: 0.73 } },
        ne: { x: 7, y: 277, width: 248, height: 264, anchor: { x: 0.40, y: 0.72 } },
        nw: { x: 269, y: 277, width: 248, height: 265, anchor: { x: 0.60, y: 0.73 } },
    },
} as const;

export type ShipSpriteId = keyof typeof shipSprites;

export const shipSheetUrl = (id: ShipSpriteId) => `/assets/battle/${id}-facings.webp`;
