import type { DockPlayer } from '../features/docks/Docks';
import { FactionBadge } from '../shared/FactionBadge';
import { FrameLayers, framedBox } from '../shared/ui';

/** Banner shown above every game page. The title follows the current page. */
export function GameBanner({ title, player }: { title: string; player?: DockPlayer }) {
    return <div className={`mb-5 ${framedBox.banner}`}>
        <FrameLayers frame="banner" className="bg-ink bg-cover bg-[center_58%]" style={{
            backgroundImage: "linear-gradient(90deg, var(--color-ink), color-mix(in srgb, var(--color-ink) 86%, transparent) 55%, color-mix(in srgb, var(--color-ink) 60%, transparent)), url('/assets/battle/backgrounds/night.webp')",
        }} />
        <div className="flex items-center gap-4">
            {player && <FactionBadge faction={player.faction} className="w-16" />}
            <div className="min-w-0">
                <h1 className="text-3xl font-bold">{title}</h1>
                {player && <p className="mt-2 wrap-anywhere text-text/90">
                    {player.name} · {player.faction.name} · Level {player.level}
                    {' · '}<span className="font-semibold text-gold">{player.gold.toLocaleString()} gold</span>
                </p>}
            </div>
        </div>
    </div>;
}
