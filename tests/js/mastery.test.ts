import { strict as assert } from 'node:assert';
import { describe, test } from 'node:test';
import { allocatedTotal, bonusesOf, capped, capWarning, draftOf, draftTotal, masteryFor, type Mastery } from '../../resources/js/shared/masteryData.ts';
import { upgradedStat } from '../../resources/js/shared/shipData.ts';

test('part previews add fixed gains before mastery and caps', () => {
    assert.equal(upgradedStat(131, 0, 3), 131);
    assert.equal(upgradedStat(165, 10, 11), 275);
    assert.equal(capped(upgradedStat(40, 10, 1) + 20, 70), 70);
});

const zero = { hullPoints: 0, attack: 0, defense: 0, accuracy: 0, evasion: 0, speed: 0, criticalChance: 0, criticalDamage: 0, criticalResistance: 0 };
const perPoint = { ...zero, hullPoints: 5, attack: 1, defense: 1, accuracy: 1, evasion: 1, speed: 1, criticalChance: 1, criticalDamage: 1, criticalResistance: 1 };
const mastery = { perPoint, caps: { accuracy: 150, evasion: 70, criticalChance: 50, criticalDamage: 250, criticalResistance: 50 } };
const saved = (allocations: Partial<typeof zero> = {}) => ({ ...zero, ...allocations });
const ship = (accuracy: number) => ({ ...zero, hullPoints: 100, accuracy });

describe('mastery previews', () => {
    test('bonuses scale with points per stat', () => {
        const bonuses = bonusesOf({ perPoint }, { ...zero, hullPoints: 10, attack: 5 });
        assert.equal(bonuses.hullPoints, 50);
        assert.equal(bonuses.attack, 5);
        assert.equal(allocatedTotal({ ...zero, hullPoints: 10, attack: 5 }), 15);
    });

    test('caps limit only capped stats', () => {
        assert.equal(capped(110, 100), 100);
        assert.equal(capped(330, undefined), 330);
    });

    test('cap warnings distinguish partial and wasted bonuses', () => {
        const draft = { ...zero, accuracy: 10 };
        assert.equal(capWarning('accuracy', mastery, saved(), draft, [ship(135)]), 'none');
        assert.equal(capWarning('accuracy', mastery, saved(), draft, [ship(135), ship(145)]), 'partial');
        assert.equal(capWarning('accuracy', mastery, saved(), draft, [ship(150)]), 'wasted');
        assert.equal(capWarning('accuracy', mastery, saved({ accuracy: 10 }), { ...zero, accuracy: 12 }, [ship(140)]), 'wasted');
        assert.equal(capWarning('hullPoints', mastery, saved(), { ...zero, hullPoints: 40 }, [ship(100)]), 'none');
        assert.equal(capWarning('accuracy', mastery, saved({ accuracy: 10 }), { ...zero, accuracy: 10 }, [ship(150)]), 'none');
    });

    test('ship type sections are looked up by type and totalled together', () => {
        const shipTypes: Mastery['shipTypes'] = [
            { type: 'brig', allocations: { ...zero, attack: 20 }, bonuses: { ...zero, attack: 20 }, allocated: 20, resetCost: 4000 },
            { type: 'sloop', allocations: { ...zero, speed: 5 }, bonuses: { ...zero, speed: 5 }, allocated: 5, resetCost: 1000 },
        ];
        assert.equal(masteryFor({ shipTypes }, 'brig').bonuses.attack, 20);
        assert.equal(masteryFor({ shipTypes }, 'galleon').allocated, 0);
        const draft = draftOf({ shipTypes });
        assert.equal(draft.sloop.speed, 5);
        assert.equal(draft.frigate.attack, 0);
        assert.equal(draftTotal(draft), 25);
    });
});
