import type { ShipSpriteId } from '../../shared/shipSprites';
import { weaponLabel, type Rarity } from '../../shared/weaponData';
import type { Battle, Effect, Hit, LevelModifier, Unit } from './battle';
import type { BackgroundId } from './backgrounds';
import type { CaptainSkill, Catalog, ShipStats, ShipType, SkillModifier, Targeting } from './catalog';
import { placement } from './config';
import type { Side } from './config';

/** A snapshotted ship of a server battle (BattleController::combatant). */
export interface ServerCombatant {
    id: string;
    side: Side;
    position: number;
    name: string;
    designId: string;
    /** Its sprite when it differs from its design's: a boss fleet's own sheet. */
    sprite: ShipSpriteId | null;
    shipType: ShipType;
    level: number;
    stats: ShipStats;
    weapon: {
        designId: string;
        name: string;
        rarity: Rarity;
        enhancement: number;
        damage: number;
        accuracy: number;
        targeting: Targeting;
        count: number | null;
    };
    shipId: number | null;
    /** Its place in a boss fleet; null outside boss encounters. */
    role: 'flagship' | 'escort' | null;
    hull: number;
    maxHull: number;
    defending: boolean;
    waited: boolean;
    effects: { skillId: string; modifiers: Partial<Record<SkillModifier, number>>; turnsLeft: number | null }[];
    /** Penalties on this ship's attacks by target id; targets without one are left out (an empty list when none). */
    levelModifiers: Record<string, LevelModifier> | [];
}

/** A boss encounter (BattleController::boss). */
export interface ServerBoss {
    name: string;
    background: BackgroundId;
    skills: { id: string; name: string; description: string; hullThreshold: number; used: boolean }[];
    /** This battle defeated the boss for the first time. */
    defeated: boolean;
    /** The sea its defeat opened; null otherwise and after the final boss. */
    unlockedSea: { id: string; name: string } | null;
    gameCompleted: boolean;
}

/** An Endless Voyage encounter (BattleController::expedition). */
export interface ServerExpedition {
    expeditionId: number;
    nodeType: 'battle' | 'elite' | 'boss';
    currencyGained: number;
    sunkShips: string[];
    runStatus: 'active' | 'lost' | 'abandoned';
    actCleared: number | null;
}

/** A Faction Challenge (BattleController::challenge). */
export interface ServerChallenge {
    captainId: string;
    name: string;
    faction: string;
    position: number;
    boss: boolean;
    /** This battle beat the captain for the first time, revealing the next. */
    firstVictory: boolean;
}

export type Outcome = 'victory' | 'defeat' | 'escaped' | 'round-limit';

/** One ordered combat event (CombatEventType). Payload keys depend on the type. */
export interface BattleEvent {
    sequence: number;
    type: string;
    payload: Record<string, unknown>;
}

/** The server-authoritative battle (BattleController::battle). */
export interface ServerBattle {
    id: number;
    missionId: string;
    /** The sea the mission sails; null for a Faction Challenge. */
    seaId: string | null;
    fleetId: number | null;
    version: number;
    round: number;
    maxRounds: number;
    outcome: Outcome | null;
    finishedAt: string | null;
    activeCombatantId: string | null;
    queue: string[];
    combatants: ServerCombatant[];
    skills: { id: string; used: boolean; blocker: string | null }[];
    /** What the active player ship may do; null while no player ship is active. */
    controls: { attackTargets: number; canWait: boolean; skillUsedThisTurn: boolean } | null;
    repairCost: number;
    /** Paid when the battle was won; zero otherwise. */
    rewards: { xp: number; gold: number; levelsGained: number; masteryPoints: number };
    /** Boss encounters only. */
    boss: ServerBoss | null;
    /** Faction Challenges only. */
    challenge: ServerChallenge | null;
    /** The Endless Voyage only. */
    expedition: ServerExpedition | null;
    lastSequence: number;
    /** Events after the sequence the request asked from. */
    events: BattleEvent[];
}

export type ActionType = 'attack' | 'defend' | 'wait' | 'skill' | 'escape';

export const outcomeLabels: Record<Outcome, string> = {
    victory: 'Victory',
    defeat: 'Defeat',
    escaped: 'Escaped',
    'round-limit': 'Out of Time',
};

/** The battle as BattleScene draws it. The server already resolved every rule, so only the display fields matter. */
export function toBattle(server: ServerBattle, catalog: Catalog, log: string[]): Battle {
    const units: Unit[] = server.combatants.map((combatant) => {
        const fleet = server.combatants.filter((other) => other.side === combatant.side).sort((a, b) => a.position - b.position);
        const boss = fleet.some((ship) => ship.role === 'flagship');
        const { row, column } = placement(combatant.side, fleet.indexOf(combatant), fleet.length, boss);
        const weapon = catalog.weapons.find((design) => design.id === combatant.weapon.designId);
        return {
            id: combatant.id,
            side: combatant.side,
            name: combatant.name,
            sprite: combatant.sprite ?? combatant.designId,
            type: combatant.shipType,
            faction: catalog.ships.find((design) => design.id === combatant.designId)?.faction ?? '',
            row,
            column,
            stats: combatant.stats,
            weapon: { ...combatant.weapon, icon: weapon?.icon ?? combatant.weapon.designId },
            level: combatant.level,
            levelModifiers: Array.isArray(combatant.levelModifiers) ? {} : combatant.levelModifiers,
            flagship: combatant.role === 'flagship',
        };
    });

    return {
        units,
        hp: Object.fromEntries(server.combatants.map((combatant) => [combatant.id, combatant.hull])),
        queue: server.queue,
        guarding: server.combatants.filter((combatant) => combatant.defending).map((combatant) => combatant.id),
        waited: server.combatants.filter((combatant) => combatant.waited).map((combatant) => combatant.id),
        effects: server.combatants.flatMap((combatant) => combatant.effects.map((effect) => ({
            unit: combatant.id,
            skillId: effect.skillId,
            name: skillName(catalog, effect.skillId),
            modifiers: effect.modifiers,
            turns: effect.turnsLeft ?? 0,
        }))),
        loadouts: { player: server.skills.flatMap((entry) => catalog.skills.filter((skill) => skill.id === entry.id)), enemy: [] },
        usedSkills: { player: server.skills.filter((entry) => entry.used).map((entry) => entry.id), enemy: [] },
        skillThisTurn: server.controls?.skillUsedThisTurn ?? false,
        round: server.round,
        log,
        hits: [],
        outcome: server.outcome === null ? null : server.outcome === 'victory' ? 'Victory' : 'Defeat',
    };
}

/**
 * A new battle whose enemies acted before the player's first turn: the scene as it stood when the fleets met, so those
 * opening enemy turns can be played back. Null when there is nothing to replay (the player has acted, or nobody has).
 */
export function openingBattle(server: ServerBattle, catalog: Catalog): Battle | null {
    const sideOf = (id: unknown) => server.combatants.find((combatant) => combatant.id === id)?.side;
    const acted = (side: Side) => server.events.some((event) =>
        (event.type === 'turn_ended' || event.type === 'ship_waited' || event.type === 'skill_activated') && sideOf(event.payload.combatant) === side);
    const firstRound = server.events.find((event) => event.type === 'round_started');

    if (server.events[0]?.type !== 'battle_started' || !firstRound || acted('player') || !acted('enemy')) return null;

    const startingHull = (server.events[0].payload.hull ?? {}) as Record<string, number>;
    const start = toBattle({
        ...server,
        combatants: server.combatants.map((combatant) => ({ ...combatant, hull: startingHull[combatant.id] ?? combatant.maxHull, effects: [], defending: false, waited: false })),
        round: 1,
        outcome: null,
        controls: null,
    }, catalog, []);

    return { ...start, queue: firstRound.payload.queue as string[] };
}

/** The catalog with the boss's skills added, so events and effects can name them. Boss skills are never selectable. */
export function withBossSkills(catalog: Catalog, battle: ServerBattle): Catalog {
    const skills: CaptainSkill[] = (battle.boss?.skills ?? []).map((skill) => ({
        id: skill.id,
        name: skill.name,
        description: skill.description,
        category: 'boss',
        faction: null,
        target: 'self',
        modifiers: {},
        duration: 0,
        healPercent: 0,
        maxHullPercent: skill.hullThreshold,
        requiredTargeting: null,
    }));

    return skills.length === 0 ? catalog : { ...catalog, skills: [...catalog.skills, ...skills] };
}

const skillName = (catalog: Catalog, id: string) => catalog.skills.find((skill) => skill.id === id)?.name ?? id;

/** A group of events shown together: one action, ending with its turn (or Wait, or the battle). */
export function beats(events: BattleEvent[]): BattleEvent[][] {
    const groups: BattleEvent[][] = [];
    let current: BattleEvent[] = [];
    for (const event of events) {
        current.push(event);
        if (event.type === 'turn_ended' || event.type === 'ship_waited' || event.type === 'battle_ended') {
            groups.push(current);
            current = [];
        }
    }
    if (current.length > 0) groups.push(current);
    return groups;
}

export type ShotResult = 'hit' | 'miss' | 'destroyed';

export const impactDelayMs = 300;
export const shotStaggerMs = 120;
export const volleyGapMs = 350;
export const volleySettleMs = 50;

export interface Volley {
    sequence: number;
    attacker: string;
    shots: { sequence: number; target: string; result: ShotResult; delay: number }[];
}

export interface Cue {
    at: number;
    events: BattleEvent[];
    launch?: Volley;
    landing?: { target: string; result: ShotResult };
}

export function timeline(beat: BattleEvent[]): Cue[] {
    const cues: Cue[] = [{ at: 0, events: [] }];
    let volley: { cue: Cue; launch: Volley; at: number; lastLanding: number } | null = null;

    for (const event of beat) {
        const cue = cues[cues.length - 1];
        if (event.type === 'attack_started') {
            const at: number = volley ? Math.max(volley.at + volleyGapMs, volley.lastLanding + volleySettleMs) : cue.at;
            const launch: Volley = { sequence: event.sequence, attacker: String(event.payload.attacker), shots: [] };
            const next: Cue = { at, events: [event], launch };
            cues.push(next);
            volley = { cue: next, launch, at, lastLanding: at };
        } else if ((event.type === 'attack_hit' || event.type === 'attack_missed') && volley) {
            const delay = impactDelayMs + volley.launch.shots.length * shotStaggerMs;
            const target = String(event.payload.target);
            const result: ShotResult = event.type === 'attack_hit' ? 'hit' : 'miss';
            volley.launch.shots.push({ sequence: event.sequence, target, result, delay });
            volley.lastLanding = volley.at + delay;
            cues.push({ at: volley.lastLanding, events: [event], landing: { target, result } });
        } else {
            cue.events.push(event);
            if (event.type === 'ship_destroyed' && cue.landing?.result === 'hit' && cue.landing.target === String(event.payload.combatant)) {
                cue.landing.result = 'destroyed';
                const shot = volley?.launch.shots.at(-1);
                if (shot) shot.result = 'destroyed';
            }
        }
    }

    return cues.filter((cue) => cue.events.length > 0);
}

export interface Played {
    battle: Battle;
    /** Ships the beat's attacks aimed at. */
    aimed: string[];
}

export function playBeat(from: Battle, beat: BattleEvent[], catalog: Catalog, keepHits = false): Played {
    const battle: Battle = {
        ...from,
        hp: { ...from.hp },
        queue: [...from.queue],
        guarding: [...from.guarding],
        waited: [...from.waited],
        effects: [...from.effects],
        usedSkills: { player: [...from.usedSkills.player], enemy: [...from.usedSkills.enemy] },
        log: [...from.log],
        hits: keepHits ? [...from.hits] : [],
    };
    const aimed = new Set<string>();
    let critical = false;

    for (const event of beat) {
        const p = event.payload;
        const id = (key: string) => String(p[key]);
        switch (event.type) {
            case 'round_started':
                battle.round = Number(p.round);
                battle.queue = p.queue as string[];
                battle.guarding = [];
                battle.waited = [];
                break;
            case 'turn_ended':
                battle.queue = battle.queue.filter((entry) => entry !== id('combatant'));
                battle.skillThisTurn = false;
                break;
            case 'ship_waited':
                battle.queue = [...battle.queue.filter((entry) => entry !== id('combatant')), id('combatant')];
                battle.waited.push(id('combatant'));
                battle.hits.push({ sequence: event.sequence, target: id('combatant'), damage: 0, missed: false, critical: false, status: 'wait' });
                break;
            case 'ship_defended':
                battle.guarding.push(id('combatant'));
                battle.hits.push({ sequence: event.sequence, target: id('combatant'), damage: 0, missed: false, critical: false, status: 'defend' });
                break;
            case 'skill_activated':
                if (unitSide(battle, id('combatant')) === 'player') battle.usedSkills.player.push(id('skill'));
                battle.skillThisTurn = true;
                break;
            case 'attack_started':
                (p.targets as string[]).forEach((target) => aimed.add(target));
                break;
            case 'attack_hit':
                critical = Boolean(p.critical);
                aimed.add(id('target'));
                break;
            case 'attack_missed':
                battle.hits.push({ sequence: event.sequence, target: id('target'), damage: 0, missed: true, critical: false });
                aimed.add(id('target'));
                break;
            case 'damage_applied':
                battle.hp[id('target')] = Number(p.hull);
                battle.hits.push({ sequence: event.sequence, target: id('target'), damage: Number(p.amount), missed: false, critical } satisfies Hit);
                critical = false;
                break;
            case 'healing_applied':
                battle.hp[id('target')] = Number(p.hull);
                break;
            case 'effect_applied': {
                const effect: Effect = {
                    unit: id('target'), skillId: id('skill'), name: skillName(catalog, id('skill')),
                    modifiers: p.modifiers as Effect['modifiers'], turns: Number(p.turns ?? 0),
                };
                battle.effects = [...battle.effects.filter((entry) => !(entry.unit === effect.unit && entry.skillId === effect.skillId)), effect];
                break;
            }
            case 'effect_expired':
                battle.effects = battle.effects.filter((entry) => !(entry.unit === id('target') && entry.skillId === id('skill')));
                break;
            case 'ship_destroyed':
                battle.hp[id('combatant')] = 0;
                battle.queue = battle.queue.filter((entry) => entry !== id('combatant'));
                battle.effects = battle.effects.filter((entry) => entry.unit !== id('combatant'));
                break;
            case 'battle_ended':
                battle.outcome = p.outcome === 'victory' ? 'Victory' : 'Defeat';
                battle.queue = [];
                break;
        }
        const line = describe(event, battle, catalog);
        if (line) battle.log.push(line);
    }

    return { battle, aimed: [...aimed] };
}

/** The full log of a battle's events, for a battle resumed without animation. */
export function describeAll(events: BattleEvent[], battle: Battle, catalog: Catalog): string[] {
    return events.flatMap((event) => describe(event, battle, catalog) ?? []);
}

const unitSide = (battle: Battle, id: string) => battle.units.find((unit) => unit.id === id)?.side;

/** One log line for an event, or null for events the log skips. */
function describe(event: BattleEvent, battle: Battle, catalog: Catalog): string | null {
    const p = event.payload;
    const name = (key: string) => battle.units.find((unit) => unit.id === p[key])?.name ?? String(p[key]);
    const skill = (key: string) => skillName(catalog, String(p[key]));
    switch (event.type) {
        case 'battle_started': return 'The fleets close to battle.';
        case 'round_started': return `Round ${p.round} begins.`;
        case 'skill_activated': return `${name('combatant')} activates ${skill('skill')}.`;
        case 'attack_started': {
            const equipped = battle.units.find((unit) => unit.id === p.attacker)?.weapon;
            const weapon = equipped ? weaponLabel(equipped.name, equipped.enhancement) : 'weapon';
            return p.skill
                ? `${name('attacker')} fires the ${weapon} again (${skill('skill')}, ${p.damagePercent}% damage).`
                : `${name('attacker')} fires the ${weapon}.`;
        }
        case 'attack_missed': return `It misses ${name('target')}.`;
        case 'damage_applied': return `${battle.hits.at(-1)?.critical ? 'Critical! ' : ''}${name('target')} takes ${p.amount} damage.`;
        case 'healing_applied': return `${name('target')} restores ${p.amount} hull.`;
        case 'effect_applied': return `${skill('skill')} takes effect on ${name('target')}.`;
        case 'effect_expired': return p.reason === 'consumed' ? `${skill('skill')} is spent.` : `${skill('skill')} wears off ${name('target')}.`;
        case 'ship_defended': return `${name('combatant')} braces for fire.`;
        case 'ship_waited': return `${name('combatant')} waits.`;
        case 'ship_destroyed': return `${name('combatant')} sinks.`;
        case 'battle_ended': return `The battle ends: ${outcomeLabels[p.outcome as Outcome] ?? String(p.outcome)}.`;
        default: return null;
    }
}

export function automaticAttackTargets(combatants: ServerCombatant[], required: number): string[] | null {
    if (required === 0) return [];
    const enemies = combatants.filter((ship) => ship.side === 'enemy' && ship.hull > 0);
    return required === 1 && enemies.length === 1 ? [enemies[0].id] : null;
}
