import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import { plannedTargets, untilAttack } from '../../resources/js/features/combat/battle.ts';
import type { Battle, Effect, Unit } from '../../resources/js/features/combat/battle.ts';
import type { Targeting } from '../../resources/js/features/combat/catalog.ts';

// The server's CombatEngine resolves every rule (tests/Unit/CombatEngineTest.php); these helpers only read a battle for display.

function ship(id: string, targeting: Targeting = 'single-target'): Unit {
    return {
        id, side: id.startsWith('p') ? 'player' : 'enemy', name: id, sprite: 'royal-lion-armada-sloop', type: 'sloop', faction: 'royal-lion-armada', row: 0, column: 0,
        stats: { hullPoints: 100, attack: 10, defense: 0, accuracy: 90, evasion: 0, speed: 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0 },
        weapon: { designId: 'w', name: 'w', rarity: 'common', icon: 'w', enhancement: 0, damage: 20, accuracy: 90, targeting, count: 2 },
    };
}

function battleOf(active: Unit, effects: Effect[] = []): Battle {
    const units = [active, ship('e1'), ship('e2'), ship('p2')];
    return {
        units, hp: { [active.id]: 100, e1: 100, e2: 0, p2: 100 }, queue: [active.id], guarding: [], waited: [], effects,
        loadouts: { player: [], enemy: [] }, usedSkills: { player: [], enemy: [] }, skillThisTurn: false, round: 1, log: [], hits: [], outcome: null,
    };
}

const focus: Effect = { unit: 'p1', skillId: 'focused-assault', name: 'Focused Assault', modifiers: { 'focused-fire': 100 }, turns: 0 };

describe('planned targets', () => {
    test('selected weapons aim where the player chose', () => {
        assert.deepEqual(plannedTargets(battleOf(ship('p1')), ['e1']), ['e1']);
    });

    test('all-enemies weapons aim at every surviving enemy', () => {
        assert.deepEqual(plannedTargets(battleOf(ship('p1', 'all-enemies')), []), ['e1']);
    });

    test('random weapons show no aim unless a focused-fire buff picks the target', () => {
        assert.deepEqual(plannedTargets(battleOf(ship('p1', 'random-targets')), ['e1']), []);
        assert.deepEqual(plannedTargets(battleOf(ship('p1', 'random-targets'), [focus]), ['e1']), ['e1']);
    });

    test('enemy aim comes from the server, not the client', () => {
        assert.deepEqual(plannedTargets(battleOf(ship('e1', 'all-enemies')), []), []);
    });
});

describe('attack buffs', () => {
    test('follow-up volleys and focused fire last until the next attack', () => {
        assert.ok(untilAttack(focus));
        assert.ok(untilAttack({ ...focus, modifiers: { 'follow-up-volley': 60 } }));
        assert.ok(!untilAttack({ ...focus, modifiers: { 'damage-dealt': 75 }, turns: 2 }));
    });
});
