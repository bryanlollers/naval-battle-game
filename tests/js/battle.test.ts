import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import { activateSkill, activeUnit, attack, canWait, enemySkill, guard, modifier, plannedTargets, skillBlocker, startBattle, targetsToSelect, wait } from '../../resources/js/features/combat/battle.ts';
import type { Battle, Unit } from '../../resources/js/features/combat/battle.ts';
import type { CaptainSkill, Targeting } from '../../resources/js/features/combat/catalog.ts';

// Mirrors CaptainSkillCatalog (tests/Unit/CaptainSkillCatalogTest.php pins the same values on the backend).
const base = { category: 'test', description: '', modifiers: {}, duration: 0, healPercent: 0, maxHullPercent: null, requiredTargeting: null };
const skills: Record<string, CaptainSkill> = Object.fromEntries(([
    { id: 'full-broadside', name: 'Full Broadside', target: 'self', modifiers: { 'damage-dealt': 75 }, duration: 2 },
    { id: 'deadeye', name: 'Deadeye', target: 'self', modifiers: { accuracy: 20 }, duration: 2 },
    { id: 'evasive-maneuver', name: 'Evasive Maneuver', target: 'self', modifiers: { evasion: 15 }, duration: 2 },
    { id: 'armor-piercing', name: 'Armor Piercing', target: 'self', modifiers: { 'armor-ignored': 60 }, duration: 2 },
    { id: 'emergency-repairs', name: 'Emergency Repairs', target: 'self', healPercent: 30 },
    { id: 'rapid-reload', name: 'Rapid Reload', target: 'self', modifiers: { 'follow-up-volley': 60 }, duration: 1 },
    { id: 'expose-weakness', name: 'Expose Weakness', target: 'enemy', modifiers: { 'damage-taken': 25 }, duration: 2 },
    { id: 'suppressing-fire', name: 'Suppressing Fire', target: 'enemy', modifiers: { accuracy: -20 }, duration: 2 },
    { id: 'crippling-shot', name: 'Crippling Shot', target: 'enemy', modifiers: { 'damage-dealt': -25 }, duration: 2 },
    { id: 'focused-assault', name: 'Focused Assault', target: 'self', modifiers: { 'focused-fire': 100 }, duration: 1, requiredTargeting: 'random-targets' },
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

interface Options { side?: 'player' | 'enemy'; speed?: number; hp?: number; defense?: number; accuracy?: number; evasion?: number; weapon?: string }

/** A ship whose hit deals exactly 40 × weapon damage% / 100 against 0 defense: attack 20 + weapon 20 × damage%. */
function ship(id: string, options: Options = {}): Unit {
    const [damagePercent, accuracy, targeting, count] = weapons[options.weapon ?? 'standard-cannon'];
    return {
        id, side: options.side ?? (id.startsWith('p') ? 'player' : 'enemy'), name: id, sprite: 'royal-lion-armada-sloop', type: 'sloop', faction: 'royal-lion-armada', row: 0, column: 0,
        stats: {
            hullPoints: options.hp ?? 1000, attack: 20 * damagePercent / 100, defense: options.defense ?? 0, accuracy: options.accuracy ?? 100,
            evasion: options.evasion ?? 0, speed: options.speed ?? 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0,
        },
        weapon: { designId: options.weapon ?? 'standard-cannon', name: options.weapon ?? 'standard-cannon', rarity: 'common', icon: options.weapon ?? 'standard-cannon', enhancement: 0, damage: 20 * damagePercent / 100, accuracy, targeting, count },
    };
}

/** p1 acts first, then the enemies, then the other player ships. Each side gets the given skill loadout. */
function battleOf(units: Unit[], player: string[] = [], enemy: string[] = []): Battle {
    return startBattle(
        units.map((unit, index) => ({ ...unit, stats: { ...unit.stats, speed: unit.id === 'p1' ? 100 : unit.stats.speed - index } })),
        { player: player.map((id) => skills[id]), enemy: enemy.map((id) => skills[id]) },
    );
}

const hit = () => 0;
const miss = () => 0.99;
const damageTo = (before: Battle, after: Battle, id: string) => before.hp[id] - after.hp[id];
const p1 = (battle: Battle) => activeUnit(battle)!;
/** Pass turns until p1 is active again, with every other ship guarding. */
function untilP1(battle: Battle): Battle {
    while (activeUnit(battle)?.id !== 'p1') battle = guard(battle);
    return battle;
}

describe('activation', () => {
    test('a skill is instant: the ship keeps its turn and can Attack or Guard but not Wait', () => {
        const battle = battleOf([ship('p1'), ship('e1'), ship('p2')], ['full-broadside']);
        assert.equal(canWait(battle), true);
        const used = activateSkill(battle, 'full-broadside', [], hit);
        assert.notEqual(used, battle);
        assert.deepEqual(used.usedSkills, { player: ['full-broadside'], enemy: [] });
        assert.equal(activeUnit(used)?.id, 'p1', 'turn not consumed');
        assert.deepEqual(used.queue, battle.queue, 'initiative not advanced');
        assert.equal(canWait(used), false);
        assert.equal(wait(used), used);
        assert.ok(used.log.includes('p1 activates Full Broadside.'));

        const attacked = attack(used, ['e1'], hit);
        assert.equal(activeUnit(attacked)?.id, 'e1');
        assert.equal(attacked.skillThisTurn, false);
        assert.equal(activeUnit(guard(used))?.id, 'e1');
    });

    test('one skill per turn', () => {
        const battle = battleOf([ship('p1'), ship('e1')], ['full-broadside', 'deadeye']);
        const used = activateSkill(battle, 'full-broadside', [], hit);
        assert.equal(skillBlocker(used, p1(used), used.loadouts.player[1]), 'A skill has already been used this turn');
        assert.equal(activateSkill(used, 'deadeye', [], hit), used);
    });

    test('a ship that used a skill on its previous turn can use another on its next turn', () => {
        let battle = battleOf([ship('p1'), ship('e1')], ['full-broadside', 'deadeye']);
        battle = untilP1(attack(activateSkill(battle, 'full-broadside', [], hit), ['e1'], hit));
        assert.equal(battle.skillThisTurn, false);
        assert.equal(skillBlocker(battle, p1(battle), battle.loadouts.player[1]), null);
        assert.deepEqual(activateSkill(battle, 'deadeye', [], hit).usedSkills.player, ['full-broadside', 'deadeye']);
    });

    test('a consumed skill is unavailable to every ship of the side', () => {
        let battle = battleOf([ship('p1'), ship('e1'), ship('p2')], ['full-broadside']);
        battle = attack(activateSkill(battle, 'full-broadside', [], hit), ['e1'], hit);
        battle = guard(battle); // e1
        assert.equal(activeUnit(battle)?.id, 'p2');
        assert.equal(skillBlocker(battle, activeUnit(battle)!, battle.loadouts.player[0]), 'Full Broadside has been used this battle');
        assert.equal(activateSkill(battle, 'full-broadside', [], hit), battle);
    });

    test('skills act for the active ship, whichever it is', () => {
        let battle = battleOf([ship('p1'), ship('e1'), ship('p2')], ['full-broadside']);
        battle = guard(guard(battle)); // p1, e1
        battle = activateSkill(battle, 'full-broadside', [], hit);
        assert.equal(modifier(battle, 'p2', 'damage-dealt'), 75);
        assert.equal(modifier(battle, 'p1', 'damage-dealt'), 0);
    });

    test('invalid requests change nothing', () => {
        const battle = battleOf([ship('p1'), ship('p2'), ship('e1')], ['expose-weakness']);
        assert.equal(activateSkill(battle, 'full-broadside', [], hit), battle, 'not in the loadout');
        assert.equal(activateSkill(battle, 'expose-weakness', [], hit), battle, 'missing target');
        assert.equal(activateSkill(battle, 'expose-weakness', ['p2'], hit), battle, 'ally as enemy target');
        assert.equal(activateSkill(battle, 'expose-weakness', ['e1', 'e1'], hit), battle, 'too many targets');
        const enemyLoadout = battleOf([ship('p1'), ship('e1')], [], ['full-broadside']);
        assert.equal(activateSkill(enemyLoadout, 'full-broadside', [], hit), enemyLoadout, 'other side’s loadout');
    });

    test('destroyed ships cannot activate skills and new battles reset availability', () => {
        const battle = battleOf([ship('p1'), ship('e1')], ['full-broadside']);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 0 } }, 'full-broadside', [], hit).usedSkills.player.length, 0);
        const used = activateSkill(battle, 'full-broadside', [], hit);
        const fresh = startBattle(used.units, used.loadouts);
        assert.deepEqual(fresh.usedSkills, { player: [], enemy: [] });
        assert.deepEqual(fresh.effects, []);
    });

    test('the enemy AI activates its first usable skill', () => {
        const battle = guard(battleOf([ship('p1'), ship('e1', { weapon: 'standard-cannon' })], [], ['focused-assault', 'expose-weakness']));
        // Focused Assault needs a random-target weapon, so the enemy skips it.
        assert.deepEqual(enemySkill(battle), { skillId: 'expose-weakness', targets: ['p1'] });
        assert.equal(enemySkill(activateSkill(battle, 'expose-weakness', ['p1'], hit)), null);
    });
});

describe('temporary effects', () => {
    test('full broadside boosts the activation turn’s attack and the ship’s next turn', () => {
        let battle = activateSkill(battleOf([ship('p1'), ship('e1', { hp: 10000 })], ['full-broadside']), 'full-broadside', [], hit);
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
        let battle = activateSkill(battleOf([ship('p1'), ship('e1')], ['full-broadside']), 'full-broadside', [], hit);
        battle = guard(battle);
        battle = guard(untilP1(battle));
        assert.equal(modifier(battle, 'p1', 'damage-dealt'), 0);
    });

    test('waiting does not consume the duration', () => {
        let battle = attack(activateSkill(battleOf([ship('p1'), ship('e1'), ship('p2')], ['full-broadside']), 'full-broadside', [], hit), ['e1'], hit);
        battle = untilP1(battle);
        battle = wait(battle);
        assert.equal(battle.effects[0].turns, 1);
    });

    test('deadeye and evasive maneuver respect the hard caps', () => {
        // Accuracy 95 + 20 caps at 100: the hit chance becomes 100% × 90% = 90%.
        const deadeye = activateSkill(battleOf([ship('p1', { accuracy: 95 }), ship('e1')], ['deadeye']), 'deadeye', [], hit);
        assert.equal(attack(deadeye, ['e1'], () => 0.899).hits[0].missed, false);
        assert.equal(attack(deadeye, ['e1'], () => 0.9).hits[0].missed, true);

        // Evasion 45 + 15 caps at 50: hit chance 90% − 50% = 40%.
        const evasive = guard(activateSkill(battleOf([ship('p1', { evasion: 45 }), ship('e1')], ['evasive-maneuver']), 'evasive-maneuver', [], hit));
        assert.equal(activeUnit(evasive)?.id, 'e1');
        assert.equal(attack(evasive, ['p1'], () => 0.399).hits[0].missed, false);
        assert.equal(attack(evasive, ['p1'], () => 0.4).hits[0].missed, true);
    });

    test('armor piercing ignores 60% of the target’s armor', () => {
        const battle = activateSkill(battleOf([ship('p1'), ship('e1', { defense: 100 })], ['armor-piercing']), 'armor-piercing', [], hit);
        // 40 × 100 / (100 + 40) = 28.57
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 29);
        assert.equal(battle.units.find((unit) => unit.id === 'e1')!.stats.defense, 100);
    });

    test('expose weakness benefits the activating ship and its allies and expires on the enemy’s turns', () => {
        let battle = activateSkill(battleOf([ship('p1'), ship('e1'), ship('p2')], ['expose-weakness']), 'expose-weakness', ['e1'], hit);
        assert.equal(modifier(battle, 'e1', 'damage-taken'), 25);
        assert.equal(modifier(battle, 'p1', 'damage-taken'), 0);
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 50, 'the activation turn’s attack');
        battle = guard(guard(battle)); // p1, e1's turn 1
        assert.equal(damageTo(battle, attack(battle, ['e1'], hit), 'e1'), 35); // p2 hits the guarding e1 for 40 × 1.25 × 0.7
        battle = guard(guard(guard(battle))); // p2, p1, e1's turn 2
        assert.equal(modifier(battle, 'e1', 'damage-taken'), 0);
    });

    test('suppressing fire and crippling shot weaken the enemy', () => {
        const suppressed = guard(activateSkill(battleOf([ship('p1'), ship('e1')], ['suppressing-fire']), 'suppressing-fire', ['e1'], hit));
        // Hit chance (100 − 20)% × 90% = 72%.
        assert.equal(attack(suppressed, ['p1'], () => 0.719).hits[0].missed, false);
        assert.equal(attack(suppressed, ['p1'], () => 0.72).hits[0].missed, true);

        const crippled = guard(activateSkill(battleOf([ship('p1'), ship('e1')], ['crippling-shot']), 'crippling-shot', ['e1'], hit));
        // 40 × 0.75, against the guarding p1: × 0.7
        assert.equal(damageTo(crippled, attack(crippled, ['p1'], hit), 'p1'), 21);
    });

    test('fleet skills cover surviving allies only and do not stack', () => {
        let battle = battleOf([ship('p1'), ship('e1'), ship('p2'), ship('p3')], ['rally-the-fleet'], ['rally-the-fleet']);
        battle = { ...battle, hp: { ...battle.hp, p3: 0 } };
        battle = activateSkill(battle, 'rally-the-fleet', [], hit);
        assert.deepEqual(battle.effects.map((effect) => effect.unit).sort(), ['p1', 'p2']);
        assert.equal(modifier(battle, 'e1', 'damage-dealt'), 0);
        battle = guard(battle); // p1
        battle = activateSkill(battle, 'rally-the-fleet', [], hit); // e1 rallies its own side
        assert.equal(modifier(battle, 'e1', 'damage-dealt'), 15);
        assert.equal(modifier(battle, 'p2', 'damage-dealt'), 15);

        const formed = guard(activateSkill(battleOf([ship('p1'), ship('e1')], ['defensive-formation']), 'defensive-formation', [], hit));
        // 40 × 0.8 × 0.7 (guarding)
        assert.equal(damageTo(formed, attack(formed, ['p1'], hit), 'p1'), 22);
    });
});

describe('recovery and conditional skills', () => {
    test('emergency repairs restores 30% up to the maximum', () => {
        const battle = battleOf([ship('p1'), ship('e1')], ['emergency-repairs']);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 100 } }, 'emergency-repairs', [], hit).hp.p1, 400);
        assert.equal(activateSkill({ ...battle, hp: { ...battle.hp, p1: 900 } }, 'emergency-repairs', [], hit).hp.p1, 1000);
    });

    test('last stand needs hull at or below 25% and applies both effects', () => {
        const battle = battleOf([ship('p1'), ship('e1')], ['last-stand']);
        const healthy = { ...battle, hp: { ...battle.hp, p1: 251 } };
        assert.equal(activateSkill(healthy, 'last-stand', [], hit), healthy);
        const stand = activateSkill({ ...battle, hp: { ...battle.hp, p1: 250 } }, 'last-stand', [], hit);
        assert.equal(modifier(stand, 'p1', 'damage-dealt'), 50);
        assert.equal(damageTo(stand, attack(stand, ['e1'], hit), 'e1'), 60);
        const enemyTurn = attack(stand, ['e1'], hit);
        assert.equal(damageTo(enemyTurn, attack(enemyTurn, ['p1'], hit), 'p1'), 30);
        const later = untilP1(enemyTurn);
        assert.notEqual(skillBlocker(later, p1(later), later.loadouts.player[0]), null);
    });
});

describe('rapid reload', () => {
    // Per sequence: damage% of a hit and the hits on each of three enemies at 1000 hp.
    const cases: [string, number, number][] = [
        ['standard-cannon', 100, 2], ['long-gun', 90, 2], ['heavy-cannon', 180, 2], ['twin-cannon', 65, 4], ['carronade', 85, 4],
        ['swivel-gun', 55, 4], ['mortar', 200, 2], ['bombard', 65, 6], ['scatter-cannon', 50, 6], ['volley-cannon', 90, 6],
    ];
    for (const [weapon, percent, hits] of cases) {
        test(`${weapon}: the attack fires a follow-up sequence at 60%`, () => {
            const battle = battleOf([ship('p1', { weapon }), ship('e1'), ship('e2'), ship('e3')], ['rapid-reload']);
            const { targeting, count } = battle.units[0].weapon;
            const selected = targeting === 'single-target' ? ['e1'] : targeting === 'distinct-targets' ? ['e1', 'e2'] : [];
            const buffed = activateSkill(battle, 'rapid-reload', [], hit);
            assert.deepEqual(buffed.hits, [], 'activation fires nothing');
            assert.equal(modifier(buffed, 'p1', 'follow-up-volley'), 60);
            const after = attack(buffed, selected, hit);
            assert.equal(after.hits.length, hits);
            const perSequence = hits / 2;
            assert.ok(after.hits.slice(perSequence).every((entry) => entry.skill === 'rapid-reload'));
            const full = Math.round(40 * percent / 100);
            const reduced = Math.round(40 * percent / 100 * 0.6);
            assert.deepEqual(after.hits.map((entry) => entry.damage), [...Array(perSequence).fill(full), ...Array(perSequence).fill(reduced)]);
            if (count !== null && targeting !== 'random-targets') assert.equal(new Set(after.hits.map((entry) => entry.target)).size, selected.length);
        });
    }

    test('the buff lasts until the ship attacks', () => {
        let battle = guard(activateSkill(battleOf([ship('p1'), ship('e1')], ['rapid-reload']), 'rapid-reload', [], hit));
        battle = guard(untilP1(battle));
        battle = untilP1(battle);
        assert.equal(modifier(battle, 'p1', 'follow-up-volley'), 60, 'kept through guarding turns');
        battle = attack(battle, ['e1'], hit);
        assert.equal(battle.hits.length, 2);
        assert.equal(modifier(battle, 'p1', 'follow-up-volley'), 0);
        assert.ok(battle.log.includes('Rapid Reload is spent.'));
        battle = untilP1(battle);
        assert.equal(attack(battle, ['e1'], hit).hits.length, 1);
    });

    test('each hit rolls accuracy independently and keeps the weapon accuracy', () => {
        // Long gun 100% accuracy × 100: hit chance capped at 95%.
        const rolls = [0.96, 0.5, 0.5]; // miss; then hit and its critical roll
        const battle = activateSkill(battleOf([ship('p1', { weapon: 'long-gun' }), ship('e1')], ['rapid-reload']), 'rapid-reload', [], hit);
        const after = attack(battle, ['e1'], () => rolls.shift()!);
        assert.deepEqual(after.hits.map((entry) => entry.missed), [true, false]);
    });

    test('random targets are chosen independently per sequence', () => {
        const rolls = [0, 0, 0, 0.9, 0, 0];
        const battle = activateSkill(battleOf([ship('p1', { weapon: 'mortar' }), ship('e1'), ship('e2')], ['rapid-reload']), 'rapid-reload', [], hit);
        const after = attack(battle, [], () => rolls.shift() ?? 0);
        assert.deepEqual(after.hits.map((entry) => entry.target), ['e1', 'e2']);
    });

    test('sunk selected targets forfeit their hits and resolution stops with no enemies left', () => {
        const battle = activateSkill(battleOf([ship('p1', { weapon: 'twin-cannon' }), ship('e1', { hp: 20 })], ['rapid-reload']), 'rapid-reload', [], hit);
        const after = attack(battle, ['e1'], hit);
        assert.equal(after.hits.length, 1);
        assert.equal(after.outcome, 'Victory');
    });
});

describe('focused assault', () => {
    const focus = (weapon: string, ...units: Unit[]) =>
        activateSkill(battleOf([ship('p1', { weapon }), ...units], ['focused-assault']), 'focused-assault', [], hit);

    test('activation fires nothing; the attack puts every random hit on the selected enemy', () => {
        for (const [weapon, hits, damage] of [['mortar', 1, 80], ['scatter-cannon', 3, 20]] as const) {
            const battle = focus(weapon, ship('e1'), ship('e2'));
            assert.deepEqual(battle.hits, []);
            assert.equal(activeUnit(battle)?.id, 'p1');
            assert.equal(targetsToSelect(battle, activeUnit(battle)!), 1);
            assert.deepEqual(plannedTargets(battle, ['e2']), ['e2']);
            const after = attack(battle, ['e2'], () => 0);
            assert.deepEqual(after.hits.map((entry) => [entry.target, entry.damage]), Array(hits).fill(['e2', damage]));
        }
    });

    test('the buff lasts until the ship attacks', () => {
        let battle = untilP1(guard(focus('mortar', ship('e1'), ship('e2'))));
        assert.equal(targetsToSelect(battle, activeUnit(battle)!), 1, 'kept through a guarding turn');
        battle = attack(battle, ['e1'], hit);
        assert.equal(modifier(battle, 'p1', 'focused-fire'), 0);
        battle = untilP1(battle);
        assert.equal(targetsToSelect(battle, activeUnit(battle)!), 0);
    });

    test('combines with rapid reload activated on a later turn', () => {
        let battle = battleOf([ship('p1', { weapon: 'scatter-cannon' }), ship('e1'), ship('e2')], ['focused-assault', 'rapid-reload']);
        battle = untilP1(guard(activateSkill(battle, 'focused-assault', [], hit)));
        battle = activateSkill(battle, 'rapid-reload', [], hit);
        assert.deepEqual(attack(battle, ['e2'], () => 0).hits.map((entry) => entry.target), Array(6).fill('e2'));
    });

    test('original accuracy is kept', () => {
        // Mortar accuracy 55: hit chance 55%.
        const battle = focus('mortar', ship('e1'));
        assert.equal(attack(battle, ['e1'], () => 0.549).hits[0].missed, false);
        assert.equal(attack(battle, ['e1'], () => 0.55).hits[0].missed, true);
    });

    test('weapons without random targeting cannot use it', () => {
        for (const weapon of ['standard-cannon', 'carronade', 'bombard']) {
            const battle = battleOf([ship('p1', { weapon }), ship('e1')], ['focused-assault']);
            assert.equal(activateSkill(battle, 'focused-assault', [], hit), battle);
            assert.equal(skillBlocker(battle, p1(battle), battle.loadouts.player[0]), 'Focused Assault needs a weapon with random targets');
        }
    });

    test('remaining hits on a sunk target are lost', () => {
        const after = attack(focus('scatter-cannon', ship('e1', { hp: 20 }), ship('e2')), ['e1'], hit);
        assert.equal(after.hits.length, 1);
        assert.equal(after.hp.e2, 1000);
    });
});
