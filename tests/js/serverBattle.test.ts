import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import type { Catalog } from '../../resources/js/features/combat/catalog.ts';
import { beats, playBeat, toBattle } from '../../resources/js/features/combat/serverBattle.ts';
import type { BattleEvent, ServerBattle, ServerCombatant } from '../../resources/js/features/combat/serverBattle.ts';

const stats = { hullPoints: 100, attack: 10, defense: 0, accuracy: 90, evasion: 0, speed: 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0 };

const catalog = {
    ships: [{ id: 'naval-sloop', name: 'Naval Sloop', type: 'sloop', faction: 'naval', baseStats: stats }],
    weapons: [{ id: 'standard-cannon', name: 'Standard Cannon', typeId: 'standard-cannon', rarity: 'common', icon: 'standard-cannon', damagePercent: 100, accuracy: 90, targeting: 'single-target', count: 1 }],
    skills: [{ id: 'full-broadside', name: 'Full Broadside', description: '', category: '', target: 'self', modifiers: { 'damage-dealt': 75 }, duration: 2, healPercent: 0, maxHullPercent: null, requiredTargeting: null }],
    rarities: [], parts: [], referenceDamage: 20, maxPartLevel: 10, maxEnhancement: 10, enhancementDamagePercentPerLevel: 5,
} as unknown as Catalog;

function combatant(id: string, side: 'player' | 'enemy', position: number): ServerCombatant {
    return {
        id, side, position, name: id, designId: 'naval-sloop', shipType: 'sloop', level: 1, stats,
        weapon: { designId: 'standard-cannon', name: 'Standard Cannon', rarity: 'common', enhancement: 0, damage: 20, accuracy: 90, targeting: 'single-target', count: 1 },
        shipId: null, hull: 100, maxHull: 100, defending: false, waited: false, effects: [],
    };
}

const server: ServerBattle = {
    id: 1, missionId: 'm', fleetId: 1, version: 1, round: 1, maxRounds: 50, outcome: null, finishedAt: null,
    activeCombatantId: 'p1', queue: ['p1', 'e1'],
    combatants: [combatant('p1', 'player', 1), combatant('e1', 'enemy', 1)],
    skills: [{ id: 'full-broadside', used: false, blocker: null }],
    controls: { attackTargets: 1, canWait: true, skillUsedThisTurn: false },
    repairs: [], rewards: { xp: 0, gold: 0, levelsGained: 0 }, lastSequence: 3, events: [],
};

let sequence = 3;
const event = (type: string, payload: Record<string, unknown> = {}): BattleEvent => ({ sequence: ++sequence, type, payload });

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
        assert.deepEqual(played.battle.hits, [{ target: 'e1', damage: 100, missed: false, critical: true }]);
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

describe('attack sounds', () => {
    test('a beat yields each volley with its hits and misses in order', async () => {
        const { volleysOf } = await import('../../resources/js/features/combat/serverBattle.ts');
        assert.deepEqual(volleysOf([
            event('attack_started', { attacker: 'p1', targets: ['e1'] }),
            event('attack_hit', { target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 10, hull: 90 }),
            event('attack_missed', { target: 'e1' }),
            event('attack_started', { attacker: 'p1', targets: ['e1'], skill: 'rapid-reload' }),
            event('attack_hit', { target: 'e1', critical: false }),
            event('damage_applied', { target: 'e1', amount: 90, hull: 0 }),
            event('ship_destroyed', { combatant: 'e1' }),
            event('turn_ended', { combatant: 'p1' }),
        ]), [['hit', 'miss'], ['destroyed']]);
        assert.deepEqual(volleysOf([event('ship_defended', { combatant: 'p1' }), event('turn_ended', { combatant: 'p1' })]), []);
    });
});
