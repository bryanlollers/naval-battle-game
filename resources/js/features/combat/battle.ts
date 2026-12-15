import type { Rarity } from '../../shared/weaponData';
import type { ShipSpriteId } from '../../shared/shipSprites';
import type { CaptainSkill, Catalog, ShipStats, ShipType, SkillModifier, Targeting } from './catalog';
import { placement, shipDesign, upgradedStats, weaponDamage, weaponDesign } from './config';
import type { BattleConfig, Side } from './config';

// Combat follows the provisional rules in NAVAL_GAME_PLAN.md sections 8, 10 and 12.

/** Hard caps on effective attributes (plan section 12). Percentages are whole points. */
const statCaps: Partial<ShipStats> = { accuracy: 100, evasion: 50, criticalChance: 50, criticalDamage: 250, criticalResistance: 30 };
const guardReduction = 0.3;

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
    target: string;
    /** 0 on a miss. */
    damage: number;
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
    /** Seeds the enemy AI's random aim, so the previewed and fired targets agree within a turn. */
    seed: number;
}

export type Random = () => number;

export function buildUnits(catalog: Catalog, config: BattleConfig): Unit[] {
    return (['player', 'enemy'] as const).flatMap((side) => config[side].map((ship, index) => {
        const { row, column } = placement(side, index, config[side].length);
        const design = shipDesign(catalog, ship);
        const weapon = weaponDesign(catalog, ship);
        const stats = upgradedStats(catalog, ship);
        for (const [stat, cap] of Object.entries(statCaps) as [keyof ShipStats, number][]) stats[stat] = Math.min(stats[stat], cap);
        return {
            id: `${side}-${ship.key}`,
            side,
            name: ship.name,
            sprite: design.id,
            type: design.type,
            faction: design.faction,
            row,
            column,
            stats,
            weapon: {
                designId: weapon.id,
                name: weapon.name,
                rarity: weapon.rarity,
                icon: weapon.icon,
                enhancement: ship.enhancement,
                damage: weaponDamage(catalog, ship),
                accuracy: weapon.accuracy,
                targeting: weapon.targeting,
                count: weapon.count,
            },
        };
    }));
}

/** Each side's configured skills, in loadout order. */
export function buildLoadouts(catalog: Catalog, config: BattleConfig): Record<Side, CaptainSkill[]> {
    const pick = (ids: string[]) => ids.flatMap((id) => catalog.skills.filter((skill) => skill.id === id));
    return { player: pick(config.skills.player), enemy: pick(config.skills.enemy) };
}

const noLoadouts: Record<Side, CaptainSkill[]> = { player: [], enemy: [] };

export function startBattle(units: Unit[], loadouts: Record<Side, CaptainSkill[]> = noLoadouts): Battle {
    const hp = Object.fromEntries(units.map((unit) => [unit.id, unit.stats.hullPoints]));
    const enemies = units.filter((unit) => unit.side === 'enemy');
    return {
        units,
        hp,
        queue: initiative(units, hp),
        guarding: [],
        waited: [],
        effects: [],
        loadouts,
        usedSkills: { player: [], enemy: [] },
        skillThisTurn: false,
        round: 1,
        log: [enemies.length === 1 ? `${enemies[0].name} blocks the passage.` : 'An enemy fleet blocks the passage.'],
        hits: [],
        outcome: null,
        seed: Math.floor(Math.random() * 2 ** 32),
    };
}

/** Surviving ships by SPD, fastest first. Ties keep the player fleet first, then configuration order. */
function initiative(units: Unit[], hp: Record<string, number>): string[] {
    return units.filter((unit) => hp[unit.id] > 0)
        .sort((a, b) => b.stats.speed - a.stats.speed)
        .map((unit) => unit.id);
}

export const unitById = (battle: Battle, id: string | undefined) => battle.units.find((unit) => unit.id === id);
export const activeUnit = (battle: Battle) => unitById(battle, battle.queue[0]);
const opponents = (battle: Battle, unit: Unit) => battle.units.filter((other) => other.side !== unit.side && battle.hp[other.id] > 0);

/** How many targets the player picks for this unit's weapon: 0 when the weapon chooses its own targets. */
export function targetsToSelect(battle: Battle, unit: Unit): number {
    const { targeting, count } = unit.weapon;
    if (targeting === 'single-target') return 1;
    if (targeting === 'distinct-targets') return Math.min(count ?? 1, opponents(battle, unit).length);
    if (targeting === 'random-targets' && focused(battle, unit)) return 1;
    return 0;
}

/** A focused-fire buff (Focused Assault) sends every random hit of this turn's attack at one selected enemy. */
const focused = (battle: Battle, unit: Unit) => modifier(battle, unit.id, 'focused-fire') > 0;

/** Deterministic generator (mulberry32), so a turn's random choice is the same on every call. */
function seeded(seed: number): Random {
    let state = seed >>> 0;
    return () => {
        state = (state + 0x6d2b79f5) >>> 0;
        let t = Math.imul(state ^ (state >>> 15), 1 | state);
        t ^= t + Math.imul(t ^ (t >>> 7), 61 | t);
        return ((t ^ (t >>> 14)) >>> 0) / 2 ** 32;
    };
}

/** Enemy AI: aim at random surviving player ships, fixed for the current turn. Empty for weapons that choose their own targets. */
export function enemyTargets(battle: Battle): string[] {
    const unit = activeUnit(battle);
    if (!unit || unit.side !== 'enemy') return [];
    const random = seeded(battle.seed + battle.log.length);
    const pool = opponents(battle, unit);
    const picked: string[] = [];
    for (let left = targetsToSelect(battle, unit); left > 0 && pool.length > 0; left--) {
        picked.push(pool.splice(Math.floor(random() * pool.length), 1)[0].id);
    }
    return picked;
}

/** Aim at the weakest surviving opponents. Not used yet: kept for future AI behaviours. */
export function weakestTargets(battle: Battle): string[] {
    const unit = activeUnit(battle);
    if (!unit) return [];
    const count = targetsToSelect(battle, unit);
    return opponents(battle, unit).sort((a, b) => battle.hp[a.id] - battle.hp[b.id]).slice(0, count).map((target) => target.id);
}

/** Ships the active unit's weapon will hit, or [] when the targets are random. */
export function plannedTargets(battle: Battle, selected: string[]): string[] {
    const unit = activeUnit(battle);
    if (!unit) return [];
    if (unit.weapon.targeting === 'all-enemies') return opponents(battle, unit).map((target) => target.id);
    if (unit.weapon.targeting === 'random-targets' && !focused(battle, unit)) return [];
    return unit.side === 'enemy' ? enemyTargets(battle) : selected;
}

export function attack(battle: Battle, selected: string[], random: Random = Math.random): Battle {
    const attacker = activeUnit(battle);
    if (!attacker || battle.outcome) return battle;
    const next = nextTurn(battle);
    fire(next, attacker, selected, random);
    // Follow-up volley buffs (Rapid Reload) fire the weapon again with the same selected targets.
    for (const effect of next.effects.filter((entry) => entry.unit === attacker.id && entry.modifiers['follow-up-volley'])) {
        if (opponents(next, attacker).length === 0) break;
        fire(next, attacker, selected, random, { percent: effect.modifiers['follow-up-volley']!, skill: { id: effect.skillId, name: effect.name } });
    }
    tickEffects(next, attacker, true);
    return endTurn(next);
}

/** One firing of a weapon's full attack sequence. A follow-up volley buff fires another at reduced damage. */
interface Volley {
    percent: number;
    skill?: Pick<CaptainSkill, 'id' | 'name'>;
}

/** Fire the attacker's weapon into `next`, which the caller has already copied. */
function fire(next: Battle, attacker: Unit, selected: string[], random: Random, volley: Volley = { percent: 100 }): void {
    const { weapon } = attacker;
    const alive = () => opponents(next, attacker);

    let targets: (() => Unit | undefined)[];
    switch (weapon.targeting) {
        case 'single-target': {
            const target = unitById(next, selected[0]);
            targets = Array.from({ length: weapon.count ?? 1 }, () => () => target);
            break;
        }
        case 'distinct-targets':
            targets = selected.slice(0, weapon.count ?? 1).map((id) => () => unitById(next, id));
            break;
        case 'random-targets': {
            // A focused-fire buff sends every random hit at the selected enemy.
            const focus = focused(next, attacker) ? unitById(next, selected[0]) : undefined;
            targets = Array.from({ length: weapon.count ?? 1 }, () => () => {
                if (focus) return focus;
                const pool = alive();
                return pool[Math.floor(random() * pool.length)];
            });
            break;
        }
        case 'all-enemies':
            targets = alive().map((target) => () => target);
            break;
    }

    next.log.push(volley.skill
        ? `${attacker.name} fires the ${weapon.name} (${volley.skill.name}, ${volley.percent}% damage).`
        : `${attacker.name} fires the ${weapon.name}.`);
    for (const pick of targets) {
        const target = pick();
        // Hits on a ship that has already sunk are lost, and selected targets are not replaced.
        if (!target || target.side === attacker.side || next.hp[target.id] <= 0) continue;
        const hit = resolveHit(next, attacker, target, volley.percent, random);
        if (volley.skill) hit.skill = volley.skill.id;
        next.hits.push(hit);
        if (hit.missed) {
            next.log.push(`It misses ${target.name}.`);
            continue;
        }
        next.hp[target.id] = Math.max(0, next.hp[target.id] - hit.damage);
        next.log.push(`${hit.critical ? 'Critical! ' : ''}${target.name} takes ${hit.damage} damage.`);
        if (next.hp[target.id] === 0) {
            next.queue = next.queue.filter((id) => id !== target.id);
            next.log.push(`${target.name} sinks.`);
        }
    }
}

/** Copy of the battle with the active ship's turn taken off the queue. */
function nextTurn(battle: Battle): Battle {
    return { ...battle, hp: { ...battle.hp }, log: [...battle.log], queue: battle.queue.slice(1), effects: [...battle.effects], hits: [], skillThisTurn: false };
}

/** Sum of one modifier over the temporary effects on a ship. */
export function modifier(battle: Battle, unitId: string, key: SkillModifier): number {
    return battle.effects.filter((effect) => effect.unit === unitId).reduce((sum, effect) => sum + (effect.modifiers[key] ?? 0), 0);
}

/** Attack buffs (Rapid Reload, Focused Assault) ignore turns: they last until the ship's next attack uses them. */
export const untilAttack = (effect: Effect) => effect.modifiers['follow-up-volley'] !== undefined || effect.modifiers['focused-fire'] !== undefined;

/** The ship has used one turn: its temporary effects lose a turn, and those that run out expire. */
function tickEffects(next: Battle, unit: Unit, attacked = false): void {
    next.effects = next.effects.flatMap((effect) => {
        if (effect.unit !== unit.id) return [effect];
        if (untilAttack(effect)) {
            if (!attacked) return [effect];
            next.log.push(`${effect.name} is spent.`);
            return [];
        }
        if (effect.turns > 1) return [{ ...effect, turns: effect.turns - 1 }];
        next.log.push(`${effect.name} wears off ${unit.name}.`);
        return [];
    });
}

/** One hit, per the plan's candidate formulas. */
function resolveHit(battle: Battle, attacker: Unit, target: Unit, percent: number, random: Random): Hit {
    const a = attacker.stats;
    const t = target.stats;
    // Skill effects shift the effective stats, which stay within the hard caps.
    const accuracy = clamp(a.accuracy + modifier(battle, attacker.id, 'accuracy'), 0, statCaps.accuracy!);
    const evasion = clamp(t.evasion + modifier(battle, target.id, 'evasion'), 0, statCaps.evasion!);
    const hitChance = clamp(accuracy / 100 * attacker.weapon.accuracy / 100 - evasion / 100, 0.1, 0.95);
    if (random() >= hitChance) return { target: target.id, damage: 0, missed: true, critical: false };

    const critical = random() < clamp(a.criticalChance - t.criticalResistance, 0, 100) / 100;
    let damage = (a.attack + attacker.weapon.damage) * percent / 100;
    if (critical) damage *= a.criticalDamage / 100;
    const defense = t.defense * (1 - clamp(modifier(battle, attacker.id, 'armor-ignored'), 0, 100) / 100);
    damage = damage * 100 / (100 + defense);
    damage *= Math.max(0, 1 + modifier(battle, attacker.id, 'damage-dealt') / 100);
    damage *= Math.max(0, 1 + modifier(battle, target.id, 'damage-taken') / 100);
    if (battle.guarding.includes(target.id)) damage *= 1 - guardReduction;
    return { target: target.id, damage: Math.max(1, Math.round(damage)), missed: false, critical };
}

export function guard(battle: Battle): Battle {
    const unit = activeUnit(battle);
    if (!unit || battle.outcome) return battle;
    const next = nextTurn(battle);
    next.guarding = [...battle.guarding, unit.id];
    next.log.push(`${unit.name} braces for fire.`);
    tickEffects(next, unit);
    return endTurn(next);
}

/** The skill in the unit's side loadout, or undefined. */
export const loadoutSkill = (battle: Battle, unit: Unit, skillId: string) => battle.loadouts[unit.side].find((skill) => skill.id === skillId);

/** Why the active ship cannot activate this loadout skill right now, or null when it can (targets aside). */
export function skillBlocker(battle: Battle, unit: Unit, skill: CaptainSkill): string | null {
    if (battle.usedSkills[unit.side].includes(skill.id)) return `${skill.name} has been used this battle`;
    if (battle.skillThisTurn) return 'A skill has already been used this turn';
    if (skill.maxHullPercent !== null && battle.hp[unit.id] * 100 > unit.stats.hullPoints * skill.maxHullPercent) {
        return `${skill.name} needs hull HP at or below ${skill.maxHullPercent}%`;
    }
    if (skill.requiredTargeting !== null && unit.weapon.targeting !== skill.requiredTargeting) {
        return `${skill.name} needs a weapon with random targets`;
    }
    return null;
}

/** How many enemies the player picks to activate this skill for the unit. */
export function skillTargetsToSelect(battle: Battle, unit: Unit, skill: CaptainSkill): number {
    if (skill.target === 'enemy') return 1;
    return 0;
}

/**
 * Activate a skill from the active ship's side loadout on its behalf. Activation is instant: the skill is consumed for
 * the whole side, but the ship keeps its turn and can still Attack or Defend (not Wait). One skill per turn.
 * An invalid request (unknown or used skill, unmet requirement, bad targets) returns the battle unchanged.
 */
export function activateSkill(battle: Battle, skillId: string, selected: string[], random: Random = Math.random): Battle {
    const unit = activeUnit(battle);
    const skill = unit && loadoutSkill(battle, unit, skillId);
    if (!unit || !skill || battle.outcome || battle.hp[unit.id] <= 0 || skillBlocker(battle, unit, skill)) return battle;
    const targetIds = opponents(battle, unit).map((target) => target.id);
    const needed = skillTargetsToSelect(battle, unit, skill);
    if (selected.length !== needed || new Set(selected).size !== needed || !selected.every((id) => targetIds.includes(id))) return battle;

    const next: Battle = {
        ...battle, hp: { ...battle.hp }, log: [...battle.log], queue: [...battle.queue], effects: [...battle.effects], hits: [],
        usedSkills: { ...battle.usedSkills, [unit.side]: [...battle.usedSkills[unit.side], skill.id] },
        skillThisTurn: true,
    };
    next.log.push(`${unit.name} activates ${skill.name}.`);

    if (skill.healPercent > 0) {
        const max = unit.stats.hullPoints;
        const restored = Math.min(max - next.hp[unit.id], Math.round(max * skill.healPercent / 100));
        next.hp[unit.id] += restored;
        next.log.push(`${unit.name} restores ${restored} hull HP.`);
    }

    if (skill.duration > 0) {
        const recipients = skill.target === 'self' ? [unit]
            : skill.target === 'enemy' ? [unitById(battle, selected[0])!]
            : battle.units.filter((ally) => ally.side === unit.side && next.hp[ally.id] > 0);
        for (const recipient of recipients) {
            // Identical effects do not stack: reapplying refreshes the duration.
            next.effects = [
                ...next.effects.filter((effect) => !(effect.unit === recipient.id && effect.skillId === skill.id)),
                { unit: recipient.id, skillId: skill.id, name: skill.name, modifiers: skill.modifiers, turns: skill.duration },
            ];
        }
        next.log.push(`${skill.name}: ${describeModifiers(skill.modifiers)} on ${recipients.map((recipient) => recipient.name).join(', ')} for ${skill.duration} turns.`);
    }

    // Skills deal no damage, so the battle continues and the same ship stays active.
    return next;
}

/** Enemy AI: the first loadout skill it can activate this turn, with its targets, or null. */
export function enemySkill(battle: Battle): { skillId: string; targets: string[] } | null {
    const unit = activeUnit(battle);
    if (!unit || unit.side !== 'enemy' || battle.outcome) return null;
    const random = seeded(battle.seed + battle.log.length + 1);
    for (const skill of battle.loadouts.enemy) {
        if (skillBlocker(battle, unit, skill)) continue;
        const pool = opponents(battle, unit);
        const targets = skill.target === 'enemy' ? [pool[Math.floor(random() * pool.length)].id] : [];
        if (targets.length === skillTargetsToSelect(battle, unit, skill)) return { skillId: skill.id, targets };
    }
    return null;
}

const modifierLabels: Record<SkillModifier, [string, string]> = {
    'damage-dealt': ['%', 'damage dealt'],
    'damage-taken': ['%', 'damage taken'],
    accuracy: [' pts', 'accuracy'],
    evasion: [' pts', 'evasion'],
    'armor-ignored': ['%', 'armor ignored'],
    'follow-up-volley': ['%', 'follow-up volley'],
    'focused-fire': ['%', 'random hits focused'],
};

export function describeModifiers(modifiers: CaptainSkill['modifiers']): string {
    return (Object.entries(modifiers) as [SkillModifier, number][])
        .map(([key, value]) => `${value > 0 ? '+' : ''}${value}${modifierLabels[key][0]} ${modifierLabels[key][1]}`)
        .join(', ');
}

/** A ship may Wait once per round, and not after activating a skill this turn. */
export const canWait = (battle: Battle) => battle.queue.length > 1 && !battle.waited.includes(battle.queue[0]) && !battle.skillThisTurn;

export function wait(battle: Battle): Battle {
    const unit = activeUnit(battle);
    if (!unit || battle.outcome || !canWait(battle)) return battle;
    return {
        ...battle,
        queue: [...battle.queue.slice(1), unit.id],
        waited: [...battle.waited, unit.id],
        log: [...battle.log, `${unit.name} waits.`],
        hits: [],
    };
}

function endTurn(next: Battle): Battle {
    const afloat = (side: Side) => next.units.some((unit) => unit.side === side && next.hp[unit.id] > 0);
    if (!afloat('enemy')) next.outcome = 'Victory';
    else if (!afloat('player')) next.outcome = 'Defeat';

    if (next.outcome) {
        next.queue = [];
    } else if (next.queue.length === 0) {
        next.round++;
        next.queue = initiative(next.units, next.hp);
        next.guarding = [];
        next.waited = [];
    }
    return next;
}

const clamp = (value: number, min: number, max: number) => Math.min(max, Math.max(min, value));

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
