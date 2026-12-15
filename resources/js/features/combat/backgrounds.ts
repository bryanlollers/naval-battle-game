// Battle background variants: square images in public/battle/backgrounds/<id>.webp.
// To add one, save the image there and add its id to this list.
export const backgrounds = ['day', 'night', 'sunset'] as const;

export type BackgroundId = (typeof backgrounds)[number];

export const backgroundUrl = (id: BackgroundId) => `/battle/backgrounds/${id}.webp`;

/** The encounter's background, unless the URL asks for another one (?background=night) for previewing. */
export function chooseBackground(encounterBackground: BackgroundId): BackgroundId {
    const requested = new URLSearchParams(window.location.search).get('background');
    return backgrounds.find((id) => id === requested) ?? encounterBackground;
}
