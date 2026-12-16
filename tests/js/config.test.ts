import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import type { Catalog, WeaponDesign } from '../../resources/js/features/combat/catalog.ts';
import { defaultConfig, isValid, placement, upgradeLegacyWeapons, weaponDamage } from '../../resources/js/features/combat/config.ts';
import type { BattleConfig } from '../../resources/js/features/combat/config.ts';

// A slice of the backend catalog (WeaponCatalog): the standard cannon family.
const rarities = [['common', 1], ['uncommon', 1.15], ['rare', 1.3], ['epic', 1.5], ['legendary', 1.75]] as const;
const names = ['standard-cannon', 'reinforced-cannon', 'ironfang', 'dreadfire', 'sovereigns-wrath'];
const weapons: WeaponDesign[] = names.map((id, index) => ({
    id, name: id, typeId: 'standard-cannon', rarity: rarities[index][0], icon: 'standard-cannon',
    damagePercent: 100, accuracy: 90, targeting: 'single-target', count: 1,
}));
const stats = { hullPoints: 100, attack: 10, defense: 0, accuracy: 90, evasion: 0, speed: 10, criticalChance: 0, criticalDamage: 150, criticalResistance: 0 };
const catalog: Catalog = {
    ships: ['royal-lion-armada-sloop', 'royal-lion-armada-brig', 'royal-lion-armada-frigate', 'crimson-corsairs-galleon'].map((id) => ({ id, name: id, type: 'sloop', faction: 'royal-lion-armada', baseStats: stats })) as Catalog['ships'],
    weapons,
    rarities: rarities.map(([id, damageMultiplier]) => ({ id, damageMultiplier })),
    parts: [],
    skills: ['full-broadside', 'rapid-reload', 'defensive-formation'].map((id) => ({ id })) as Catalog['skills'],
    referenceDamage: 20,
    maxPartLevel: 10,
    maxEnhancement: 10,
    enhancementDamagePercentPerLevel: 5,
};

describe('combat configuration weapons', () => {
    test('the design rarity scales damage exactly once', () => {
        const ship = (weaponId: string, enhancement: number) => ({ ...defaultConfig.player[0], weaponId, enhancement });
        assert.equal(weaponDamage(catalog, ship('standard-cannon', 0)), 20);
        assert.ok(Math.abs(weaponDamage(catalog, ship('ironfang', 0)) - 26) < 1e-9);
        assert.ok(Math.abs(weaponDamage(catalog, ship('sovereigns-wrath', 10)) - 52.5) < 1e-9);
    });

    test('legacy saved configurations map a type and rarity to its design', () => {
        const legacy = {
            ...defaultConfig,
            player: [{ ...defaultConfig.player[0], weaponId: 'standard-cannon', rarity: 'epic' }],
            enemy: [{ ...defaultConfig.enemy[0], weaponId: 'standard-cannon', rarity: 'rare', enhancement: 5 }],
        } as unknown as BattleConfig;

        const upgraded = upgradeLegacyWeapons(legacy, catalog);

        assert.equal(upgraded.player[0].weaponId, 'dreadfire');
        assert.equal(upgraded.enemy[0].weaponId, 'ironfang');
        assert.equal(upgraded.enemy[0].enhancement, 5);
        assert.ok(!('rarity' in upgraded.player[0]));
        assert.ok(isValid(upgraded, catalog));
    });

    test('current configurations pass through unchanged', () => {
        assert.deepEqual(upgradeLegacyWeapons(defaultConfig, catalog), defaultConfig);
        assert.ok(isValid(defaultConfig, catalog));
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
