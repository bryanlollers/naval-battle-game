import type { Rarity } from '../../shared/weaponData';
import type { ShipSpriteId } from '../../shared/shipSprites';
import type { CaptainSkill, ShipStats, ShipType, SkillModifier, Targeting } from './catalog';
import type { Side } from './config';

// The battle as the client draws it. The server's CombatEngine resolves every rule (serverBattle.ts turns its responses
// into this shape); these helpers only read it for display.

export interface Unit {
    id: string;
    side: Side;
    name: string;
    sprite: ShipSpriteId;
    type: ShipType;
    faction: string;
    row: number;
    column: number;
    stats: ShipStats;
    weapon: {
        designId: string;
        name: string;
        rarity: Rarity;
        icon: string;
        enhancement: number;
        damage: number;
        accuracy: number;
        targeting: Targeting;
        count: number | null;
    };
    /** Server battles only: the snapshotted level, and the server's level-gap penalties on this ship's attacks by target id. */
    level?: number;
    levelPenalties?: Record<string, LevelPenalty>;
    /** Server battles only: the boss's flagship. */
    flagship?: boolean;
}

/** Level-gap penalties on attacks against one target, in percentage points of hit chance and percent of damage. */
export interface LevelPenalty {
    accuracy: number;
    damage: number;
}

export const penaltyText = (penalty: LevelPenalty) => `−${penalty.accuracy}% hit, −${penalty.damage}% dmg`;

/** What a ship's level gap does to its attacks, for inspecting it; empty when it attacks every opponent at full strength. */
export function levelGapSummary(battle: Battle, unit: Unit): string {
    return Object.entries(unit.levelPenalties ?? {}).flatMap(([id, penalty]) => {
        const target = battle.units.find((other) => other.id === id);
        return target ? [`Attacking ${target.name} (Lv ${target.level}): ${penaltyText(penalty)}`] : [];
    }).join('\n');
}

/**
 * A temporary skill effect on one ship. It lasts for that ship's turns. Skills activate without ending the turn, so an
 * effect on the activating ship counts the activation turn, whose action it already benefits from.
 */
export interface Effect {
    unit: string;
    skillId: string;
    name: string;
    modifiers: CaptainSkill['modifiers'];
    turns: number;
}

export interface Hit {
    sequence: number;
    target: string;
    damage: number;
    status?: 'defend' | 'wait';
    missed: boolean;
    critical: boolean;
    /** The skill buff (follow-up volley) that fired this hit. */
    skill?: string;
}

export interface Battle {
    units: Unit[];
    hp: Record<string, number>;
    queue: string[];
    guarding: string[];
    waited: string[];
    /** Active temporary skill effects. */
    effects: Effect[];
    /** Each side's skill loadout, shared by its whole fleet. */
    loadouts: Record<Side, CaptainSkill[]>;
    /** Skill ids each side has consumed this battle. */
    usedSkills: Record<Side, string[]>;
    /** The active ship has activated a skill this turn: it cannot Wait or activate another. */
    skillThisTurn: boolean;
    round: number;
    log: string[];
    /** Hits from the latest attack, for the impact numbers. */
    hits: Hit[];
    outcome: 'Victory' | 'Defeat' | null;
}

export const unitById = (battle: Battle, id: string | undefined) => battle.units.find((unit) => unit.id === id);
export const activeUnit = (battle: Battle) => unitById(battle, battle.queue[0]);
const opponents = (battle: Battle, unit: Unit) => battle.units.filter((other) => other.side !== unit.side && battle.hp[other.id] > 0);

/** Sum of one modifier over the temporary effects on a ship. */
const modifier = (battle: Battle, unitId: string, key: SkillModifier) =>
    battle.effects.filter((effect) => effect.unit === unitId).reduce((sum, effect) => sum + (effect.modifiers[key] ?? 0), 0);

/** Attack buffs (Rapid Reload, Focused Assault) ignore turns: they last until the ship's next attack uses them. */
export const untilAttack = (effect: Effect) => effect.modifiers['follow-up-volley'] !== undefined || effect.modifiers['focused-fire'] !== undefined;

/**
 * Ships the active player ship's weapon will hit with the selected targets, or [] when its targets are random. Enemy aim
 * comes from the server's events instead.
 */
export function plannedTargets(battle: Battle, selected: string[]): string[] {
    const unit = activeUnit(battle);
    if (!unit || unit.side === 'enemy') return [];
    if (unit.weapon.targeting === 'all-enemies') return opponents(battle, unit).map((target) => target.id);
    if (unit.weapon.targeting === 'random-targets' && modifier(battle, unit.id, 'focused-fire') <= 0) return [];
    return selected;
}

// Isometric 4×3 placement grid (rows 0–1 enemy, rows 2–3 player): cell (0, 0) is centered on gridOrigin.
export const gridRows = [0, 1, 2, 3] as const;
export const gridColumns = [0, 1, 2] as const;
// Column and row steps mirror each other, so every cell is a rhombus with four equal sides.
const gridOrigin = { x: 812, y: 178 };
const columnStep = { x: 183, y: 75 };
const rowStep = { x: -183, y: 75 };

/** Grid point at fractional row and column; whole numbers give cell centers. */
export function gridPoint(row: number, column: number) {
    return {
        x: gridOrigin.x + column * columnStep.x + row * rowStep.x,
        y: gridOrigin.y + column * columnStep.y + row * rowStep.y,
    };
}
