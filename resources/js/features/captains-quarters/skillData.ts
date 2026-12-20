export type ResearchState = 'locked' | 'available' | 'researching' | 'learned';

/** One battle skill with the player's research progress (GET /api/game → skills.catalog). */
export interface SkillEntry {
    id: string;
    name: string;
    description: string;
    target: 'self' | 'enemy' | 'allies' | 'enemies';
    requiredTargeting: string | null;
    /** Name of the sea whose opening makes the skill eligible for research. */
    sea: string;
    researchCost: number;
    researchDays: number;
    state: ResearchState;
    completesOnDay: number | null;
}

export interface SkillLoadout {
    position: number;
    name: string;
    skillIds: string[];
}

/** The player's faction-exclusive skill: always learned and always in battle, outside the loadout presets. */
export interface FactionSkill {
    id: string;
    name: string;
    description: string;
    target: 'self' | 'enemy' | 'allies' | 'enemies';
    requiredTargeting: string | null;
    faction: string;
}

export interface Skills {
    /** Universal skills only; the faction skill is separate. */
    catalog: SkillEntry[];
    factionSkill: FactionSkill | null;
    loadouts: SkillLoadout[];
    activeLoadout: number;
    maxLoadoutSkills: number;
}
