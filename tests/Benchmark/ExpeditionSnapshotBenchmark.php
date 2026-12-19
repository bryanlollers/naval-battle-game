<?php

namespace Tests\Benchmark;

use App\Actions\Expedition\BeginExpeditionAct;
use App\Actions\Expedition\RollExpeditionEncounter;
use App\Actions\Expedition\StartExpeditionBattle;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\BattleOutcome;
use App\Combat\BattleState;
use App\Combat\CombatAction;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\Side;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Enums\WeaponRarity;
use App\Models\Battle;
use App\Models\Expedition;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class ExpeditionSnapshotBenchmark extends TestCase
{
    use RefreshDatabase;

    private const STAT_ORDER = ['attack', 'evasion', 'criticalChance', 'accuracy', 'defense', 'hullPoints'];

    private const RARITY_FROM_ACT = [1 => 'common', 2 => 'uncommon', 4 => 'rare', 6 => 'epic', 9 => 'legendary'];

    public function test_snapshot_battles(): void
    {
        $acts = self::range(env('BENCH_ACTS', '1-21,25,30,31,40,50'));
        $seeds = self::range(env('BENCH_SEEDS', '1-300'));
        $builds = explode(',', env('BENCH_BUILDS', 'standard-cannon,heavy-cannon'));
        $type = ExpeditionNodeType::from(env('BENCH_NODE', 'boss'));

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Benchmark', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();
        $player = Player::query()->sole();

        $rows = [];
        foreach ($builds as $build) {
            foreach ($acts as $act) {
                $battle = $this->snapshot($player, $build, $act, $type);
                $rows[] = ['build' => $build, 'act' => $act, ...$this->simulate($battle, $seeds)];
            }
        }

        $lines = [sprintf('%s battles, seeds %s', $type->value, env('BENCH_SEEDS', '1-300')), 'build            act  wins intact  hull%  limit'];
        foreach ($rows as $row) {
            $lines[] = sprintf('%-15s %4d %5d %6d %6.1f %6d', $row['build'], $row['act'], $row['wins'], $row['intact'], $row['hull'], $row['roundLimit']);
        }
        fwrite(STDOUT, PHP_EOL.implode(PHP_EOL, $lines).PHP_EOL);

        $this->assertNotEmpty($rows);
    }

    private function snapshot(Player $player, string $build, int $act, ExpeditionNodeType $type): BattleState
    {
        Battle::query()->delete();
        Expedition::query()->delete();

        $empty = ['hull' => 2, 'armor-plating' => 0, 'rudder' => 0, 'sails' => 0, 'bulkheads' => 0, 'weapon-enhancement' => 0];
        $this->postJson('/api/expedition', [
            'ships' => array_map(fn (string $ship) => ['shipType' => $ship, 'weaponDesignId' => $build, 'upgrades' => $empty], ['frigate', 'sloop', 'sloop']),
            'skillId' => 'full-broadside',
        ])->assertCreated();

        $catalog = new ExpeditionCatalog;
        $expedition = Expedition::query()->sole();
        $expedition->nodes()->delete();
        $expedition->update(['seed' => (int) env('BENCH_VOYAGE_SEED', 1)]);
        app(BeginExpeditionAct::class)->execute($expedition, $act);

        $limit = $catalog->maxStatPoints($act);
        $budget = 10 * $act - 3 - 3 * min($act, 10);
        $points = [];
        foreach (self::STAT_ORDER as $stat) {
            $points[$stat] = max(0, min($limit, $budget));
            $budget -= $points[$stat];
        }

        $rarity = WeaponRarity::from(self::byAct(self::RARITY_FROM_ACT, $act));
        $weapons = app(WeaponCatalog::class);
        $weapon = $weapons->design($weapons->find($build)->type, $rarity)->id;

        $node = $expedition->nodes()->where('act', $act)->where('type', $type === ExpeditionNodeType::Boss ? ExpeditionNodeType::Boss->value : ExpeditionNodeType::Battle->value)->orderByDesc('layer')->firstOrFail();
        $node->update(['type' => $type, 'state' => ExpeditionNodeState::Active]);
        $node->update(['contents' => app(RollExpeditionEncounter::class)->execute($expedition, $node->refresh())]);

        $expedition->update([
            'current_node_key' => $node->key,
            'level' => $act === 1 ? 8 : $catalog->maxLevel($act),
            'mastery_allocations' => array_filter($points),
        ]);
        foreach ($expedition->ships as $ship) {
            $ship->setRelation('expedition', $expedition);
            $ship->update(['weapon_design_id' => $weapon, 'weapon_enhancement' => min($act, 10)]);
            $ship->update(['hull' => $ship->maxHull()]);
        }

        return app(StartExpeditionBattle::class)->execute($player)->battleState();
    }

    private function simulate(BattleState $snapshot, array $seeds): array
    {
        $combatants = array_values($snapshot->combatants);
        $result = ['wins' => 0, 'intact' => 0, 'hull' => 0.0, 'roundLimit' => 0];

        foreach ($seeds as $seed) {
            $engine = new CombatEngine(randomizer: new Randomizer(new Mt19937($seed)));
            [$state] = $engine->start($combatants, $snapshot->loadouts, $snapshot->bossSkills);
            $engine->resolveEnemyTurns($state);
            while (! $state->isOver()) {
                $engine->submit($state, CombatAction::attack($this->targets($engine, $state)));
            }

            $players = $state->surviving(Side::Player);
            $max = array_sum(array_map(fn (Combatant $c) => $c->side === Side::Player ? $c->stats->hullPoints : 0, $combatants));
            $result['hull'] += 100 * array_sum(array_map(fn (Combatant $c) => $state->hull[$c->id], $players)) / $max;
            if ($state->outcome === BattleOutcome::Victory) {
                $result['wins']++;
                $result['intact'] += count($players) === count(array_filter($combatants, fn (Combatant $c) => $c->side === Side::Player)) ? 1 : 0;
            }
            $result['roundLimit'] += $state->outcome === BattleOutcome::RoundLimit ? 1 : 0;
        }
        $result['hull'] /= count($seeds);

        return $result;
    }

    private function targets(CombatEngine $engine, BattleState $state): array
    {
        $needed = $engine->attackTargetsToSelect($state, $state->active());
        $enemies = $state->surviving(Side::Enemy);
        usort($enemies, fn (Combatant $a, Combatant $b) => [$state->hull[$a->id], $a->position] <=> [$state->hull[$b->id], $b->position]);

        return array_map(fn (Combatant $c) => $c->id, array_slice($enemies, 0, $needed));
    }

    private static function range(string $spec): array
    {
        $values = [];
        foreach (explode(',', $spec) as $part) {
            [$from, $to] = array_pad(explode('-', $part), 2, $part);
            array_push($values, ...range((int) $from, (int) $to));
        }

        return $values;
    }

    private static function byAct(array $table, int $act): string
    {
        $value = reset($table);
        foreach ($table as $from => $entry) {
            if ($act >= $from) {
                $value = $entry;
            }
        }

        return $value;
    }
}
