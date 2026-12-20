import type { PortPlayer } from '../features/port/Port';
import { dateLabel } from '../shared/DayProgress';
import { FactionBadge } from '../shared/FactionBadge';
import { FrameLayers, framedBox } from '../shared/ui';

/** Banner shown above every game page. The title follows the current page. */
export function GameBanner({ title, player }: { title: string; player?: PortPlayer }) {
    return <div className={`mb-5 ${framedBox.banner}`}>
        <FrameLayers frame="banner" className="bg-ink bg-cover bg-[center_58%]" style={{
            backgroundImage: "linear-gradient(90deg, var(--color-ink), color-mix(in srgb, var(--color-ink) 86%, transparent) 55%, color-mix(in srgb, var(--color-ink) 60%, transparent)), url('/assets/battle/backgrounds/night.webp')",
        }} />
        <div className="flex items-center gap-4">
            {player && <FactionBadge faction={player.faction} className="w-24" />}
            <div className="min-w-0">
                <h1 className="text-3xl font-bold">{title}</h1>
                {player && <p className="mt-2 wrap-anywhere font-display text-text/90">
                    {player.name} · {player.faction.name} · Level {player.level}
                    {' · '}<span className="font-semibold text-gold">{player.gold.toLocaleString()} gold</span>
                </p>}
                {player && <p className="mt-1 font-display font-semibold text-text/90">{dateLabel(player.currentDay)}</p>}
            </div>
        </div>
    </div>;
}
