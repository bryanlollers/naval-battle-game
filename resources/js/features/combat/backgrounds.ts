// Battle background variants: square images in public/assets/battle/backgrounds/<id>.webp.
// To add one, save the image there and add its id to this list.
export const backgrounds = ['day', 'night', 'sunset', 'clear', 'overcast', 'fog', 'rain', 'storm', 'moonlit', 'vortex'] as const;

/** Reserved backgrounds (e.g. for bosses) are left out of the random roll for regular battles. */
const reserved: readonly BackgroundId[] = ['moonlit', 'vortex'];
const rollable = backgrounds.filter((id) => !reserved.includes(id));

export type BackgroundId = (typeof backgrounds)[number];

export const backgroundUrl = (id: BackgroundId) => `/assets/battle/backgrounds/${id}.webp`;

/** The encounter's background, unless the URL asks for another one (?background=night) for previewing. */
export function chooseBackground(encounterBackground: BackgroundId): BackgroundId {
    const requested = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('background');
    return backgrounds.find((id) => id === requested) ?? encounterBackground;
}

/**
 * A background that varies between battles but stays the same for one battle, so a resumed battle keeps its look.
 * A Dreadtide Legion fleet always sails under the moonlit sky.
 */
export function battleBackground(battleId: number, dreadtideFleet = false): BackgroundId {
    if (dreadtideFleet) return chooseBackground('moonlit');
    // Knuth's multiplicative hash spreads consecutive ids across the list.
    const hash = Math.imul(battleId, 2654435761) >>> 0;
    return chooseBackground(rollable[hash % rollable.length]);
}
