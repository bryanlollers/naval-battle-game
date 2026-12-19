import { countdown } from './countdown';
import type { Ship } from './shipData';
import { ProgressBar } from './ui';
import { Tooltip } from './Tooltip';

export function ConstructionProgress({ ship, buildHours, now, label }: { ship: Ship; buildHours: number; now: number; label?: string }) {
    const end = Date.parse(ship.completesAt);
    const start = end - buildHours * 3_600_000;

    return <div className="grid gap-1" role="status">
        <div className="flex justify-between gap-3 text-sm">
            <Tooltip label={label ?? ship.name} overflowOnly className="flex min-w-0"><span className="min-w-0 truncate text-gold">{label ?? `${ship.name} · Under construction`}</span></Tooltip>
            <span className="tabular-nums text-muted">{countdown(ship.completesAt, now)}</span>
        </div>
        <ProgressBar value={Math.min(now, end) - start} max={Math.max(1, end - start)} label={`${ship.name} construction progress`} />
    </div>;
}

export function buildHoursOf(ship: Pick<Ship, 'type' | 'faction'>, designs: { type: string; faction: string; buildHours: number }[]): number {
    return (designs.find((design) => design.type === ship.type && design.faction === ship.faction)
        ?? designs.find((design) => design.type === ship.type))?.buildHours ?? 0;
}
