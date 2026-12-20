import { Tooltip } from './Tooltip';

export const daysLeft = (completesOnDay: number, currentDay: number) => Math.max(0, completesOnDay - currentDay);

export const DAYS_PER_MONTH = 30;
export const MONTHS_PER_YEAR = 12;

export function calendarDate(day: number) {
    const elapsed = Math.max(0, day - 1);
    return {
        year: Math.floor(elapsed / (DAYS_PER_MONTH * MONTHS_PER_YEAR)) + 1,
        month: Math.floor(elapsed / DAYS_PER_MONTH) % MONTHS_PER_YEAR + 1,
        day: elapsed % DAYS_PER_MONTH + 1,
    };
}

export function dateLabel(day: number) {
    const date = calendarDate(day);
    return `Year ${date.year}, Month ${date.month}, Day ${date.day}`;
}

export const daysLabel = (days: number) => `${days} ${days === 1 ? 'day' : 'days'}`;

export function DayProgress({ label, completesOnDay, currentDay, detail }: { label: string; completesOnDay: number; currentDay: number; detail?: string }) {
    const remaining = daysLeft(completesOnDay, currentDay);

    return <div className="flex justify-between gap-3 text-sm" role="status">
        <span className="flex min-w-0 text-gold">
            <Tooltip label={label} overflowOnly className="flex min-w-0"><span className="truncate">{label}</span></Tooltip>
            {detail && <span className="shrink-0 whitespace-pre"> · {detail}</span>}
        </span>
        <span className="shrink-0 tabular-nums text-muted">{remaining === 0 ? 'Done' : `${daysLabel(remaining)} left`}</span>
    </div>;
}
