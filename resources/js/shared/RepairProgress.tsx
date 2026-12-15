import { countdown } from './countdown';
import type { Ship } from './shipData';
import { ProgressBar } from './ui';

/** Progress bar and countdown for a ship under repair after being destroyed in battle. */
export function RepairProgress({ ship, now }: { ship: Ship & { repair: NonNullable<Ship['repair']> }; now: number }) {
    const start = Date.parse(ship.repair.startedAt);
    const total = Date.parse(ship.repair.completesAt) - start;
    const percent = total > 0 ? Math.min(100, Math.max(0, ((now - start) / total) * 100)) : 100;

    return <div className="grid gap-1" role="status">
        <div className="flex justify-between gap-3 text-sm">
            <span className="text-gold">{ship.name} · Under repair</span>
            <span className="tabular-nums text-muted">{countdown(ship.repair.completesAt, now)}</span>
        </div>
        <ProgressBar value={percent} max={100} label={`${ship.name} repair progress`} />
    </div>;
}
