import type { Skills } from '../features/captains-quarters/skillData';
import type { PortPlayer } from '../features/port/Port';
import type { SalvageShip } from '../shared/salvage';
import type { Ship } from '../shared/shipData';
import { rarities, type Foundry } from '../shared/weaponData';

function takeFreshUnlocks(kind: string, playerId: number, ids: string[]): Set<string> {
    try {
        const key = `seen-${kind}:${playerId}`;
        const saved = localStorage.getItem(key);
        const parsed: unknown = saved === null ? [] : JSON.parse(saved);
        const seen = new Set(Array.isArray(parsed) ? parsed.filter((id): id is string => typeof id === 'string') : []);
        const fresh = ids.filter((id) => !seen.has(id));
        if (saved === null || fresh.length > 0) localStorage.setItem(key, JSON.stringify([...seen, ...fresh]));
        return new Set(saved === null ? [] : fresh);
    } catch {
        return new Set();
    }
}

const capitalize = (text: string) => text.charAt(0).toUpperCase() + text.slice(1);

export interface CompletedEvent {
    key: string;
    title: string;
    message: string;
}

type DaySnapshot = {
    player: Pick<PortPlayer, 'currentDay'>;
    ships: Pick<Ship, 'id' | 'name' | 'completesOnDay'>[];
    salvageShips: SalvageShip[];
    skills: { catalog: Pick<Skills['catalog'][number], 'id' | 'name' | 'state'>[] };
};

interface DayReportData extends DaySnapshot {
    player: Pick<PortPlayer, 'id' | 'currentDay'>;
    foundry: Pick<Foundry, 'designs'>;
}

function unionById<T extends { id: number | string }>(stored: T[], current: T[], merge = (_: T, entry: T) => entry): T[] {
    const remaining = new Map(stored.map((entry) => [entry.id, entry]));
    const merged = current.map((entry) => {
        const previous = remaining.get(entry.id);
        remaining.delete(entry.id);
        return previous ? merge(previous, entry) : entry;
    });
    return [...merged, ...remaining.values()];
}

type SnapshotSkill = DaySnapshot['skills']['catalog'][number];

const keepDispatch = (previous: SalvageShip, ship: SalvageShip): SalvageShip => ({ ...ship, dispatch: ship.dispatch ?? previous.dispatch });

const keepResearching = (previous: SnapshotSkill, skill: SnapshotSkill): SnapshotSkill =>
    previous.state === 'researching' && skill.state !== 'learned' ? { ...skill, state: 'researching' } : skill;

function mergeSameDay(stored: DaySnapshot, current: DaySnapshot): DaySnapshot {
    return {
        player: current.player,
        ships: unionById(stored.ships, current.ships),
        salvageShips: unionById(stored.salvageShips, current.salvageShips, keepDispatch),
        skills: { catalog: unionById(stored.skills.catalog, current.skills.catalog, keepResearching) },
    };
}

function takeDaySnapshot(data: DayReportData): DaySnapshot | null {
    const key = `day-snapshot:${data.player.id}`;
    try {
        const stored = localStorage.getItem(key);
        const saved: DaySnapshot | null = stored === null ? null : JSON.parse(stored);
        if (saved !== null && saved.player.currentDay > data.player.currentDay) return null;
        const current: DaySnapshot = {
            player: { currentDay: data.player.currentDay },
            ships: data.ships.map(({ id, name, completesOnDay }) => ({ id, name, completesOnDay })),
            salvageShips: data.salvageShips,
            skills: { catalog: data.skills.catalog.map(({ id, name, state }) => ({ id, name, state })) },
        };
        const snapshot = saved && saved.player.currentDay === current.player.currentDay
            ? mergeSameDay(saved, current)
            : current;
        localStorage.setItem(key, JSON.stringify(snapshot));
        return saved;
    } catch {
        return null;
    }
}

function completedActivities(before: DaySnapshot, after: DaySnapshot): CompletedEvent[] {
    const day = after.player.currentDay;
    if (day <= before.player.currentDay) return [];
    const completedSince = (completesOnDay: number) => before.player.currentDay < completesOnDay && day >= completesOnDay;
    const ownedShips = new Set(after.ships.map((ship) => ship.id));
    const ownedSalvageShips = new Set(after.salvageShips.map((ship) => ship.id));
    const learned = new Set(after.skills.catalog.filter((skill) => skill.state === 'learned').map((skill) => skill.id));
    return [
        ...before.ships.filter((ship) => ownedShips.has(ship.id) && completedSince(ship.completesOnDay))
            .map((ship) => ({ key: `build:${ship.id}`, title: 'Ship Built', message: `${ship.name} is ready to join a fleet.` })),
        ...before.salvageShips.filter((ship) => ownedSalvageShips.has(ship.id) && completedSince(ship.completesOnDay))
            .map((ship) => ({ key: `salvage-build:${ship.id}`, title: 'Ship Built', message: `${ship.name} is ready to salvage.` })),
        ...before.salvageShips.flatMap((ship) => ownedSalvageShips.has(ship.id) && ship.dispatch && completedSince(ship.dispatch.completesOnDay) ? [{
            key: `salvage:${ship.id}:${ship.dispatch.missionId}:${ship.dispatch.completesOnDay}`,
            title: 'Salvage Complete',
            message: `${ship.name} has returned from ${ship.dispatch.regionName} with ${ship.dispatch.gold.toLocaleString()} gold.`,
        }] : []),
        ...before.skills.catalog.filter((skill) => skill.state === 'researching' && learned.has(skill.id))
            .map((skill) => ({ key: `research:${skill.id}`, title: 'Research Complete', message: `${skill.name} is learned.` })),
    ];
}

function takeUnlockEvents(data: DayReportData): CompletedEvent[] {
    const events: CompletedEvent[] = [];
    const freshDesigns = takeFreshUnlocks('foundry-designs', data.player.id, data.foundry.designs.map((design) => design.designId));
    if (freshDesigns.size > 0) {
        const freshRarities = rarities.filter((rarity) => data.foundry.designs
            .some((design) => design.rarity === rarity && freshDesigns.has(design.designId))).map(capitalize);
        events.push({
            key: `weapons:${[...freshDesigns].join(',')}`,
            title: 'New Weapons Available',
            message: `${freshRarities.join(', ')} weapons are now for sale in the Foundry.`,
        });
    }
    const unlockedSkills = data.skills.catalog.filter((skill) => skill.state !== 'locked');
    const freshSkillIds = takeFreshUnlocks('research', data.player.id, unlockedSkills.map((skill) => skill.id));
    const freshSkills = unlockedSkills.filter((skill) => freshSkillIds.has(skill.id));
    if (freshSkills.length > 0) {
        const others = freshSkills.length - 1;
        events.push({
            key: `skills:${[...freshSkillIds].join(',')}`,
            title: 'New Research Unlocked',
            message: `${freshSkills[0].name}${others > 0 ? ` and ${others} more` : ''} can be researched in the Captain’s Quarters.`,
        });
    }
    return events;
}

export function takeDayReport(data: DayReportData): CompletedEvent[] {
    const before = takeDaySnapshot(data);
    const completed = before === null ? [] : completedActivities(before, data);
    return [...completed, ...takeUnlockEvents(data)];
}
