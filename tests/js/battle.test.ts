import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import { activateSkill, activeUnit, attack, guard, modifier, skillBlocker, startBattle, wait } from '../../resources/js/features/combat/battle.ts';
import type { Battle, Unit } from '../../resources/js/features/combat/battle.ts';
import type { CaptainSkill, Targeting } from '../../resources/js/features/combat/catalog.ts';

// Mirrors CaptainSkillCatalog (tests/Unit/CaptainSkillCatalogTest.php pins the same values on the backend).
const base = { category: 'test', description: '', modifiers: {}, duration: 0, healPercent: 0, attackPercents: [], maxHullPercent: null, requiredTargeting: null };
const skills: Record<string, CaptainSkill> = Object.fromEntries(([
    { id: 'full-broadside', name: 'Full Broadside', target: 'self', modifiers: { 'damage-dealt': 75 }, duration: 2 },
    { id: 'deadeye', name: 'Deadeye', target: 'self', modifiers: { accuracy: 20 }, duration: 2 },
    { id: 'evasive-maneuver', name: 'Evasive Maneuver', target: 'self', modifiers: { evasion: 15 }, duration: 2 },
    { id: 'armor-piercing', name: 'Armor Piercing', target: 'self', modifiers: { 'armor-ignored': 60 }, duration: 2 },
    { id: 'emergency-repairs', name: 'Emergency Repairs', target: 'self', healPercent: 30 },
    { id: 'rapid-reload', name: 'Rapid Reload', target: 'weapon', attackPercents: [100, 60] },
    { id: 'expose-weakness', name: 'Expose Weakness', target: 'enemy', modifiers: { 'damage-taken': 25 }, duration: 2 },
    { id: 'suppressing-fire', name: 'Suppressing Fire', target: 'enemy', modifiers: { accuracy: -20 }, duration: 2 },
    { id: 'crippling-shot', name: 'Crippling Shot', target: 'enemy', modifiers: { 'damage-dealt': -25 }, duration: 2 },
    { id: 'focused-assault', name: 'Focused Assault', target: 'enemy', attackPercents: [100], requiredTargeting: 'random-targets' },
    { id: 'rally-the-fleet', name: 'Rally the Fleet', target: 'allies', modifiers: { 'damage-dealt': 15 }, duration: 2 },
    { id: 'defensive-formation', name: 'Defensive Formation', target: 'allies', modifiers: { 'damage-taken': -20 }, duration: 2 },
    { id: 'last-stand', name: 'Last Stand', target: 'self', modifiers: { 'damage-dealt': 50, 'damage-taken': -25 }, duration: 2, maxHullPercent: 25 },
] as Partial<CaptainSkill>[]).map((skill) => [skill.id, { ...base, ...skill } as CaptainSkill]));

const weapons: Record<string, [number, number, Targeting, number | null]> = {
    'standard-cannon': [100, 90, 'single-target', 1],
    'long-gun': [90, 100, 'single-target', 1],
    'heavy-cannon': [180, 65, 'single-target', 1],
    'twin-cannon': [65, 85, 'single-target', 2],
    carronade: [85, 80, 'distinct-targets', 2],
    'swivel-gun': [55, 100, 'distinct-targets', 2],
    mortar: [200, 55, 'random-targets', 1],
    bombard: [65, 80, 'all-enemies', null],
    'scatter-cannon': [50, 80, 'random-targets', 3],
    'volley-cannon': [90, 60, 'all-enemies', null],
};

interface Options { side?: 'player' | 'enemy'; speed?: number; hp?: number; defense?: number; accuracy?: number; evasion?: number; weapon?: string; skill?: string }

/** A ship whose hit deals exactly 40 × weapon damage% / 100 against 0 defense: attack 20 + weapon 20 × damage%. */
function ship(id: string, options: Options = {}): Unit {
    const [damagePercent, accuracy, targeting, count] = weapons[options.weapon ?? 'standard-cannon'];
    return {
        id, side: options.side ?? (id.startsWith('p') ? 'player' : 'enemy'), name: id, sprite: 'naval-sloop', type: 'sloop', faction: 'naval', row: 0, column: 0,
        stats: {
            hullPoints: options.hp ?? 1000, attack: 20 * damagePercent / 100, defense: options.defense ?? 0, accuracy: options.accuracy ?? 100,
            evasion: options.evasion ?? 0, speed: options.speed ?? 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0,
        },
        weapon: { designId: options.weapon ?? 'standard-cannon', name: options.weapon ?? 'standard-cannon', damage: 20 * damagePercent / 100, accuracy, targeting, count },
        skill: options.skill ? skills[options.skill] : null,
    };
}

/** p1 acts first, then the enemies, then the other player ships. */
function battleOf(units: Unit[]): Battle {
    return startBattle(units.map((unit, index) => ({ ...unit, stats: { ...unit.stats, speed: unit.id === 'p1' ? 100 : unit.stats.speed - index } })));
}

const hit = () => 0;
const miss = () => 0.99;
const damageTo = (before: Battle, after: Battle, id: string) => before.hp[id] - after.hp[id];
/** Pass turns until p1 is active again, with every other ship guarding. */
function untilP1(battle: Battle): Battle {
    while (activeUnit(battle)?.id !== 'p1') battle = guard(battle);
    return battle;
}

describe('activation', () => {
    test('a skill is used once per battle and consumes the turn', () => {
        const battle = battleOf([ship('p1', { skill: 'full-broadside' }), ship('e1')]);
        const used = activateSkill(battle, 'p1', [], hit);
        assert.notEqual(used, battle);
        assert.deepEqual(used.usedSkills, ['p1']);
        assert.equal(activeUnit(used)?.id, 'e1');
        assert.ok(used.log.includes('p1 activates Full Broadside.'));

        const again = untilP1(used);
        assert.equal(skillBlocker(again, activeUnit(again)!), 'Full Broadside has been used this battle');
        assert.equal(activateSkill(again, 'p1', [], hit), again);
    });

    test('invalid requests change nothing', () => {
        const battle = battleOf([ship('p1', { skill: 'expose-weakness' }), ship('p2', { skill: 'full-broadside' }), ship('e1')]);
        assert.equal(activateSkill(battle, 'p2', [], hit), battle, 'not its turn');
        assert.equal(activateSkill(battle, 'p1', [], hit), battle, 'missing target');
        assert.equal(activateSkill(battle, 'p1', ['p2'], hit), battle, 'ally as enemy target');
        assert.equal(activateSkill(battle, 'p1', ['e1', 'e1'], hit), battle, 'too many targets');
        const none = battleOf([ship('p1'), ship('e1')]);
        assert.equal(activateSkill(none, 'p1', [], hit), none, 'no skill');
    });

    test('destroyed ships cannot activate skills and new battles reset availability', () => {
        const battle = battleOf([ship('p1', { skill: 'full-broadside' }), ship('e1')]);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 0 } }, 'p1', [], hit).usedSkills.length, 0);
        const used = activateSkill(battle, 'p1', [], hit);
        assert.deepEqual(startBattle(used.units).usedSkills, []);
        assert.deepEqual(startBattle(used.units).effects, []);
    });
});

describe('temporary effects', () => {
    test('full broadside boosts damage for two of the ship’s own turns, not counting activation', () => {
        let battle = activateSkill(battleOf([ship('p1', { skill: 'full-broadside' }), ship('e1', { hp: 10000 })]), 'p1', [], hit);
        assert.equal(modifier(battle, 'p1', 'damage-dealt'), 75);
        for (let turn = 1; turn <= 2; turn++) {
            battle = untilP1(battle);
            const after = attack(battle, ['e1'], hit);
            assert.equal(damageTo(battle, after, 'e1'), 70, `turn ${turn}`);
            battle = after;
        }
        assert.ok(battle.log.includes('Full Broadside wears off p1.'));
        battle = untilP1(battle);
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 40);
    });

    test('a non-attacking turn still consumes the duration', () => {
        let battle = activateSkill(battleOf([ship('p1', { skill: 'full-broadside' }), ship('e1')]), 'p1', [], hit);
        battle = guard(untilP1(battle));
        battle = guard(untilP1(battle));
        assert.equal(modifier(battle, 'p1', 'damage-dealt'), 0);
    });

    test('waiting does not consume the duration', () => {
        let battle = activateSkill(battleOf([ship('p1', { skill: 'full-broadside' }), ship('e1'), ship('p2')]), 'p1', [], hit);
        battle = untilP1(battle);
        battle = wait(battle);
        assert.equal(battle.effects[0].turns, 2);
    });

    test('deadeye and evasive maneuver respect the hard caps', () => {
        // Accuracy 95 + 20 caps at 100: the hit chance becomes 100% × 90% = 90%.
        const deadeye = untilP1(activateSkill(battleOf([ship('p1', { accuracy: 95, skill: 'deadeye' }), ship('e1')]), 'p1', [], hit));
        assert.equal(attack(deadeye, ['e1'], () => 0.899).hits[0].missed, false);
        assert.equal(attack(deadeye, ['e1'], () => 0.9).hits[0].missed, true);

        // Evasion 45 + 15 caps at 50: hit chance 90% − 50% = 40%.
        let evasive = activateSkill(battleOf([ship('p1', { evasion: 45, skill: 'evasive-maneuver' }), ship('e1')]), 'p1', [], hit);
        assert.equal(activeUnit(evasive)?.id, 'e1');
        assert.equal(attack(evasive, ['p1'], () => 0.399).hits[0].missed, false);
        assert.equal(attack(evasive, ['p1'], () => 0.4).hits[0].missed, true);
    });

    test('armor piercing ignores 60% of the target’s armor', () => {
        const battle = untilP1(activateSkill(battleOf([ship('p1', { skill: 'armor-piercing' }), ship('e1', { defense: 100 })]), 'p1', [], hit));
        // 40 × 100 / (100 + 40) = 28.57
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 29);
        assert.equal(battle.units.find((unit) => unit.id === 'e1')!.stats.defense, 100);
    });

    test('expose weakness benefits every ally and expires on the enemy’s turns', () => {
        let battle = activateSkill(battleOf([ship('p1', { skill: 'expose-weakness' }), ship('e1'), ship('p2')]), 'p1', ['e1'], hit);
        assert.equal(modifier(battle, 'e1', 'damage-taken'), 25);
        assert.equal(modifier(battle, 'p1', 'damage-taken'), 0);
        battle = guard(battle); // e1's turn 1
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 35); // p2 hits the guarding e1 for 40 × 1.25 × 0.7
        battle = guard(guard(guard(battle))); // p2, p1, e1's turn 2
        assert.equal(modifier(battle, 'e1', 'damage-taken'), 0);
    });

    test('suppressing fire and crippling shot weaken the enemy', () => {
        const suppressed = activateSkill(battleOf([ship('p1', { skill: 'suppressing-fire' }), ship('e1')]), 'p1', ['e1'], hit);
        // Hit chance (100 − 20)% × 90% = 72%.
        assert.equal(attack(suppressed, ['p1'], () => 0.719).hits[0].missed, false);
        assert.equal(attack(suppressed, ['p1'], () => 0.72).hits[0].missed, true);

        const crippled = activateSkill(battleOf([ship('p1', { skill: 'crippling-shot' }), ship('e1')]), 'p1', ['e1'], hit);
        assert.equal(damageTo(crippled, attack(crippled, ['p1'], hit), 'p1'), 30);
    });

    test('fleet skills cover surviving allies only and do not stack', () => {
        let battle = battleOf([ship('p1', { skill: 'rally-the-fleet' }), ship('e1'), ship('p2', { skill: 'rally-the-fleet' }), ship('p3')]);
        battle = { ...battle, hp: { ...battle.hp, p3: 0 } };
        battle = activateSkill(battle, 'p1', [], hit);
        assert.deepEqual(battle.effects.map((effect) => effect.unit).sort(), ['p1', 'p2']);
        battle = guard(battle); // e1
        battle = activateSkill(battle, 'p2', [], hit);
        assert.equal(modifier(battle, 'p1', 'damage-dealt'), 15);
        assert.equal(battle.effects.find((effect) => effect.unit === 'p1')!.turns, 2, 'refreshed');
        assert.equal(modifier(battle, 'e1', 'damage-dealt'), 0);

        let formed = activateSkill(battleOf([ship('p1', { skill: 'defensive-formation' }), ship('e1')]), 'p1', [], hit);
        assert.equal(damageTo(formed, attack(formed, ['p1'], hit), 'p1'), 32);
    });
});

describe('recovery and conditional skills', () => {
    test('emergency repairs restores 30% up to the maximum', () => {
        const battle = battleOf([ship('p1', { skill: 'emergency-repairs' }), ship('e1')]);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 100 } }, 'p1', [], hit).hp.p1, 400);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 900 } }, 'p1', [], hit).hp.p1, 1000);
    });

    test('last stand needs hull at or below 25% and applies both effects', () => {
        const battle = battleOf([ship('p1', { skill: 'last-stand' }), ship('e1')]);
        const healthy = { ...battle, hp: { ...battle.hp, p1: 251 } };
        assert.equal(activateSkill(healthy, 'p1', [], hit), healthy);
        const stand = activateSkill({ ...battle, hp: { ...battle.hp, p1: 250 } }, 'p1', [], hit);
        assert.equal(modifier(stand, 'p1', 'damage-dealt'), 50);
        assert.equal(damageTo(stand, attack(stand, ['p1'], hit), 'p1'), 30);
        const later = untilP1(stand);
        assert.equal(damageTo(later, attack(later, ['e1'], hit), 'e1'), 60);
        assert.notEqual(skillBlocker(later, activeUnit(later)!), null);
    });
});

describe('rapid reload', () => {
    // Per sequence: damage% of a hit and the hits on each of three enemies at 1000 hp.
    const cases: [string, number, number][] = [
        ['standard-cannon', 100, 2], ['long-gun', 90, 2], ['heavy-cannon', 180, 2], ['twin-cannon', 65, 4], ['carronade', 85, 4],
        ['swivel-gun', 55, 4], ['mortar', 200, 2], ['bombard', 65, 6], ['scatter-cannon', 50, 6], ['volley-cannon', 90, 6],
    ];
    for (const [weapon, percent, hits] of cases) {
        test(`${weapon} fires two sequences at 100% and 60%`, () => {
            const battle = battleOf([ship('p1', { weapon, skill: 'rapid-reload' }), ship('e1'), ship('e2'), ship('e3')]);
            const { targeting, count } = battle.units[0].weapon;
            const selected = targeting === 'single-target' ? ['e1'] : targeting === 'distinct-targets' ? ['e1', 'e2'] : [];
            const after = activateSkill(battle, 'p1', selected, hit);
            assert.equal(after.hits.length, hits);
            assert.ok(after.hits.every((entry) => entry.skill === 'rapid-reload'));
            const perSequence = hits / 2;
            const full = Math.round(40 * percent / 100);
            const reduced = Math.round(40 * percent / 100 * 0.6);
            assert.deepEqual(after.hits.map((entry) => entry.damage), [...Array(perSequence).fill(full), ...Array(perSequence).fill(reduced)]);
            assert.equal(activeUnit(after)?.side, 'enemy', 'no extra turn');
            if (count !== null && targeting !== 'random-targets') assert.equal(new Set(after.hits.map((entry) => entry.target)).size, selected.length);
        });
    }

    test('each hit rolls accuracy independently and keeps the weapon accuracy', () => {
        // Long gun 100% accuracy × 100: hit chance capped at 95%.
        const rolls = [0.96, 0.5, 0.5]; // miss; then hit and its critical roll
        const battle = battleOf([ship('p1', { weapon: 'long-gun', skill: 'rapid-reload' }), ship('e1')]);
        const after = activateSkill(battle, 'p1', ['e1'], () => rolls.shift()!);
        assert.deepEqual(after.hits.map((entry) => entry.missed), [true, false]);
    });

    test('random targets are chosen independently per sequence', () => {
        const rolls = [0, 0, 0, 0.9, 0, 0];
        const battle = battleOf([ship('p1', { weapon: 'mortar', skill: 'rapid-reload' }), ship('e1'), ship('e2')]);
        const after = activateSkill(battle, 'p1', [], () => rolls.shift() ?? 0);
        assert.deepEqual(after.hits.map((entry) => entry.target), ['e1', 'e2']);
    });

    test('sunk selected targets forfeit their hits and resolution stops with no enemies left', () => {
        const battle = battleOf([ship('p1', { weapon: 'twin-cannon', skill: 'rapid-reload' }), ship('e1', { hp: 20 })]);
        const after = activateSkill(battle, 'p1', ['e1'], hit);
        assert.equal(after.hits.length, 1);
        assert.equal(after.outcome, 'Victory');
    });
});

describe('focused assault', () => {
    test('mortar and scatter cannon put every hit on the selected enemy', () => {
        for (const [weapon, hits, damage] of [['mortar', 1, 80], ['scatter-cannon', 3, 20]] as const) {
            const battle = battleOf([ship('p1', { weapon, skill: 'focused-assault' }), ship('e1'), ship('e2')]);
            const after = activateSkill(battle, 'p1', ['e2'], () => 0);
            assert.deepEqual(after.hits.map((entry) => [entry.target, entry.damage]), Array(hits).fill(['e2', damage]));
        }
    });

    test('original accuracy is kept', () => {
        // Mortar accuracy 55: hit chance 55%.
        const battle = battleOf([ship('p1', { weapon: 'mortar', skill: 'focused-assault' }), ship('e1')]);
        assert.equal(activateSkill(battle, 'p1', ['e1'], () => 0.549).hits[0].missed, false);
        assert.equal(activateSkill(battle, 'p1', ['e1'], () => 0.55).hits[0].missed, true);
    });

    test('weapons without random targeting cannot use it', () => {
        for (const weapon of ['standard-cannon', 'carronade', 'bombard']) {
            const battle = battleOf([ship('p1', { weapon, skill: 'focused-assault' }), ship('e1')]);
            assert.equal(activateSkill(battle, 'p1', ['e1'], hit), battle);
        }
    });

    test('remaining hits on a sunk target are lost', () => {
        const battle = battleOf([ship('p1', { weapon: 'scatter-cannon', skill: 'focused-assault' }), ship('e1', { hp: 20 }), ship('e2')]);
        const after = activateSkill(battle, 'p1', ['e1'], hit);
        assert.equal(after.hits.length, 1);
        assert.equal(after.hp.e2, 1000);
    });
});
