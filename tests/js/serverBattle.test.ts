import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import type { Catalog } from '../../resources/js/features/combat/catalog.ts';
import { automaticAttackTargets, beats, describeAll, openingBattle, playBeat, timeline, toBattle, withBossSkills } from '../../resources/js/features/combat/serverBattle.ts';
import type { BattleEvent, ServerBattle, ServerCombatant } from '../../resources/js/features/combat/serverBattle.ts';

const stats = { hullPoints: 100, attack: 10, defense: 0, accuracy: 90, evasion: 0, speed: 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0 };

const catalog = {
    ships: [{ id: 'royal-lion-armada-sloop', name: 'Armada Sloop', type: 'sloop', faction: 'royal-lion-armada', baseStats: stats }],
    weapons: [{ id: 'standard-cannon', name: 'Standard Cannon', typeId: 'standard-cannon', rarity: 'common', icon: 'standard-cannon', damagePercent: 100, accuracy: 90, targeting: 'single-target', count: 1 }],
    skills: [{ id: 'full-broadside', name: 'Full Broadside', description: '', category: '', target: 'self', modifiers: { 'damage-dealt': 75 }, duration: 2, healPercent: 0, maxHullPercent: null, requiredTargeting: null }],
    rarities: [], parts: [], referenceDamage: 20, maxPartLevel: 10, maxEnhancement: 10, enhancementDamagePercentPerLevel: 5,
} as unknown as Catalog;

function combatant(id: string, side: 'player' | 'enemy', position: number): ServerCombatant {
    return {
        id, side, position, name: id, designId: 'royal-lion-armada-sloop', shipType: 'sloop', level: 1, stats,
        weapon: { designId: 'standard-cannon', name: 'Standard Cannon', rarity: 'common', enhancement: 0, damage: 20, accuracy: 90, targeting: 'single-target', count: 1 },
        shipId: null, role: null, sprite: null, hull: 100, maxHull: 100, defending: false, waited: false, effects: [],
    };
}

const server: ServerBattle = {
    id: 1, missionId: 'm', seaId: 'lantern-sea', fleetId: 1, version: 1, round: 1, maxRounds: 50, outcome: null, finishedAt: null,
    activeCombatantId: 'p1', queue: ['p1', 'e1'],
    combatants: [combatant('p1', 'player', 1), combatant('e1', 'enemy', 1)],
    skills: [{ id: 'full-broadside', used: false, blocker: null }],
    controls: { attackTargets: 1, canWait: true, skillUsedThisTurn: false },
    repairCost: 0, rewards: { xp: 0, gold: 0, levelsGained: 0, masteryPoints: 0 }, boss: null, lastSequence: 3, events: [],
};

let sequence = 3;
const event = (type: string, payload: Record<string, unknown> = {}): BattleEvent => ({ sequence: ++sequence, type, payload });

describe('automatic attack targets', () => {
    const enemy = combatant('e2', 'enemy', 2);

    test('fires at the sole survivor and ignores sunk enemies and allies', () => {
        assert.deepEqual(automaticAttackTargets(server.combatants, 1), ['e1']);
        assert.deepEqual(automaticAttackTargets([...server.combatants, { ...enemy, hull: 0 }], 1), ['e1']);
    });

    test('keeps manual selection with multiple enemies even when both must be targeted', () => {
        const ships = [...server.combatants, enemy];
        assert.equal(automaticAttackTargets(ships, 1), null);
        assert.equal(automaticAttackTargets(ships, 2), null);
    });

    test('leaves untargeted weapons to the engine', () => {
        assert.deepEqual(automaticAttackTargets(server.combatants, 0), []);
    });
});

describe('server battle playback', () => {
    test('the scene state mirrors the server snapshot', () => {
        const battle = toBattle(server, catalog, ['earlier']);
        assert.deepEqual(battle.queue, ['p1', 'e1']);
        assert.deepEqual(battle.hp, { p1: 100, e1: 100 });
        assert.equal(battle.units.find((unit) => unit.id === 'e1')?.weapon.icon, 'standard-cannon');
        assert.deepEqual(battle.log, ['earlier']);
        assert.equal(battle.loadouts.player[0].id, 'full-broadside');
    });

    test('events are grouped into one beat per action', () => {
        const events = [
            event('ship_defended', { combatant: 'p1' }), event('turn_ended', { combatant: 'p1' }), event('turn_started', { combatant: 'e1' }),
            event('attack_started', { attacker: 'e1', targets: ['p1'] }), event('attack_missed', { attacker: 'e1', target: 'p1' }),
            event('turn_ended', { combatant: 'e1' }), event('round_started', { round: 2, queue: ['p1', 'e1'] }),
        ];
        assert.deepEqual(beats(events).map((beat) => beat.length), [2, 4, 1]);
    });

    test('a beat applies hits, damage, effects, destruction and the outcome', () => {
        const start = toBattle(server, catalog, []);
        const played = playBeat(start, [
            event('skill_activated', { combatant: 'p1', skill: 'full-broadside', targets: [] }),
            event('effect_applied', { target: 'p1', skill: 'full-broadside', modifiers: { 'damage-dealt': 75 }, turns: 2 }),
            event('attack_started', { attacker: 'p1', weapon: 'standard-cannon', targets: ['e1'] }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: true }),
            event('critical_hit', { attacker: 'p1', target: 'e1' }),
            event('damage_applied', { target: 'e1', amount: 100, hull: 0 }),
            event('ship_destroyed', { combatant: 'e1' }),
            event('turn_ended', { combatant: 'p1' }),
            event('battle_ended', { outcome: 'victory', round: 1 }),
        ], catalog);

        assert.deepEqual(played.aimed, ['e1']);
        assert.deepEqual(played.battle.hits.map(({ sequence: _, ...hit }) => hit), [{ target: 'e1', damage: 100, missed: false, critical: true }]);
        assert.equal(played.battle.hp.e1, 0);
        assert.deepEqual(played.battle.queue, []);
        assert.equal(played.battle.outcome, 'Victory');
        assert.deepEqual(played.battle.usedSkills.player, ['full-broadside']);
        assert.equal(played.battle.effects[0]?.name, 'Full Broadside');
        assert.ok(played.battle.log.includes('Critical! e1 takes 100 damage.'));
        assert.ok(played.battle.log.includes('e1 sinks.'));
        assert.deepEqual(start.hp.e1, 100, 'the previous state is not mutated');
    });

    test('wait moves the ship to the back of the turn order', () => {
        const played = playBeat(toBattle(server, catalog, []), [event('ship_waited', { combatant: 'p1' })], catalog);
        assert.deepEqual(played.battle.queue, ['e1', 'p1']);
        assert.deepEqual(played.battle.waited, ['p1']);
    });
});

describe('opening enemy turns', () => {
    const opening = (events: BattleEvent[]): ServerBattle => ({
        ...server, events, combatants: [{ ...combatant('p1', 'player', 1), hull: 60 }, combatant('e1', 'enemy', 1)],
    });
    const started = [
        { sequence: 1, type: 'battle_started', payload: {} },
        { sequence: 2, type: 'round_started', payload: { round: 1, queue: ['e1', 'p1'] } },
        { sequence: 3, type: 'turn_started', payload: { combatant: 'e1' } },
    ];
    const enemyTurn = [
        { sequence: 4, type: 'attack_started', payload: { attacker: 'e1', targets: ['p1'] } },
        { sequence: 5, type: 'damage_applied', payload: { target: 'p1', amount: 40, hull: 60 } },
        { sequence: 6, type: 'turn_ended', payload: { combatant: 'e1' } },
    ];

    test('a fresh battle the enemy opened starts from full hull with the first round queue', () => {
        const start = openingBattle(opening([...started, ...enemyTurn]), catalog);
        assert.deepEqual(start?.hp, { p1: 100, e1: 100 });
        assert.deepEqual(start?.queue, ['e1', 'p1']);
    });

    test('a battle opened with damaged ships replays from their starting hull', () => {
        const damaged = [{ ...started[0], payload: { hull: { p1: 70, e1: 100 } } }, ...started.slice(1)];
        const start = openingBattle(opening([...damaged, ...enemyTurn]), catalog);
        assert.deepEqual(start?.hp, { p1: 70, e1: 100 });
    });

    test('nothing is replayed when the player moves first or has already acted', () => {
        assert.equal(openingBattle(opening(started), catalog), null);
        const playerTurn = { sequence: 7, type: 'turn_ended', payload: { combatant: 'p1' } };
        assert.equal(openingBattle(opening([...started, ...enemyTurn, playerTurn]), catalog), null);
    });
});

describe('boss battles', () => {
    const boss: ServerBattle = {
        ...server,
        combatants: [combatant('p1', 'player', 1), combatant('e1', 'enemy', 1), { ...combatant('e2', 'enemy', 2), role: 'flagship' }],
        boss: {
            name: 'e2', background: 'night', defeated: false, unlockedSea: null, gameCompleted: false,
            skills: [{ id: 'black-broadside', name: 'Black Broadside', description: '', hullThreshold: 50, used: false }],
        },
    };

    test('the flagship is marked and held in the rear center', () => {
        const flagship = toBattle(boss, catalog, []).units.find((unit) => unit.id === 'e2');
        assert.equal(flagship?.flagship, true);
        assert.deepEqual([flagship?.row, flagship?.column], [0, 1]);
    });

    test('boss skill events name the boss skill but never offer it to the player', () => {
        const bossCatalog = withBossSkills(catalog, boss);
        const battle = toBattle(boss, bossCatalog, []);
        const log = describeAll([event('skill_activated', { combatant: 'e2', skill: 'black-broadside', targets: [] })], battle, bossCatalog);
        assert.deepEqual(log, ['e2 activates Black Broadside.']);
        assert.deepEqual(battle.loadouts.player.map((skill) => skill.id), ['full-broadside']);
        assert.equal(withBossSkills(catalog, server), catalog);
    });
});

describe('firing playback', () => {
    const fleet: ServerBattle = {
        ...server,
        queue: ['p1', 'e1', 'e2'],
        combatants: [combatant('p1', 'player', 1), combatant('e1', 'enemy', 1), combatant('e2', 'enemy', 2)],
    };
    const shots = (cues: ReturnType<typeof timeline>) => cues.flatMap((cue) => cue.landing ? [[cue.at, cue.landing.target, cue.landing.result]] : []);

    function playCues(beat: BattleEvent[]) {
        let shown = toBattle(fleet, catalog, []);
        return timeline(beat).map((cue, index) => {
            shown = playBeat(shown, cue.events, catalog, index > 0).battle;
            return { at: cue.at, hp: { ...shown.hp }, hits: shown.hits.length, battle: shown };
        });
    }

    test('a multi-target volley lands each shot on its actual target, staggered', () => {
        const cues = timeline([
            event('turn_started', { combatant: 'p1' }),
            event('attack_started', { attacker: 'p1', targets: ['e2'] }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 10, hull: 90 }),
            event('attack_missed', { attacker: 'p1', target: 'e2' }),
            event('turn_ended', { combatant: 'p1' }),
        ]);
        assert.deepEqual(cues[0].events.map((entry) => entry.type), ['turn_started'], 'events before the launch play at once');
        assert.equal(cues[1].at, 0);
        assert.equal(cues[1].launch?.attacker, 'p1');
        assert.deepEqual(cues[1].launch?.shots.map((shot) => [shot.target, shot.result, shot.delay]), [['e1', 'hit', 300], ['e2', 'miss', 420]]);
        assert.deepEqual(shots(cues), [[300, 'e1', 'hit'], [420, 'e2', 'miss']]);
        assert.deepEqual(cues.at(-1)?.events.map((entry) => entry.type), ['attack_missed', 'turn_ended'], 'end-of-turn events follow in server order');
    });

    test('repeated shots on one ship apply their damage as each lands', () => {
        const moments = playCues([
            event('attack_started', { attacker: 'p1', targets: ['e1'] }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 20, hull: 80 }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 20, hull: 60 }),
            event('attack_missed', { attacker: 'p1', target: 'e1' }),
            event('turn_ended', { combatant: 'p1' }),
        ]);
        assert.deepEqual(moments.map((moment) => [moment.at, moment.hp.e1, moment.hits]), [[0, 100, 0], [300, 80, 1], [420, 60, 2], [540, 60, 3]]);
        assert.deepEqual(moments.at(-1)?.battle.hits.map((hit) => hit.missed), [false, false, true]);
    });

    test('a lethal hit sinks the ship when it lands, not at launch', () => {
        const beat = [
            event('attack_started', { attacker: 'p1', targets: ['e1', 'e2'] }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 100, hull: 0 }),
            event('ship_destroyed', { combatant: 'e1' }),
            event('attack_hit', { attacker: 'p1', target: 'e2', critical: false }),
            event('damage_applied', { target: 'e2', amount: 10, hull: 90 }),
            event('turn_ended', { combatant: 'p1' }),
        ];
        assert.deepEqual(shots(timeline(beat)), [[300, 'e1', 'destroyed'], [420, 'e2', 'hit']]);
        const moments = playCues(beat);
        assert.deepEqual(moments.map((moment) => [moment.hp.e1, moment.battle.queue.includes('e1')]), [[100, true], [0, false], [0, false]]);
    });

    test('a Rapid Reload volley launches after the first volley settles', () => {
        const cues = timeline([
            event('attack_started', { attacker: 'p1', targets: ['e1'] }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 10, hull: 90 }),
            event('attack_missed', { attacker: 'p1', target: 'e1' }),
            event('attack_started', { attacker: 'p1', targets: ['e1'], skill: 'rapid-reload', damagePercent: 50 }),
            event('attack_hit', { attacker: 'p1', target: 'e1', critical: false, skill: 'rapid-reload' }),
            event('damage_applied', { target: 'e1', amount: 5, hull: 85 }),
            event('effect_expired', { target: 'p1', skill: 'rapid-reload', reason: 'consumed' }),
            event('turn_ended', { combatant: 'p1' }),
        ]);
        const launches = cues.filter((cue) => cue.launch).map((cue) => cue.at);
        assert.deepEqual(launches, [0, 470]);
        assert.deepEqual(shots(cues), [[300, 'e1', 'hit'], [420, 'e1', 'miss'], [770, 'e1', 'hit']]);

        const single = timeline([
            event('attack_started', { attacker: 'p1', targets: ['e1'] }),
            event('attack_missed', { attacker: 'p1', target: 'e1' }),
            event('attack_started', { attacker: 'p1', targets: ['e1'], skill: 'rapid-reload' }),
            event('attack_missed', { attacker: 'p1', target: 'e1' }),
        ]);
        assert.deepEqual(single.filter((cue) => cue.launch).map((cue) => cue.at), [0, 350], 'never sooner than 350 ms after the last launch');
    });

    test('the beat played cue by cue ends where the server does', () => {
        const beat = [
            event('turn_started', { combatant: 'e2' }),
            event('attack_started', { attacker: 'e2', targets: ['p1'] }),
            event('attack_hit', { attacker: 'e2', target: 'p1', critical: true }),
            event('critical_hit', { attacker: 'e2', target: 'p1' }),
            event('damage_applied', { target: 'p1', amount: 100, hull: 0 }),
            event('ship_destroyed', { combatant: 'p1' }),
            event('turn_ended', { combatant: 'e2' }),
            event('battle_ended', { outcome: 'defeat', round: 1 }),
        ];
        const stepped = playCues(beat).at(-1)!.battle;
        const whole = playBeat(toBattle(fleet, catalog, []), beat, catalog).battle;
        assert.deepEqual(stepped.hp, whole.hp);
        assert.deepEqual(stepped.queue, whole.queue);
        assert.deepEqual(stepped.log, whole.log);
        assert.deepEqual(stepped.hits, whole.hits);
        assert.equal(stepped.outcome, 'Defeat');
        assert.deepEqual(shots(timeline(beat)), [[300, 'p1', 'destroyed']]);
    });

    test('a beat without an attack plays at once', () => {
        const cues = timeline([event('ship_defended', { combatant: 'p1' }), event('turn_ended', { combatant: 'p1' })]);
        assert.deepEqual(cues.map((cue) => [cue.at, cue.events.length, cue.launch]), [[0, 2, undefined]]);
    });
});
