<?php

namespace Tests\Unit;

use App\Actions\SelectEnemyTargets;
use App\Catalogs\WeaponCatalog;
use App\Data\TargetCandidate;
use App\Data\WeaponType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

class SelectEnemyTargetsTest extends TestCase
{
    private function weapon(string $id): WeaponType
    {
        return (new WeaponCatalog)->find($id)->type;
    }

    private function action(int $seed = 1): SelectEnemyTargets
    {
        return new SelectEnemyTargets(new Randomizer(new Mt19937($seed)));
    }

    /** @return list<TargetCandidate> */
    private function fleet(): array
    {
        return [
            new TargetCandidate('sloop', 85, 85, 40),
            new TargetCandidate('frigate', 200, 200, 15),
            new TargetCandidate('galleon', 300, 300, 5),
        ];
    }

    public function test_weight_favours_damaged_and_less_evasive_ships(): void
    {
        $this->assertEqualsWithDelta(1.0, SelectEnemyTargets::weight(new TargetCandidate('a', 100, 100, 80)), 1e-9);
        $this->assertEqualsWithDelta(4.0, SelectEnemyTargets::weight(new TargetCandidate('b', 1, 1_000_000, 0)), 1e-5);
        $this->assertEqualsWithDelta(1.5, SelectEnemyTargets::weight(new TargetCandidate('c', 50, 100, 90)), 1e-9);
        $this->assertGreaterThan(
            SelectEnemyTargets::weight(new TargetCandidate('full', 100, 100, 20)),
            SelectEnemyTargets::weight(new TargetCandidate('hurt', 30, 100, 20)),
        );
    }

    public function test_single_target_weapons_hit_one_ship_for_every_hit(): void
    {
        $this->assertCount(1, $this->action()->execute($this->weapon('standard-cannon')->targeting, $this->weapon('standard-cannon')->count, $this->fleet()));

        $hits = $this->action()->execute($this->weapon('twin-cannon')->targeting, $this->weapon('twin-cannon')->count, $this->fleet());
        $this->assertCount(2, $hits);
        $this->assertSame($hits[0], $hits[1]);
    }

    public function test_distinct_target_weapons_pick_different_ships(): void
    {
        for ($seed = 1; $seed <= 50; $seed++) {
            $hits = $this->action($seed)->execute($this->weapon('carronade')->targeting, $this->weapon('carronade')->count, $this->fleet());

            $this->assertCount(2, $hits);
            $this->assertNotSame($hits[0], $hits[1]);
        }
    }

    public function test_distinct_target_weapons_lose_coverage_as_ships_sink(): void
    {
        $hits = $this->action()->execute($this->weapon('swivel-gun')->targeting, $this->weapon('swivel-gun')->count, [new TargetCandidate('last', 10, 85, 40)]);

        $this->assertSame(['last'], $hits);
    }

    public function test_carronade_fires_once_per_surviving_ship_up_to_two(): void
    {
        $weapon = $this->weapon('carronade');
        foreach ([1, 2, 3] as $size) {
            $fleet = array_slice($this->fleet(), 0, $size);
            $hits = $this->action()->execute($weapon->targeting, $weapon->count, $fleet);

            $this->assertCount(min(2, $size), $hits);
            $this->assertSame($hits, array_unique($hits));
        }
    }

    public function test_random_weapons_may_repeat_targets(): void
    {
        $hits = $this->action()->execute($this->weapon('scatter-cannon')->targeting, $this->weapon('scatter-cannon')->count, [new TargetCandidate('last', 10, 85, 40)]);

        $this->assertSame(['last', 'last', 'last'], $hits);
        $this->assertCount(1, $this->action()->execute($this->weapon('mortar')->targeting, $this->weapon('mortar')->count, $this->fleet()));
    }

    public function test_all_enemy_weapons_hit_every_surviving_ship_once(): void
    {
        $this->assertSame(['sloop', 'frigate', 'galleon'], $this->action()->execute($this->weapon('bombard')->targeting, $this->weapon('bombard')->count, $this->fleet()));
    }

    public function test_weighted_targeting_prefers_vulnerable_ships(): void
    {
        $candidates = [
            new TargetCandidate('healthy-evasive', 100, 100, 80),
            new TargetCandidate('damaged-exposed', 10, 100, 0),
        ];
        $action = $this->action(42);
        $tally = ['healthy-evasive' => 0, 'damaged-exposed' => 0];

        for ($i = 0; $i < 2_000; $i++) {
            $tally[$action->execute($this->weapon('standard-cannon')->targeting, $this->weapon('standard-cannon')->count, $candidates)[0]]++;
        }

        // Weights are 1.0 and 3.8, so the exposed ship should be chosen about 79% of the time.
        $this->assertGreaterThan(1_450, $tally['damaged-exposed']);
        $this->assertGreaterThan(250, $tally['healthy-evasive']);
    }

    public function test_it_requires_a_surviving_target(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->action()->execute($this->weapon('standard-cannon')->targeting, $this->weapon('standard-cannon')->count, []);
    }

    public function test_candidates_must_be_afloat(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TargetCandidate('sunk', 0, 100, 10);
    }
}
