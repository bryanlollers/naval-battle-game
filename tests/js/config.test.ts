import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import type { Catalog } from '../../resources/js/features/combat/catalog.ts';
import { battleRequest, defaultConfig, isValid, placement } from '../../resources/js/features/combat/config.ts';

const stats = { hullPoints: 100, attack: 10, defense: 0, accuracy: 90, evasion: 0, speed: 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0 };
const catalog: Catalog = {
    ships: ['royal-lion-armada-sloop', 'royal-lion-armada-brig', 'royal-lion-armada-frigate', 'crimson-corsairs-galleon'].map((id) => ({ id, name: id, type: 'sloop', faction: 'royal-lion-armada', baseStats: stats })) as Catalog['ships'],
    weapons: ['standard-cannon', 'ironfang'].map((id) => ({ id, name: id, typeId: 'standard-cannon', rarity: 'common', icon: id, accuracy: 90, targeting: 'single-target', count: 1 })),
    parts: [],
    skills: [
        ...['full-broadside', 'rapid-reload', 'defensive-formation'].map((id) => ({ id, faction: null })),
        { id: 'royal-command', faction: 'royal-lion-armada' },
    ] as Catalog['skills'],
    bosses: [{ id: 'black-lantern', name: 'The Black Lantern', background: 'moonlit' }],
    maxLevel: 50,
    maxPartLevel: 10,
    maxEnhancement: 10,
};

describe('simulator configuration', () => {
    test('the default configuration is valid', () => {
        assert.ok(isValid(defaultConfig, catalog));
    });

    test('the faction skill has its own slot, apart from the universal loadout', () => {
        assert.ok(isValid({ ...defaultConfig, factionSkillId: null }, catalog));
        assert.ok(!isValid({ ...defaultConfig, factionSkillId: 'full-broadside' }, catalog));
        assert.ok(!isValid({ ...defaultConfig, skills: ['royal-command'] }, catalog));
        assert.equal(battleRequest(defaultConfig).factionSkillId, 'royal-command');
    });

    test('levels stay within the captain levels', () => {
        const at = (level: number) => ({ ...defaultConfig, player: [{ ...defaultConfig.player[0], level }] });
        assert.ok(isValid(at(50), catalog));
        assert.ok(!isValid(at(0), catalog));
        assert.ok(!isValid(at(51), catalog));
    });

    test('a boss must be in the catalog, and replaces the enemy fleet in the request', () => {
        assert.ok(!isValid({ ...defaultConfig, bossId: 'nobody' }, catalog));
        const boss = { ...defaultConfig, bossId: 'black-lantern' };
        assert.ok(isValid(boss, catalog));
        assert.equal(battleRequest(boss).enemy, null);
        assert.equal(battleRequest(defaultConfig).enemy?.length, defaultConfig.enemy.length);
        assert.ok(!('key' in battleRequest(defaultConfig).player[0]));
    });
});

describe('battle background', () => {
    test('is stable per battle and uses every variant but the reserved ones', async () => {
        const { backgrounds, battleBackground } = await import('../../resources/js/features/combat/backgrounds.ts');
        assert.equal(battleBackground(7), battleBackground(7));
        const seen = new Set(Array.from({ length: 30 }, (_, id) => battleBackground(id + 1)));
        assert.deepEqual([...seen].sort(), backgrounds.filter((id) => id !== 'moonlit' && id !== 'vortex').sort());
    });

    test('a Dreadtide Legion fleet always sails under the moonlit sky', async () => {
        const { battleBackground } = await import('../../resources/js/features/combat/backgrounds.ts');
        assert.equal(battleBackground(7, true), 'moonlit');
    });
});

describe('placement', () => {
    test('a boss fleet holds its flagship, placed last, in the rear center', () => {
        assert.deepEqual(placement('enemy', 0, 2, true), { row: 1, column: 1, flank: 1, front: true });
        assert.deepEqual(placement('enemy', 1, 2, true), { row: 0, column: 1, flank: 1, front: false });
        assert.deepEqual([0, 1, 2].map((index) => placement('enemy', index, 3, true)), [0, 1, 2].map((index) => placement('enemy', index, 3)));
    });

    test('regular fleets keep their formation', () => {
        assert.deepEqual(placement('enemy', 0, 2), { row: 1, column: 2, flank: 0, front: true });
    });
});
