import { useCallback, useState } from 'react';
import { Link } from 'react-router';
import { insetPanel, Panel, woodTexture } from '../../shared/ui';

interface GameMode {
    to: string;
    title: string;
    tagline: string;
    summary: string;
    background?: string;
    /** Emblems shown along the card, as served under public/. */
    emblems: string[];
}

const factionIds = ['crimson-corsairs', 'royal-lion-armada', 'sapphire-marauders', 'emerald-reavers', 'violet-covenant', 'blackwake-brotherhood', 'dreadtide-legion'];

/** The game modes the Tavern offers. New modes are added here as they are built. */
const modes: GameMode[] = [
    {
        to: '/challenges',
        title: 'Faction Challenge',
        tagline: 'Seven factions · Nine captains and a boss each',
        summary: 'Word travels fast across the tavern tables: every faction’s finest captains await a challenger. Best them one by one, earn your name in each harbor, and the flagship of their fleet will finally sail out to meet you.',
        background: '/assets/faction-challenge.webp',
        emblems: factionIds.map((id) => `/assets/factions/${id}.webp`),
    },
    {
        to: '/expedition',
        title: 'The Endless Voyage',
        tagline: 'Branching seas · Temporary fleet · One life',
        summary: 'Build a small fleet of your own and set sail into uncharted waters. Choose your course, earn upgrades with every level, gather crew and cannon as you go, and nurse every plank of hull to the end, for a sunken ship stays lost. Your harbor fleet waits safely at home.',
        background: '/assets/endless-voyage.webp',
        emblems: [],
    },
];

/** The Tavern: a hub for the game modes beyond exploration. */
export function TavernPage() {
    const [settled, setSettled] = useState(() => new Set<string>());
    const settle = useCallback((src: string) => setSettled((current) => current.has(src) ? current : new Set(current).add(src)), []);
    const ready = modes.every((mode) => mode.emblems.every((src) => settled.has(src)) && (!mode.background || settled.has(mode.background)));

    return <Panel className="grid gap-4" loading={ready ? null : 'Loading the tavern…'}>
        <p className="text-muted">Captains gather here to trade rumors and find a fight. Pick your table and hear what the sea has in store.</p>
        <section aria-labelledby="tavern-modes-heading">
            <h2 id="tavern-modes-heading" className="sr-only">Game Modes</h2>
            <ul className="grid auto-rows-fr gap-4">
                {modes.map((mode) => <li key={mode.to} className="grid">
                    <ModeCard mode={mode} onEmblem={settle} />
                </li>)}
            </ul>
        </section>
    </Panel>;
}

function ModeCard({ mode, onEmblem }: { mode: GameMode; onEmblem: (src: string) => void }) {
    const { background } = mode;

    return <Link to={mode.to}
        className={`relative grid overflow-hidden rounded-xl bg-deep p-6 no-underline hover:no-underline hover:ring-2 hover:ring-gold focus-visible:ring-2 focus-visible:ring-gold sm:p-8 ${background ? 'min-h-56' : woodTexture} ${insetPanel}`}>
        {background && <>
            <img src={background} alt="" ref={(image) => { if (image?.complete) onEmblem(background); }}
                onLoad={() => onEmblem(background)} onError={() => onEmblem(background)}
                className="pointer-events-none absolute inset-0 size-full object-cover object-right" />
            <span aria-hidden="true" className="pointer-events-none absolute inset-0 bg-linear-to-r from-deep/95 via-deep/75 to-deep/40 sm:to-deep/10" />
        </>}
        {/* A warm glow from the left, like lantern light. */}
        <span aria-hidden="true" className="pointer-events-none absolute inset-0 bg-[radial-gradient(ellipse_at_left,var(--color-gold)_0%,transparent_60%)] opacity-10" />
        <div className="relative grid gap-2">
            <span className="text-xs font-semibold tracking-widest text-gold/80 uppercase">{mode.tagline}</span>
            <strong className="font-display text-2xl text-gold sm:text-3xl">{mode.title}</strong>
            <span className="max-w-prose font-body text-sm text-muted sm:text-base">{mode.summary}</span>
            <ul className="mt-2 flex flex-wrap gap-2" aria-hidden="true">
                {mode.emblems.map((src) => <li key={src}>
                    <img src={src} alt="" ref={(image) => { if (image?.complete) onEmblem(src); }}
                        onLoad={() => onEmblem(src)} onError={() => onEmblem(src)}
                        className="size-10 rounded-full bg-ink/60 object-contain p-1 ring-1 ring-gold/30 sm:size-12" />
                </li>)}
            </ul>
        </div>
    </Link>;
}
