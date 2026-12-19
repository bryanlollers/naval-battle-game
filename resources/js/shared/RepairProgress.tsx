import { countdown } from './countdown';
import type { Ship } from './shipData';
import { ProgressBar } from './ui';
import { Tooltip } from './Tooltip';

/**
 * Progress bar and countdown for a ship under repair after being destroyed in battle.
 * label replaces "{name} · Under repair", e.g. with just the name under a heading that already says so.
 */
export function RepairProgress({ ship, now, label }: { ship: Ship & { repair: NonNullable<Ship['repair']> }; now: number; label?: string }) {
    const start = Date.parse(ship.repair.startedAt);
    const total = Date.parse(ship.repair.completesAt) - start;
    const percent = total > 0 ? Math.min(100, Math.max(0, ((now - start) / total) * 100)) : 100;

    return <div className="grid gap-1" role="status">
        <div className="flex justify-between gap-3 text-sm">
            <Tooltip label={label ?? ship.name} overflowOnly className="flex min-w-0"><span className="min-w-0 truncate text-gold">{label ?? `${ship.name} · Under repair`}</span></Tooltip>
            <span className="tabular-nums text-muted">{countdown(ship.repair.completesAt, now)}</span>
        </div>
        <ProgressBar value={percent} max={100} label={`${ship.name} repair progress`} />
    </div>;
}
