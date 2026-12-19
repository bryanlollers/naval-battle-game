import { countdown } from './countdown';
import { ProgressBar } from './ui';
import { Tooltip } from './Tooltip';

/** A fleet's salvage trip, as the server sends it. */
export interface Salvage {
    missionId: string;
    /** Name of the region being salvaged. */
    regionName: string;
    hours: number;
    gold: number;
    startedAt: string;
    completesAt: string;
}

/** Progress bar and countdown for a fleet away on salvage. */
export function SalvageProgress({ fleetName, salvage, now, label }: { fleetName: string; salvage: Salvage; now: number; label?: string }) {
    const start = Date.parse(salvage.startedAt);
    const total = Date.parse(salvage.completesAt) - start;
    const percent = Math.min(100, Math.max(0, ((now - start) / total) * 100));

    return <div className="grid gap-1" role="status">
        <div className="flex justify-between gap-3 text-sm">
            <span className="flex min-w-0 text-gold"><Tooltip label={label ?? fleetName} overflowOnly className="flex min-w-0"><span className="truncate">{label ?? fleetName}</span></Tooltip><span className="shrink-0 whitespace-pre"> · {salvage.gold.toLocaleString()} gold</span></span>
            <span className="tabular-nums text-muted">{countdown(salvage.completesAt, now)}</span>
        </div>
        <ProgressBar value={percent} max={100} label={`${fleetName} salvage progress`} />
    </div>;
}
