<?php

namespace Tests\Benchmark;

use App\Actions\Expedition\BeginExpeditionAct;
use App\Actions\SubmitBattleAction;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\BattleState;
use App\Combat\CombatAction;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\Side;
use App\Data\WeaponDesign;
use App\Enums\ExpeditionStatus;
use App\Enums\SkillTarget;
use App\Enums\WeaponRarity;
use App\Models\Battle;
use App\Models\Expedition;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

class ExpeditionRouteBenchmark extends TestCase
{
    use RefreshDatabase;

    private const STAT_ORDER = ['attack', 'evasion', 'criticalChance', 'accuracy', 'defense', 'hullPoints'];

    private const STARTS = [
        'three' => [['frigate', 2], ['sloop', 2], ['sloop', 2]],
        'two' => [['frigate', 3], ['frigate', 3]],
    ];

    private const ROUTES = [
        'elite-free' => ['battle', 'treasure', 'event', 'shop', 'repair', 'elite'],
        'elite-seeking' => ['elite', 'battle', 'treasure', 'event', 'shop', 'repair'],
    ];

    private const DAMAGED_ROUTE = ['repair', 'treasure', 'event', 'shop', 'battle', 'elite'];

    private const DAMAGED_PERCENT = 50;

    private Player $player;

    private int $actions = 0;

    public function test_route_voyages(): void
    {
        $seeds = self::range(env('BENCH_SEEDS', '1-40'));
        $maxAct = (int) env('BENCH_MAX_ACT', 25);
        $runs = array_map(fn (string $run) => explode(':', $run), explode(',', env('BENCH_RUNS', 'elite-free:three,elite-seeking:three,elite-free:two')));

        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Benchmark', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();
        $this->player = Player::query()->sole();

        $lines = [sprintf('route voyages, seeds %s, up to act %d', env('BENCH_SEEDS', '1-40'), $maxAct)];
        foreach ($runs as [$route, $start]) {
            $acts = [];
            $losses = 0;
            foreach ($seeds as $seed) {
                $result = $this->voyage($seed, $route, $start, $maxAct);
                $losses += $result['sunk'];
                foreach ($result['acts'] as $act => $row) {
                    $acts[$act] ??= ['reached' => 0, 'boss' => 0, 'wins' => 0, 'elites' => 0, 'eliteHull' => 0.0, 'battles' => 0, 'battleHull' => 0.0];
                    foreach ($row as $key => $value) {
                        $acts[$act][$key] += $value;
                    }
                }
            }
            ksort($acts);

            $lines[] = '';
            $lines[] = sprintf('%s / %s start: %d voyages, %d ships sunk', $route, $start, count($seeds), $losses);
            $lines[] = 'act reached  reach%  boss  wins  win%  elites eliteHull%  battles battleHull%';
            foreach ($acts as $act => $row) {
                $lines[] = sprintf(
                    '%3d %7d %7.1f %5d %5d %5s %7d %10s %8d %11s%s',
                    $act, $row['reached'], 100 * $row['reached'] / count($seeds), $row['boss'], $row['wins'],
                    $row['boss'] === 0 ? '-' : sprintf('%.1f', 100 * $row['wins'] / $row['boss']),
                    $row['elites'], $row['elites'] === 0 ? '-' : sprintf('%.1f', $row['eliteHull'] / $row['elites']),
                    $row['battles'], $row['battles'] === 0 ? '-' : sprintf('%.1f', $row['battleHull'] / $row['battles']),
                    $row['boss'] < 20 ? '  sparse' : '',
                );
            }
        }
        fwrite(STDOUT, PHP_EOL.implode(PHP_EOL, $lines).PHP_EOL);

        $this->assertNotEmpty($seeds);
    }

    private function voyage(int $seed, string $route, string $start, int $maxAct): array
    {
        Battle::query()->delete();
        Expedition::query()->delete();
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer(new Mt19937($seed))));

        $empty = ['hull' => 0, 'armor-plating' => 0, 'rudder' => 0, 'sails' => 0, 'bulkheads' => 0, 'weapon-enhancement' => 0];
        $this->postJson('/api/expedition', [
            'ships' => array_map(fn (array $ship) => ['shipType' => $ship[0], 'weaponDesignId' => 'standard-cannon', 'upgrades' => [...$empty, 'hull' => 2, 'weapon-enhancement' => $ship[1] - 2]], self::STARTS[$start]),
            'skillId' => 'full-broadside',
        ])->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->nodes()->delete();
        $expedition->update(['seed' => $seed]);
        app(BeginExpeditionAct::class)->execute($expedition, 1);

        $acts = [];
        while (true) {
            $state = $this->getJson('/api/expedition')->json('expedition');
            $act = $state['act'];
            if ($state['status'] !== ExpeditionStatus::Active->value || $act > $maxAct) {
                break;
            }
            $acts[$act] ??= ['reached' => 1, 'boss' => 0, 'wins' => 0, 'elites' => 0, 'eliteHull' => 0.0, 'battles' => 0, 'battleHull' => 0.0];

            $this->spendPoints($state);
            $node = $this->chooseNode($this->getJson('/api/expedition')->json('expedition'), $route);
            $state = $this->postJson("/api/expedition/nodes/{$node['key']}")->assertOk()->json('expedition');
            $node = collect($state['nodes'])->firstWhere('key', $node['key']);

            match ($node['type']) {
                'battle', 'elite', 'boss' => $this->battle($node['type'], $acts[$act]),
                'repair' => $this->postJson('/api/expedition/harbor', ['shipId' => null])->assertOk(),
                'shop' => $this->shop($state, $node),
                default => null,
            };

            $state = $this->getJson('/api/expedition')->json('expedition');
            $current = collect($state['nodes'] ?? [])->firstWhere('key', $node['key']);
            if ($state['status'] === ExpeditionStatus::Active->value && $state['act'] === $act && ($current['offer']['resolved'] ?? true) === false) {
                $this->resolveOffer($state, $current['offer']['choices']);
            }
        }

        return ['sunk' => Expedition::query()->sole()->ships()->where('sunk', true)->count(), 'acts' => $acts];
    }

    private function battle(string $type, array &$stats): void
    {
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $submit = app(SubmitBattleAction::class);
        $engine = app(CombatEngine::class);
        $skills = app(CaptainSkillCatalog::class);

        $battle = Battle::query()->findOrFail($battleId);
        $max = $battle->battleState();
        $before = $this->fleetHull($max);
        while ($battle->isActive()) {
            $state = $battle->battleState();
            $actor = $state->active();
            $done = false;
            foreach ($state->loadouts['player'] as $skillId) {
                $skill = $skills->find($skillId);
                if ($engine->skillBlocker($state, $actor, $skill) !== null) {
                    continue;
                }
                $targets = match ($skill->target) {
                    SkillTarget::Enemy => [$this->weakest($state, Side::Enemy)],
                    default => [],
                };
                try {
                    $battle = $submit->execute($this->player, $battleId, $battle->version, 'a'.++$this->actions, CombatAction::skill($skillId, $targets));
                    $done = true;
                    break;
                } catch (ValidationException) {
                    continue;
                }
            }
            if (! $done) {
                $needed = $engine->attackTargetsToSelect($state, $actor);
                $enemies = $state->surviving(Side::Enemy);
                usort($enemies, fn (Combatant $a, Combatant $b) => [$state->hull[$a->id], $a->position] <=> [$state->hull[$b->id], $b->position]);
                $battle = $submit->execute($this->player, $battleId, $battle->version, 'a'.++$this->actions, CombatAction::attack(array_map(fn (Combatant $c) => $c->id, array_slice($enemies, 0, $needed))));
            }
        }

        $lost = $before - $this->fleetHull($battle->battleState());
        if (env('BENCH_TRACE')) {
            $final = $battle->battleState();
            fwrite(STDOUT, sprintf("%s %s round %d hull %d->%d enemies %s\n", $type, $battle->outcome->value, $final->round, $before, $before - $lost, implode(',', array_map(fn (Combatant $c) => "{$c->designId}@{$c->level}", array_filter($final->combatants, fn (Combatant $c) => $c->side === Side::Enemy)))));
        }
        match ($type) {
            'boss' => [$stats['boss']++, $stats['wins'] += $battle->outcome->isVictory() ? 1 : 0],
            'elite' => [$stats['elites']++, $stats['eliteHull'] += 100 * $lost / max(1, $before)],
            default => [$stats['battles']++, $stats['battleHull'] += 100 * $lost / max(1, $before)],
        };
    }

    private function fleetHull(BattleState $state): int
    {
        return array_sum(array_map(fn (Combatant $c) => $state->hull[$c->id], array_filter($state->combatants, fn (Combatant $c) => $c->side === Side::Player)));
    }

    private function weakest(BattleState $state, Side $side): string
    {
        $ships = $state->surviving($side);
        usort($ships, fn (Combatant $a, Combatant $b) => $state->hull[$a->id] <=> $state->hull[$b->id]);

        return $ships[0]->id;
    }

    private function chooseNode(array $state, string $route): array
    {
        $available = array_values(array_filter($state['nodes'], fn (array $node) => $node['state'] === 'available'));
        $order = $this->damagedPercent($state) >= self::DAMAGED_PERCENT ? self::DAMAGED_ROUTE : self::ROUTES[$route];
        usort($available, fn (array $a, array $b) => [array_search($a['type'], $order, true), $a['row']] <=> [array_search($b['type'], $order, true), $b['row']]);

        return $available[0];
    }

    private function damagedPercent(array $state): int
    {
        $ships = array_filter($state['ships'], fn (array $ship) => ! $ship['sunk']);

        return 100 - intdiv(100 * array_sum(array_column($ships, 'hull')), max(1, array_sum(array_column($ships, 'maxHull'))));
    }

    private function spendPoints(array $state): void
    {
        $points = $state['upgradePoints'];
        if ($points === 0) {
            return;
        }

        $stats = [];
        foreach (self::STAT_ORDER as $stat) {
            $room = $state['mastery']['maxPointsPerStat'] - $state['mastery']['allocations'][$stat];
            $amount = min($room, $points);
            if ($amount > 0) {
                $stats[$stat] = $amount;
                $points -= $amount;
            }
        }

        $allocations = [];
        foreach ($this->afloatShips($state) as $ship) {
            $amount = min($points, WeaponDesign::MAX_ENHANCEMENT - $ship['weaponEnhancement']);
            if ($amount > 0) {
                $allocations[] = ['shipId' => $ship['id'], 'upgrade' => 'weapon-enhancement', 'amount' => $amount];
                $points -= $amount;
            }
        }

        if ($stats !== [] || $allocations !== []) {
            $this->postJson('/api/expedition/upgrades', ['allocations' => $allocations, 'statAllocations' => $stats])->assertOk();
        }
    }

    private function shop(array $state, array $node): void
    {
        foreach ($this->ranked($state, $node['offer']['choices']) as [$choice, $shipId, $replace]) {
            $state = $this->getJson('/api/expedition')->json('expedition');
            if ($choice['price'] <= $state['currency']) {
                $this->postJson('/api/expedition/shop', ['itemId' => $choice['id'], 'shipId' => $shipId, 'replaceShipId' => $replace]);
            }
        }
        $this->postJson('/api/expedition/shop/leave')->assertOk();
    }

    private function resolveOffer(array $state, array $choices): void
    {
        foreach ($this->ranked($state, $choices) as [$choice, $shipId, $replace]) {
            if ($this->postJson('/api/expedition/offer', ['choiceId' => $choice['id'], 'shipId' => $shipId, 'replaceShipId' => $replace])->isOk()) {
                return;
            }
        }
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
    }

    private function ranked(array $state, array $choices): array
    {
        $ships = $this->afloatShips($state);
        $weapons = app(WeaponCatalog::class);
        $rank = fn (string $id) => array_search($weapons->find($id)->rarity, WeaponRarity::cases(), true);
        $weakest = collect($ships)->sortBy(fn (array $ship) => [$rank($ship['weaponDesignId']), $ship['weaponEnhancement']])->first();
        $leastEnhanced = collect($ships)->filter(fn (array $ship) => $ship['weaponEnhancement'] < WeaponDesign::MAX_ENHANCEMENT)->sortBy('weaponEnhancement')->first();

        $ranked = [];
        foreach ($choices as $choice) {
            if ($choice['sold'] ?? false) {
                continue;
            }
            $entry = match ($choice['kind']) {
                'recruit' => count($ships) < ExpeditionCatalog::MAX_SHIPS ? [0, null, null] : null,
                'weapon' => $rank($choice['weaponDesignId']) > $rank($weakest['weaponDesignId']) ? [1, $weakest['id'], null] : null,
                'hull-recovery' => $this->damagedPercent($state) >= 25 ? [2, null, null] : null,
                'enhancement' => $leastEnhanced === null ? null : [3, $leastEnhanced['id'], null],
                'skill' => [4, null, null],
                'part-upgrade' => [5, $ships[0]['id'], null],
                default => null,
            };
            if ($entry !== null) {
                $ranked[] = [$entry[0], [$choice, $entry[1], $entry[2]]];
            }
        }
        usort($ranked, fn (array $a, array $b) => $a[0] <=> $b[0]);

        return array_column($ranked, 1);
    }

    private function afloatShips(array $state): array
    {
        return array_values(array_filter($state['ships'], fn (array $ship) => ! $ship['sunk'] && $ship['position'] !== null));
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
}
