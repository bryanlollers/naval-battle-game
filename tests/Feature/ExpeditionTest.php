<?php

namespace Tests\Feature;

use App\Actions\BuildChallengeFleet;
use App\Actions\Expedition\BeginExpeditionAct;
use App\Actions\Expedition\GenerateExpeditionMap;
use App\Actions\Expedition\RollExpeditionEncounter;
use App\Actions\Expedition\StartExpeditionBattle;
use App\Catalogs\BossCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\LevelGap;
use App\Combat\Side;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\BossRole;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Enums\ShipPart;
use App\Enums\WeaponRarity;
use App\Models\Battle;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\Player;
use App\Models\SkillLoadout;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Random\Randomizer;
use Tests\FixedRolls;
use Tests\TestCase;

class ExpeditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer(FixedRolls::misses())));
    }

    public function test_a_player_starts_resumes_and_abandons_an_expedition(): void
    {
        $player = $this->onboardPlayer();
        $gold = $player->gold;

        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated()
            ->assertJsonPath('expedition.status', 'active')
            ->assertJsonPath('expedition.level', 1)
            ->assertJsonPath('expedition.upgradePoints', 0)
            ->assertJsonPath('expedition.currency', ExpeditionCatalog::STARTING_CURRENCY)
            ->assertJsonCount(2, 'expedition.ships');

        $this->getJson('/api/expedition')->assertOk()->assertJsonPath('expedition.status', 'active');
        $this->postJson('/api/expedition', $this->fleet('privateers'))->assertUnprocessable()->assertJsonValidationErrors('ships');

        $this->deleteJson('/api/expedition')->assertOk()->assertJsonPath('expedition.status', 'abandoned');
        $this->assertSame($gold, $player->refresh()->gold);
        $this->postJson('/api/expedition', $this->fleet('privateers'))->assertCreated();
    }

    public function test_a_custom_fleet_sets_sail_with_its_ships_upgrades_and_skill(): void
    {
        $this->onboardPlayer();
        $payload = $this->fleet('line-of-battle');
        $response = $this->postJson('/api/expedition', $payload)->assertCreated()
            ->assertJsonPath('expedition.learnedSkills', ['full-broadside'])
            ->assertJsonPath('expedition.equippedSkills', ['full-broadside']);

        foreach ($payload['ships'] as $index => $ship) {
            $response->assertJsonPath("expedition.ships.{$index}.shipType", $ship['shipType'])
                ->assertJsonPath("expedition.ships.{$index}.weaponDesignId", $ship['weaponDesignId'])
                ->assertJsonPath("expedition.ships.{$index}.weaponEnhancement", $ship['upgrades']['weapon-enhancement'])
                ->assertJsonPath("expedition.ships.{$index}.position", $index + 1);
            foreach (ShipPart::cases() as $part) {
                $response->assertJsonPath("expedition.ships.{$index}.upgrades.{$part->value}", $ship['upgrades'][$part->value]);
            }
        }

        $ship = Expedition::query()->sole()->ships()->where('position', 1)->sole();
        $this->assertSame($ship->maxHull(), $ship->hull);
    }

    public function test_starting_hull_upgrades_raise_the_starting_hull(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->custom([['frigate', 'heavy-cannon', ['hull' => 2, 'armor-plating' => 1]], ['frigate', 'carronade', ['hull' => 2, 'sails' => 1]]]))->assertCreated();

        $ship = Expedition::query()->sole()->ships()->where('position', 1)->sole();
        $this->assertSame(2, $ship->hull_level);
        $this->assertSame($ship->maxHull(), $ship->hull);
        $this->assertGreaterThan($ship->design()->baseStats->hullPoints, $ship->hull);
    }

    public function test_unused_ship_points_become_doubloons(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->custom([['sloop', 'long-gun', ['hull' => 2]], ['sloop', 'long-gun', ['hull' => 2]], ['sloop', 'long-gun', ['hull' => 2]]]))->assertCreated()
            ->assertJsonPath('expedition.currency', ExpeditionCatalog::FULL_FLEET_STARTING_CURRENCY + 2 * ExpeditionCatalog::UNUSED_SHIP_POINT_CURRENCY);
        $this->deleteJson('/api/expedition')->assertOk();

        $this->postJson('/api/expedition', $this->custom([['sloop', 'long-gun', ['hull' => 2, 'rudder' => 1]], ['galleon', 'bombard', ['hull' => 2, 'sails' => 1]]]))->assertCreated()
            ->assertJsonPath('expedition.currency', ExpeditionCatalog::STARTING_CURRENCY + ExpeditionCatalog::UNUSED_SHIP_POINT_CURRENCY);
    }

    public function test_ships_of_the_same_type_get_distinct_names(): void
    {
        $this->onboardPlayer();
        $names = $this->postJson('/api/expedition', $this->fleet('skirmishers'))->assertCreated()->json('expedition.ships.*.name');

        $this->assertCount(2, array_unique($names));
        $this->assertSame($names[0].' II', $names[1]);
    }

    public function test_invalid_fleets_are_rejected(): void
    {
        $this->onboardPlayer();
        $upgrades = ['hull' => 2, 'armor-plating' => 2, 'rudder' => 1, 'sails' => 1];

        $this->postJson('/api/expedition', $this->custom([['sloop', 'long-gun', $upgrades]]))->assertUnprocessable()->assertJsonValidationErrors('ships');
        $this->postJson('/api/expedition', $this->custom([['sloop', 'long-gun', $upgrades], ['sloop', 'long-gun', []], ['sloop', 'long-gun', []], ['sloop', 'long-gun', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships');
        $this->postJson('/api/expedition', $this->custom([['galleon', 'bombard', $upgrades], ['frigate', 'carronade', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships');
        $this->postJson('/api/expedition', $this->custom([['frigate', 'hullbreaker', $upgrades], ['frigate', 'carronade', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships.0.weaponDesignId');
        $this->postJson('/api/expedition', $this->custom([['frigate', 'heavy-cannon', ['hull' => 3, 'rudder' => 3]], ['frigate', 'carronade', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships.0.upgrades');
        $this->postJson('/api/expedition', $this->custom([['frigate', 'heavy-cannon', ['hull' => 2]], ['frigate', 'carronade', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships');
        $this->postJson('/api/expedition', $this->custom([['frigate', 'heavy-cannon', [...$upgrades, 'hull' => -1]], ['frigate', 'carronade', ['sails' => 1]]]))->assertUnprocessable()->assertJsonValidationErrors('ships.0.upgrades.hull');
        $this->postJson('/api/expedition', $this->custom([['frigate', 'heavy-cannon', ['hull' => 1.5]], ['frigate', 'carronade', []]]))->assertUnprocessable()->assertJsonValidationErrors('ships.0.upgrades.hull');

        $missing = $this->fleet('ironclads');
        unset($missing['ships'][0]['upgrades']['sails']);
        $this->postJson('/api/expedition', $missing)->assertUnprocessable()->assertJsonValidationErrors('ships.0.upgrades.sails');

        $this->postJson('/api/expedition', [...$this->fleet('ironclads'), 'skillId' => 'nobody'])->assertUnprocessable()->assertJsonValidationErrors('skillId');
        $this->postJson('/api/expedition', [...$this->fleet('ironclads'), 'skillId' => 'focused-assault'])->assertUnprocessable()->assertJsonValidationErrors('skillId');
        $this->postJson('/api/expedition', [...$this->fleet('broadsiders'), 'skillId' => 'focused-assault'])->assertCreated();
        $this->assertSame(1, Expedition::query()->count());
    }

    public function test_a_faction_skill_cannot_be_the_starting_skill(): void
    {
        $this->onboardPlayer();
        $factionSkill = $this->getJson('/api/expedition')->json('factionSkillId');

        $this->postJson('/api/expedition', [...$this->fleet('ironclads'), 'skillId' => $factionSkill])->assertUnprocessable()->assertJsonValidationErrors('skillId');
    }

    public function test_another_players_expedition_is_not_reachable(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('skirmishers'))->assertCreated();

        $this->onboardPlayer('Second');
        $this->getJson('/api/expedition')->assertOk()->assertJsonPath('expedition', null);
        $this->deleteJson('/api/expedition')->assertNotFound();
        $this->postJson('/api/expedition/nodes/l0r0')->assertNotFound();
    }

    public function test_every_chart_keeps_an_elite_free_route_and_reachable_support(): void
    {
        foreach (range(1, 300) as $seed) {
            $nodes = collect((new GenerateExpeditionMap)->execute($seed, 1))->keyBy('key');

            $this->assertCount(ExpeditionCatalog::LAYERS * ExpeditionCatalog::ROWS + 1, $nodes);
            $this->assertNotContains(ExpeditionNodeType::Elite, $nodes->where('row', ExpeditionCatalog::ELITE_FREE_ROW)->pluck('type')->all());
            $this->assertSame(ExpeditionNodeType::Repair, $nodes[GenerateExpeditionMap::key(ExpeditionCatalog::REPAIR_LAYER, ExpeditionCatalog::ELITE_FREE_ROW)]['type']);

            foreach ($nodes->where('layer', '<', ExpeditionCatalog::LAYERS) as $node) {
                $straight = $node['layer'] === ExpeditionCatalog::LAYERS - 1 ? GenerateExpeditionMap::BOSS_KEY : GenerateExpeditionMap::key($node['layer'] + 1, $node['row']);
                $this->assertContains($straight, $node['next_keys']);
                $next = collect($node['next_keys'])->map(fn (string $key) => $nodes[$key]['type']);

                if ($node['layer'] === ExpeditionCatalog::REPAIR_LAYER - 1) {
                    $this->assertContains(ExpeditionNodeType::Repair, $next);
                }

                if ($node['layer'] === ExpeditionCatalog::SUPPLY_LAYER - 1) {
                    $this->assertContains(ExpeditionNodeType::Repair, $next);
                    $this->assertContains(ExpeditionNodeType::Shop, $next);
                }
            }
        }
    }

    public function test_a_treasure_stop_pays_doubloons_and_offers_a_reward(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Treasure->value]);

        $state = $this->postJson('/api/expedition/nodes/l0r0')->assertOk()->json();

        $this->assertSame(ExpeditionCatalog::STARTING_CURRENCY + ExpeditionCatalog::TREASURE_CURRENCY, $state['expedition']['currency']);
        $this->assertFalse($this->node($state, 'l0r0')['offer']['resolved']);
        $this->postJson('/api/expedition/battle')->assertUnprocessable();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
        $this->assertSame('completed', $this->node($this->getJson('/api/expedition')->json(), 'l0r0')['state']);
    }

    public function test_an_event_stop_rolls_an_outcome_and_never_starts_a_battle(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Event->value]);

        $node = $this->node($this->postJson('/api/expedition/nodes/l0r0')->assertOk()->json(), 'l0r0');

        $this->assertContains($node['event']['outcome'], array_keys(ExpeditionCatalog::EVENT_OUTCOME_WEIGHTS));
        $this->assertNull($node['encounter']);
        $this->assertSame($node['event']['outcome'] === 'salvage' ? 'active' : 'completed', $node['state']);
        $this->assertGreaterThan(0, Expedition::query()->sole()->ships()->where('position', 1)->sole()->hull);
        $this->postJson('/api/expedition/battle')->assertUnprocessable();
    }

    public function test_choosing_a_destination_closes_the_others_and_keeps_the_rolled_encounter(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();

        $this->postJson('/api/expedition/nodes/l1r0')->assertUnprocessable();
        $first = $this->postJson('/api/expedition/nodes/l0r1')->assertOk();
        $this->assertSame('active', $this->node($first->json(), 'l0r1')['state']);
        $this->assertSame('bypassed', $this->node($first->json(), 'l0r0')['state']);

        $contents = ExpeditionNode::query()->where('key', 'l0r1')->value('contents');
        $this->getJson('/api/expedition')->assertOk();
        $this->assertSame($contents, ExpeditionNode::query()->where('key', 'l0r1')->value('contents'));
        $this->postJson('/api/expedition/nodes/l0r0')->assertUnprocessable();
    }

    public function test_damaged_ships_enter_battle_at_their_saved_hull(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $ship = Expedition::query()->sole()->ships()->where('position', 1)->sole();
        $ship->update(['hull' => 7]);

        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $battle = Battle::query()->findOrFail($battleId);
        $this->assertNull($battle->fleet_id);
        $this->assertSame(7, $battle->battleState()->hull['p1']);
        $this->assertSame($ship->id, $battle->combatants()->where('combatant_key', 'p1')->value('expedition_ship_id'));
        $this->getJson("/api/battles/{$battleId}")->assertOk()
            ->assertJsonPath('expedition.nodeType', 'battle')
            ->assertJsonPath('events.0.payload.hull.p1', 7);
        $this->postJson('/api/expedition/battle')->assertUnprocessable();
        $this->deleteJson('/api/expedition')->assertUnprocessable();
        $this->assertSame(1, $player->battles()->count());
    }

    public function test_battle_positions_follow_the_fleet_formation(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $ships = Expedition::query()->sole()->ships()->orderBy('position')->get();
        $count = $ships->count();
        foreach ($ships as $ship) {
            $ship->update(['position' => $ship->position + 100]);
        }
        foreach ($ships as $ship) {
            $ship->update(['position' => $count + 1 - ($ship->position - 100)]);
        }

        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $battle = Battle::query()->findOrFail($battleId);
        $this->assertSame($ships->last()->id, $battle->combatants()->where('combatant_key', 'p1')->value('expedition_ship_id'));
        $this->assertSame($ships->first()->id, $battle->combatants()->where('combatant_key', "p{$count}")->value('expedition_ship_id'));
        $this->assertSame(1, $player->battles()->count());
    }

    public function test_recruits_of_one_design_keep_getting_distinct_names(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('skirmishers'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $name = $expedition->ships()->orderBy('position')->value('name');
        $template = $expedition->ships()->orderBy('position')->first();
        for ($number = 3; $number <= 14; $number++) {
            $copy = $template->replicate();
            $copy->fill(['name' => $expedition->uniqueShipName($name), 'position' => $number + 100, 'sunk' => true])->save();
        }

        $this->assertSame("{$name} XIV", $expedition->ships()->reorder('id', 'desc')->value('name'));
        $this->assertSame("{$name} XV", $expedition->uniqueShipName($name));
    }

    public function test_a_lost_battle_ends_the_run_once_and_leaves_permanent_ships_untouched(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $this->act($battleId, 'escape')->assertOk()->assertJsonPath('outcome', 'escaped')
            ->assertJsonPath('expedition.runStatus', 'lost')
            ->assertJsonPath('rewards.gold', 0);

        $this->assertSame('lost', Expedition::query()->sole()->status->value);
        $this->assertNull(Expedition::query()->sole()->active_player_id);
        $this->assertSame([1, 0], [$player->refresh()->current_day, Battle::query()->sole()->repair_cost]);
        $this->postJson('/api/expedition', $this->fleet('privateers'))->assertCreated();
    }

    public function test_a_victory_offers_rewards_that_resolve_once_and_open_the_next_layer(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $this->winBattle($battleId);

        $expedition = Expedition::query()->sole();
        $this->assertSame(ExpeditionCatalog::STARTING_CURRENCY + ExpeditionCatalog::BATTLE_CURRENCY, $expedition->currency);
        $this->assertSame(2, $expedition->level);
        $this->assertSame(ExpeditionCatalog::LEVELS_PER_BATTLE, $expedition->upgrade_points);
        $node = $expedition->currentNode();
        $this->assertCount(ExpeditionCatalog::OFFER_CHOICES, $node->offer['choices']);

        $this->postJson('/api/expedition/nodes/'.$node->next_keys[0])->assertUnprocessable();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertUnprocessable();
        $this->assertSame(ExpeditionNodeState::Completed, $node->refresh()->state);
        $this->postJson('/api/expedition/nodes/'.$node->next_keys[0])->assertOk();
    }

    public function test_defeating_the_act_boss_offers_spoils_then_sets_sail_into_the_next_act(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Boss->value]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $this->getJson("/api/battles/{$battleId}")->assertOk()->assertJsonPath('boss.name', 'The Black Lantern');

        $this->winBattle($battleId);

        $this->getJson("/api/battles/{$battleId}")->assertOk()
            ->assertJsonPath('expedition.runStatus', 'active')
            ->assertJsonPath('expedition.actCleared', 1)
            ->assertJsonPath('boss.defeated', false)
            ->assertJsonPath('rewards.xp', 0);
        $this->assertSame(0, $player->bossVictories()->count());

        $expedition = Expedition::query()->sole();
        $this->assertCount(ExpeditionCatalog::ELITE_OFFER_CHOICES, $expedition->currentNode()->offer['choices']);
        $ship = $expedition->ships()->where('position', 1)->sole();
        $ship->update(['hull' => 1]);

        $state = $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk()->json();

        $this->assertSame('active', $state['expedition']['status']);
        $this->assertSame(2, $state['expedition']['act']);
        $this->assertSame($expedition->level + ExpeditionCatalog::ACT_CLEAR_LEVELS, $state['expedition']['level']);
        $this->assertSame(ExpeditionCatalog::LEVELS_PER_ELITE + ExpeditionCatalog::ACT_CLEAR_LEVELS, $state['expedition']['upgradePoints']);
        $this->assertNull($state['expedition']['currentNodeKey']);
        $this->assertSame(['available'], collect($state['expedition']['nodes'])->where('layer', 0)->pluck('state')->unique()->values()->all());
        $this->assertSame(1 + intdiv($ship->maxHull() * ExpeditionCatalog::ACT_CLEAR_REPAIR_PERCENT, 100), $ship->refresh()->hull);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
    }

    public function test_later_acts_field_stronger_enemies_and_cycle_their_bosses(): void
    {
        $catalog = new ExpeditionCatalog;

        foreach (array_keys(ExpeditionCatalog::ENEMY_LEVELS_BY_LAYER) as $layer) {
            $this->assertGreaterThan($catalog->enemyLevels(1, $layer)[0], $catalog->enemyLevels(2, $layer)[0]);
        }
        $this->assertSame('windreaver', $catalog->bossId(2));
        $this->assertSame('black-lantern', $catalog->bossId(count(ExpeditionCatalog::BOSS_ROTATION) + 1));
        $this->assertSame(10, $catalog->bossLevel(1));
        $this->assertSame(10 + ExpeditionCatalog::ENEMY_LEVELS_PER_ACT, $catalog->bossLevel(2));
        $this->assertGreaterThan($catalog->bossLevel(5), $catalog->bossLevel(6));
    }

    public function test_charts_include_trading_posts(): void
    {
        $shops = collect(range(1, 40))->sum(fn (int $seed) => collect((new GenerateExpeditionMap)->execute($seed, 1))
            ->where('type', ExpeditionNodeType::Shop)->count());

        $this->assertGreaterThan(0, $shops);
    }

    public function test_a_trading_post_sells_its_wares_for_doubloons_until_the_fleet_leaves(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Shop->value]);

        $node = $this->node($this->postJson('/api/expedition/nodes/l0r0')->assertOk()->json(), 'l0r0');
        $this->assertCount(ExpeditionCatalog::SHOP_ITEMS, $node['offer']['choices']);
        $this->assertSame('active', $node['state']);
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertUnprocessable();

        $shop = $expedition->nodes()->where('key', 'l0r0')->sole();
        $shop->update(['offer' => ['resolved' => false, 'choices' => [
            ['id' => 'c1', 'kind' => 'hull-recovery', 'percent' => 20, 'price' => 60, 'sold' => false],
            ['id' => 'c2', 'kind' => 'weapon', 'weaponDesignId' => 'bombard', 'price' => 500, 'sold' => false],
        ]]]);

        $state = $this->postJson('/api/expedition/shop', ['itemId' => 'c1'])->assertOk()->json();
        $this->assertSame(ExpeditionCatalog::STARTING_CURRENCY - 60, $state['expedition']['currency']);
        $this->assertTrue($this->node($state, 'l0r0')['offer']['choices'][0]['sold']);
        $this->postJson('/api/expedition/shop', ['itemId' => 'c1'])->assertUnprocessable()->assertJsonValidationErrors('itemId');
        $this->postJson('/api/expedition/shop', ['itemId' => 'c2'])->assertUnprocessable()->assertJsonValidationErrors('itemId');
        $this->assertSame(0, $expedition->weapons()->count());

        $state = $this->postJson('/api/expedition/shop/leave')->assertOk()->json();
        $this->assertSame('completed', $this->node($state, 'l0r0')['state']);
        $this->postJson('/api/expedition/shop', ['itemId' => 'c2'])->assertUnprocessable();
    }

    public function test_a_recruit_into_a_full_fleet_replaces_a_ship(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('wolfpack'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $this->assertSame(ExpeditionCatalog::MAX_SHIPS, $expedition->afloat()->count());
        $node = $this->offerOn($expedition, [['id' => 'c1', 'kind' => 'recruit', 'shipType' => 'brig']]);

        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1'])->assertUnprocessable()->assertJsonValidationErrors('replaceShipId');
        $replaced = $expedition->ships()->where('position', 2)->sole();
        $replaced->update(['weapon_enhancement' => 3]);
        foreach (range(1, ExpeditionCatalog::INVENTORY_LIMIT) as $ignored) {
            $expedition->weapons()->create(['design_id' => 'mortar']);
        }
        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1', 'replaceShipId' => $replaced->id])->assertUnprocessable()->assertJsonValidationErrors('replaceShipId');
        $expedition->weapons()->delete();

        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1', 'replaceShipId' => $replaced->id])->assertOk();
        $this->assertSame(1, $expedition->weapons()->where('design_id', $replaced->weapon_design_id)->where('enhancement', 3)->count());

        $this->assertNull($replaced->fresh());
        $this->assertSame(3, $expedition->afloat()->count());
        $recruit = $expedition->ships()->where('position', 2)->sole();
        $this->assertSame('royal-lion-armada-brig', $recruit->design_id);
        $this->assertSame(ExpeditionCatalog::RECRUIT_WEAPONS['brig'], $recruit->weapon_design_id);
        $this->assertSame(ExpeditionNodeState::Completed, $node->refresh()->state);
    }

    public function test_a_learned_skill_is_equipped_while_the_loadout_has_room(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $this->offerOn($expedition, [['id' => 'c1', 'kind' => 'skill', 'skillId' => 'deadeye']]);

        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1'])->assertOk()
            ->assertJsonPath('expedition.equippedSkills', ['full-broadside', 'deadeye']);

        $full = array_slice(['full-broadside', 'deadeye', 'armor-piercing', 'rapid-reload', 'last-stand', 'crippling-shot'], 0, SkillLoadout::MAX_SKILLS);
        $expedition->update(['learned_skills' => $full, 'equipped_skills' => $full]);
        $expedition->nodes()->where('key', 'l0r0')->update(['offer' => null]);
        $this->offerOn($expedition, [['id' => 'c1', 'kind' => 'skill', 'skillId' => 'expose-weakness']]);

        $state = $this->postJson('/api/expedition/offer', ['choiceId' => 'c1'])->assertOk()->json('expedition');
        $this->assertSame($full, $state['equippedSkills']);
        $this->assertContains('expose-weakness', $state['learnedSkills']);
    }

    public function test_the_hold_holds_five_weapons(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        foreach (range(1, ExpeditionCatalog::INVENTORY_LIMIT) as $ignored) {
            $expedition->weapons()->create(['design_id' => 'mortar']);
        }
        $this->offerOn($expedition, [['id' => 'c1', 'kind' => 'weapon', 'weaponDesignId' => 'bombard']]);

        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1'])->assertUnprocessable()->assertJsonValidationErrors('choiceId');
        $this->deleteJson('/api/expedition/weapons/'.$expedition->weapons()->first()->id)->assertOk();
        $this->postJson('/api/expedition/offer', ['choiceId' => 'c1'])->assertOk();
        $this->assertSame(ExpeditionCatalog::INVENTORY_LIMIT, $expedition->weapons()->count());
        $this->assertSame(1, $expedition->weapons()->where('design_id', 'bombard')->count());
    }

    public function test_the_harbor_repairs_up_to_maximum_hull_once(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $ship = $expedition->ships()->where('position', 1)->sole();
        $max = $ship->maxHull();
        $ship->update(['hull' => $max - 1]);
        $node = $expedition->nodes()->where('key', 'l0r0')->sole();
        $node->update(['type' => ExpeditionNodeType::Repair, 'state' => ExpeditionNodeState::Active]);
        $expedition->update(['current_node_key' => 'l0r0']);

        $this->postJson('/api/expedition/harbor', ['shipId' => $ship->id])->assertOk();
        $this->assertSame($max, $ship->refresh()->hull);
        $this->postJson('/api/expedition/harbor', ['shipId' => $ship->id])->assertUnprocessable();
    }

    public function test_a_hull_upgrade_keeps_the_missing_hull(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $ship = Expedition::query()->sole()->ships()->where('position', 1)->sole();
        $ship->update(['hull' => $ship->maxHull() - 50]);

        $ship->upgradePart(ShipPart::Hull);

        $this->assertSame($ship->maxHull() - 50, $ship->refresh()->hull);
        $this->assertSame(1, $ship->hull_level);
    }

    public function test_a_noncombat_stop_grants_a_level_and_the_harbor_can_repair_the_whole_fleet(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->ships()->each(fn ($ship) => $ship->update(['hull' => 1]));
        $expedition->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Repair->value]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();

        $this->postJson('/api/expedition/harbor', ['part' => 'hull'])->assertUnprocessable();
        $this->postJson('/api/expedition/harbor', [])->assertOk()->assertJsonPath('expedition.level', 1 + ExpeditionCatalog::LEVELS_PER_STOP)
            ->assertJsonPath('expedition.upgradePoints', ExpeditionCatalog::LEVELS_PER_STOP);

        foreach ($expedition->ships as $ship) {
            $this->assertSame(1 + intdiv($ship->maxHull() * ExpeditionCatalog::FLEET_REPAIR_PERCENT, 100), $ship->hull);
        }
    }

    public function test_a_short_fleet_always_finds_a_recruit_priced_by_hull(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Shop->value]);

        $choices = collect($this->node($this->postJson('/api/expedition/nodes/l0r0')->assertOk()->json(), 'l0r0')['offer']['choices']);
        $recruit = $choices->firstWhere('kind', 'recruit');

        $this->assertNotNull($recruit);
        $this->assertSame(ExpeditionCatalog::SHOP_RECRUIT_PRICES[$recruit['shipType']], $recruit['price']);
    }

    public function test_an_early_elite_sails_with_one_escort_fewer(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->nodes()->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Elite->value]);

        $node = $this->node($this->postJson('/api/expedition/nodes/l0r0')->assertOk()->json(), 'l0r0');
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $enemies = Battle::query()->findOrFail($battleId)->combatants()->where('side', Side::Enemy->value)->count();
        $this->assertSame($node['encounter']['ships'], $enemies);
        $this->assertSame(2, $enemies);
    }

    public function test_expedition_bosses_scale_their_gear_and_rotations(): void
    {
        $catalog = new ExpeditionCatalog;

        $this->assertSame([WeaponRarity::Common, 0], [$catalog->enemyWeaponRarity(1), $catalog->enemyEnhancement(1)]);
        $this->assertSame([WeaponRarity::Legendary, 8], [$catalog->enemyWeaponRarity(9), $catalog->enemyEnhancement(9)]);
        $this->assertSame([WeaponRarity::Legendary, 10], [$catalog->enemyWeaponRarity(40), $catalog->enemyEnhancement(40)]);
        $this->assertSame(0, $catalog->completedRotations(5));
        $this->assertSame(1, $catalog->completedRotations(6));
        $this->assertSame(1, $catalog->eliteEscortsRemoved(1, ExpeditionCatalog::REPAIR_LAYER - 1));
        $this->assertSame(0, $catalog->eliteEscortsRemoved(1, ExpeditionCatalog::REPAIR_LAYER + 1));
        $this->assertSame(0, $catalog->eliteEscortsRemoved(2, 0));
    }

    public function test_a_returning_boss_brings_another_escort_and_tougher_hulls(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        app(BeginExpeditionAct::class)->execute($expedition, count(ExpeditionCatalog::BOSS_ROTATION) + 1);
        $expedition->nodes()->where('act', $expedition->act)->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Boss->value]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();

        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $enemies = Battle::query()->findOrFail($battleId)->combatants()->where('side', Side::Enemy->value)->get();

        $this->assertCount(3, $enemies);
        $flagship = $enemies->firstWhere('combatant_key', 'e3')->snapshot;
        $this->assertSame(WeaponRarity::Epic, (new WeaponCatalog)->find($flagship['weapon']['designId'])->rarity);
        $this->assertSame(5, $flagship['weapon']['enhancement']);
    }

    public function test_early_rotation_bonuses_scale_regular_and_elite_enemies_once(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $catalog = new ExpeditionCatalog;
        $captain = collect((new ChallengeCatalog)->all())->firstWhere('boss', true);
        $ship = ['designId' => 'sapphire-marauders-brig', 'level' => 50, 'upgrades' => ['hull' => 0, 'armorPlating' => 0, 'rudder' => 0, 'sails' => 0, 'bulkheads' => 0], 'weaponDesignId' => 'standard-cannon', 'weaponEnhancement' => 0];
        $bonuses = $catalog->enemyBonuses(15);
        app(BeginExpeditionAct::class)->execute($expedition, 15);

        foreach (['battle' => ['ships' => [$ship]]] as $type => $contents) {
            $enemies = $this->startVoyageBattle($player, $expedition, 15, $type, $contents);
            $unscaled = [Combatant::fromShip('e1', Side::Enemy, 1, 'Brig', (new ShipCatalog)->find($ship['designId']), new ShipUpgrades(...$ship['upgrades']), (new WeaponCatalog)->find('standard-cannon'), 0, 50)];
            foreach ($enemies as $index => $enemy) {
                $this->assertSame((int) round($unscaled[$index]->stats->hullPoints * (100 + $bonuses['hullPercent']) / 100), $enemy->stats->hullPoints);
                $this->assertSame((int) round($unscaled[$index]->stats->attack * (100 + $bonuses['attackPercent']) / 100), $enemy->stats->attack);
                $this->assertSame($unscaled[$index]->stats->defense, $enemy->stats->defense);
                $this->assertSame($unscaled[$index]->stats->speed, $enemy->stats->speed);
                $this->assertSame($unscaled[$index]->weapon->designId, $enemy->weapon->designId);
                $this->assertSame($unscaled[$index]->weapon->enhancement, $enemy->weapon->enhancement);
            }
        }
    }

    public function test_late_acts_give_every_enemy_max_gear_and_the_act_schedule_once(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $catalog = new ExpeditionCatalog;
        $captain = collect((new ChallengeCatalog)->all())->firstWhere('boss', true);
        $ships = new ShipCatalog;

        foreach ([11, 16, 31, 51] as $act) {
            app(BeginExpeditionAct::class)->execute($expedition, $act);
            $boss = (new BossCatalog)->find($catalog->bossId($act));
            $node = $expedition->nodes()->where('act', $act)->where('layer', ExpeditionCatalog::REPAIR_LAYER + 1)->firstOrFail();
            $node->update(['type' => ExpeditionNodeType::Battle]);
            $rolled = app(RollExpeditionEncounter::class)->execute($expedition, $node->refresh());

            foreach ($rolled['ships'] as $ship) {
                $this->assertSame(get_object_vars(ShipUpgrades::max()), $ship['upgrades']);
                $this->assertSame(WeaponRarity::Legendary, (new WeaponCatalog)->find($ship['weaponDesignId'])->rarity);
                $this->assertSame(WeaponDesign::MAX_ENHANCEMENT, $ship['weaponEnhancement']);
            }

            foreach (['battle' => [$rolled, null], 'elite' => [['captainId' => $captain->captainId], $captain], 'boss' => [['bossId' => $boss->id], $boss]] as $type => [$contents, $percents]) {
                $battle = null;
                $bonuses = $catalog->fleetBonuses($act, $contents['specialization'] ?? null, $contents['modifiers'] ?? []);
                $enemies = $this->startVoyageBattle($player, $expedition, $act, $type, $contents, $battle);
                $this->assertNotEmpty($enemies);
                $reloaded = Battle::query()->findOrFail($battle->id)->battleState()->surviving(Side::Enemy);

                foreach ($enemies as $index => $enemy) {
                    $this->assertSame(WeaponRarity::Legendary, $enemy->weapon->rarity, "{$type} act {$act}");
                    $this->assertSame(WeaponDesign::MAX_ENHANCEMENT, $enemy->weapon->enhancement);

                    $stats = ShipUpgrades::max()->applyTo($ships->find($enemy->designId)->type);
                    if ($enemy->role === BossRole::Flagship) {
                        $stats = $stats->withFlagshipBonus($percents->hullPercent, $percents->attackPercent, $percents->defensePercent);
                    }
                    $stats = Combatant::capped($stats);

                    $this->assertSame((int) round($stats->hullPoints * (100 + $bonuses['hullPercent']) / 100), $enemy->stats->hullPoints);
                    $this->assertSame((int) round($stats->attack * (100 + $bonuses['attackPercent']) / 100) + $bonuses['attack'], $enemy->stats->attack);
                    $this->assertSame((int) round($stats->defense * (100 + $bonuses['defensePercent']) / 100) + $bonuses['defense'], $enemy->stats->defense);
                    $this->assertSame($stats->speed + $bonuses['speed'], $enemy->stats->speed);
                    foreach (Combatant::STAT_CAPS as $stat => $cap) {
                        $this->assertSame(min($cap, $stats->{$stat} + $bonuses[$stat]), $enemy->stats->{$stat});
                    }
                    $this->assertEquals($enemy->stats, $reloaded[$index]->stats);
                }
            }
        }
    }

    public function test_fleet_threats_roll_deterministically_and_bosses_gain_skills(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $catalog = new ExpeditionCatalog;

        foreach ([10 => [null, 0], 11 => [ExpeditionCatalog::BOSS_SPECIALIZATIONS[$catalog->bossId(11)], 0], 31 => [ExpeditionCatalog::BOSS_SPECIALIZATIONS[$catalog->bossId(31)], 1], 101 => [ExpeditionCatalog::BOSS_SPECIALIZATIONS[$catalog->bossId(101)], 3]] as $act => [$specialization, $modifiers]) {
            app(BeginExpeditionAct::class)->execute($expedition, $act);
            $node = $expedition->nodes()->where('act', $act)->where('type', ExpeditionNodeType::Boss->value)->sole();
            $rolled = app(RollExpeditionEncounter::class)->execute($expedition, $node);

            $this->assertSame($rolled, app(RollExpeditionEncounter::class)->execute($expedition, $node));
            $this->assertSame($specialization, $rolled['specialization']);
            $this->assertCount($modifiers, array_unique($rolled['modifiers']));

            $battle = null;
            $this->startVoyageBattle($player, $expedition, $act, 'boss', $rolled, $battle);
            $this->assertSame($catalog->bossSkills($rolled['bossId'], $act), $battle->battleState()->loadouts[Side::Enemy->value]);
        }
    }

    public function test_act_bonuses_respect_stat_caps_and_leave_player_ships_alone(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        app(BeginExpeditionAct::class)->execute($expedition, 150);
        $boss = (new BossCatalog)->find((new ExpeditionCatalog)->bossId(150));
        $battle = null;
        $enemies = $this->startVoyageBattle($player, $expedition, 150, 'boss', ['bossId' => $boss->id], $battle);

        foreach ($enemies as $enemy) {
            foreach (Combatant::STAT_CAPS as $stat => $cap) {
                $this->assertLessThanOrEqual($cap, $enemy->stats->{$stat});
            }
            $this->assertSame(Combatant::STAT_CAPS['criticalResistance'], $enemy->stats->criticalResistance);
        }

        foreach ($battle->battleState()->surviving(Side::Player) as $ship) {
            $owned = $expedition->ships()->get()->firstWhere('name', $ship->name);
            $this->assertEquals(Combatant::effectiveStats($owned->design()->type, $owned->upgrades(), $expedition->refresh()->mastery()), $ship->stats);
        }
    }

    private function startVoyageBattle(Player $player, Expedition $expedition, int $act, string $type, array $contents, ?Battle &$battle = null): array
    {
        Battle::query()->delete();
        $node = $expedition->nodes()->where('act', $act)->where('layer', ExpeditionCatalog::REPAIR_LAYER + 1)->firstOrFail();
        $node->update(['type' => $type, 'state' => ExpeditionNodeState::Active, 'contents' => $contents]);
        $expedition->update(['current_node_key' => $node->key]);
        $battle = app(StartExpeditionBattle::class)->execute($player);

        return array_values($battle->battleState()->surviving(Side::Enemy));
    }

    public function test_levels_blocked_by_a_cap_still_grant_upgrade_points(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['level' => 9]);

        $expedition->gainLevels(ExpeditionCatalog::LEVELS_PER_ELITE);
        $this->assertSame(10, $expedition->refresh()->level);
        $this->assertSame(ExpeditionCatalog::LEVELS_PER_ELITE, $expedition->upgrade_points);

        $expedition->gainLevels(ExpeditionCatalog::LEVELS_PER_BATTLE);
        $this->assertSame(10, $expedition->refresh()->level);
        $this->assertSame(ExpeditionCatalog::LEVELS_PER_ELITE + ExpeditionCatalog::LEVELS_PER_BATTLE, $expedition->upgrade_points);
    }

    public function test_the_fleet_level_keeps_pace_with_act_bosses(): void
    {
        $this->assertSame(
            [[1, 8, 10, 11], [2, 16, 16, 17], [3, 22, 22, 23], [4, 28, 28, 29], [5, 34, 34, 35], [6, 40, 40, 41], [7, 46, 46, 47], [8, 50, 50, 50]],
            $this->sailActs(array_fill(0, ExpeditionCatalog::LAYERS, ExpeditionNodeType::Battle), 8),
        );
    }

    public function test_the_fleet_cap_follows_the_act_boss_while_enemy_levels_hold(): void
    {
        $catalog = new ExpeditionCatalog;

        $this->assertSame([10, 16, 46, 50, 50], array_map($catalog->maxLevel(...), [1, 2, 7, 8, 9]));
        $this->assertSame([[1, 2], [7, 8], [37, 38]], [$catalog->enemyLevels(1, 0), $catalog->enemyLevels(2, 0), $catalog->enemyLevels(7, 0)]);
        $this->assertSame([10, 16, 46], [$catalog->bossLevel(1), $catalog->bossLevel(2), $catalog->bossLevel(7)]);
    }

    public function test_rewards_at_the_cap_grant_points_and_the_next_act_lifts_the_level(): void
    {
        $player = $this->onboardPlayer();
        $this->assertSame([16, 2, 16, 3, 16, 5, 17, 6], $this->clearActAt($player, 2, 15));
    }

    public function test_rewards_at_level_fifty_only_grant_points(): void
    {
        $player = $this->onboardPlayer();
        $this->assertSame([50, 2, 50, 3, 50, 5, 50, 6], $this->clearActAt($player, 8, 50));
    }

    public function test_a_lost_battle_at_the_cap_awards_nothing(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        app(BeginExpeditionAct::class)->execute($expedition, 2);
        $expedition->update(['level' => 15, 'upgrade_points' => 0]);
        $expedition->nodes()->where('act', 2)->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Elite->value]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $this->act($battleId, 'escape')->assertOk()->assertJsonPath('expedition.runStatus', 'lost');

        $this->assertSame([15, 0], [$expedition->refresh()->level, $expedition->upgrade_points]);
        $this->assertSame([$player->level, $player->experience], [$player->refresh()->level, $player->experience]);
    }

    public function test_an_elite_route_reaches_the_boss_cap_sooner(): void
    {
        $elites = [ExpeditionNodeType::Elite, ExpeditionNodeType::Battle, ExpeditionNodeType::Elite, ExpeditionNodeType::Repair, ExpeditionNodeType::Battle, ExpeditionNodeType::Battle, ExpeditionNodeType::Shop];
        $this->assertSame([[1, 10, 10, 11], [2, 16, 16, 17], [3, 22, 22, 23]], $this->sailActs($elites, 3));
    }

    public function test_a_route_of_noncombat_stops_keeps_pace_with_bosses(): void
    {
        $calm = [ExpeditionNodeType::Treasure, ExpeditionNodeType::Battle, ExpeditionNodeType::Event, ExpeditionNodeType::Repair, ExpeditionNodeType::Battle, ExpeditionNodeType::Battle, ExpeditionNodeType::Shop];
        $this->assertSame([[1, 8, 10, 11], [2, 16, 16, 17], [3, 22, 22, 23]], $this->sailActs($calm, 3));
    }

    public function test_upgrade_points_are_spent_on_ships_and_stored_weapons_in_one_batch(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 5]);
        $ship = $expedition->ships()->where('position', 1)->sole();
        $ship->update(['hull' => $ship->maxHull() - 30]);
        $weapon = $expedition->weapons()->create(['design_id' => 'mortar', 'enhancement' => 1]);
        $enhancement = $ship->weapon_enhancement;

        $this->postJson('/api/expedition/upgrades', ['allocations' => [
            ['shipId' => $ship->id, 'upgrade' => 'hull', 'amount' => 1],
            ['shipId' => $ship->id, 'upgrade' => 'hull', 'amount' => 1],
            ['shipId' => $ship->id, 'upgrade' => 'weapon-enhancement', 'amount' => 1],
            ['weaponId' => $weapon->id, 'upgrade' => 'weapon-enhancement', 'amount' => 2],
        ]])->assertOk()->assertJsonPath('expedition.upgradePoints', 0);

        $ship->refresh();
        $this->assertSame(2, $ship->hull_level);
        $this->assertSame($ship->maxHull() - 30, $ship->hull);
        $this->assertSame($enhancement + 1, $ship->weapon_enhancement);
        $this->assertSame(3, $weapon->refresh()->enhancement);
    }

    public function test_invalid_upgrade_batches_change_nothing(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 2]);
        [$first, $second] = $expedition->ships()->orderBy('position')->get()->all();
        $first->update(['sails' => ShipUpgrades::MAX_LEVEL - 1]);
        $weapon = $expedition->weapons()->create(['design_id' => 'mortar']);

        $this->postJson('/api/expedition/upgrades', ['allocations' => [
            ['shipId' => $second->id, 'upgrade' => 'rudder', 'amount' => 2],
            ['shipId' => $first->id, 'upgrade' => 'rudder', 'amount' => 1],
        ]])->assertUnprocessable()->assertJsonValidationErrors('allocations');
        $this->postJson('/api/expedition/upgrades', ['allocations' => [
            ['shipId' => $second->id, 'upgrade' => 'rudder', 'amount' => 1],
            ['shipId' => $first->id, 'upgrade' => 'sails', 'amount' => 1],
            ['shipId' => $first->id, 'upgrade' => 'sails', 'amount' => 1],
        ]])->assertUnprocessable()->assertJsonValidationErrors('allocations');
        $this->postJson('/api/expedition/upgrades', ['allocations' => [['weaponId' => $weapon->id, 'upgrade' => 'hull', 'amount' => 1]]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [['shipId' => $first->id, 'upgrade' => 'hull', 'amount' => 0]]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [['shipId' => $first->id, 'upgrade' => 'keel', 'amount' => 1]]])->assertUnprocessable();
        $first->update(['sunk' => true, 'position' => null]);
        $this->postJson('/api/expedition/upgrades', ['allocations' => [['shipId' => $first->id, 'upgrade' => 'hull', 'amount' => 1]]])->assertUnprocessable();

        $this->assertSame(2, $expedition->refresh()->upgrade_points);
        $this->assertSame(0, $second->refresh()->rudder);
        $this->assertSame(ShipUpgrades::MAX_LEVEL - 1, $first->refresh()->sails);
    }

    public function test_upgrades_cannot_be_applied_during_a_battle(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 1]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $this->postJson('/api/expedition/battle')->assertCreated();
        $ship = $expedition->ships()->where('position', 1)->sole();

        $this->postJson('/api/expedition/upgrades', ['allocations' => [['shipId' => $ship->id, 'upgrade' => 'hull', 'amount' => 1]]])
            ->assertUnprocessable()->assertJsonValidationErrors('expedition');
        $this->assertSame(1, $expedition->refresh()->upgrade_points);
    }

    public function test_a_new_expedition_starts_with_no_upgrade_points(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        Expedition::query()->sole()->update(['upgrade_points' => 4]);
        $this->deleteJson('/api/expedition')->assertOk();

        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated()->assertJsonPath('expedition.upgradePoints', 0);
    }

    public function test_upgrade_points_buy_voyage_stats_alongside_fleet_upgrades(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 6]);
        $ships = $expedition->ships()->orderBy('position')->get();
        $maxima = $ships->mapWithKeys(fn ($ship) => [$ship->id => $ship->maxHull()]);
        $ships->each(fn ($ship) => $ship->update(['hull' => $ship->maxHull() - 20]));

        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['hullPoints' => 2, 'attack' => 1]])
            ->assertOk()
            ->assertJsonPath('expedition.upgradePoints', 3)
            ->assertJsonPath('expedition.mastery.allocations.hullPoints', 2)
            ->assertJsonPath('expedition.mastery.bonuses.hullPoints', 10)
            ->assertJsonPath('expedition.mastery.caps.evasion', 70);

        foreach ($ships as $ship) {
            $ship->refresh();
            $this->assertSame($maxima[$ship->id] + 10, $ship->maxHull());
            $this->assertSame($ship->maxHull() - 20, $ship->hull);
        }

        $sails = $ships[0]->sails;
        $this->postJson('/api/expedition/upgrades', [
            'allocations' => [['shipId' => $ships[0]->id, 'upgrade' => 'sails', 'amount' => 1]],
            'statAllocations' => ['attack' => 2],
        ])->assertOk()->assertJsonPath('expedition.upgradePoints', 0)->assertJsonPath('expedition.mastery.allocations.attack', 3);
        $this->assertSame($sails + 1, $ships[0]->refresh()->sails);
    }

    public function test_windreaver_sails_without_gale_runner_on_its_first_appearance_only(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $weapons = new WeaponCatalog;

        foreach ([2 => ['Tradebreaker', 'The Windreaver'], 7 => ['Gale Runner', 'Tradebreaker', 'The Windreaver']] as $act => $names) {
            Battle::query()->delete();
            app(BeginExpeditionAct::class)->execute($expedition, $act);
            $node = $expedition->nodes()->where('act', $act)->where('type', ExpeditionNodeType::Boss->value)->sole();
            $node->update(['state' => ExpeditionNodeState::Active, 'contents' => ['bossId' => 'windreaver']]);
            $expedition->update(['current_node_key' => $node->key]);

            $state = app(StartExpeditionBattle::class)->execute($player)->battleState();
            $enemies = array_values($state->surviving(Side::Enemy));

            $this->assertSame($names, array_map(fn ($enemy) => $enemy->name, $enemies));
            $flagship = end($enemies);
            $this->assertSame([$flagship->id], array_keys($state->bossSkills));
            $this->assertSame('ride-the-winds', $state->bossSkills[$flagship->id][0]->id);
            $catalog = new ExpeditionCatalog;
            foreach ($enemies as $enemy) {
                $this->assertSame($catalog->enemyWeaponRarity($act), $weapons->find($enemy->weapon->designId)->rarity);
                $this->assertSame($catalog->enemyEnhancement($act), $enemy->weapon->enhancement);
            }
        }
    }

    public function test_voyage_elites_are_capped_at_the_maximum_level_without_changing_the_challenge(): void
    {
        $player = $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $challenges = new ChallengeCatalog;
        $captain = collect($challenges->all())->firstWhere('boss', true);
        $original = (new BuildChallengeFleet)->execute($captain);
        $this->assertSame(ChallengeCatalog::BOSS_LEVEL, end($original)->level);

        app(BeginExpeditionAct::class)->execute($expedition, 15);
        $node = $expedition->nodes()->where('act', 15)->where('layer', '>=', ExpeditionCatalog::REPAIR_LAYER)->firstOrFail();
        $node->update(['type' => ExpeditionNodeType::Elite, 'state' => ExpeditionNodeState::Active, 'contents' => ['captainId' => $captain->captainId]]);
        $expedition->update(['current_node_key' => $node->key]);

        $enemies = array_values(app(StartExpeditionBattle::class)->execute($player)->battleState()->surviving(Side::Enemy));

        $this->assertCount(count($original), $enemies);
        foreach ($enemies as $index => $enemy) {
            $this->assertSame(min($original[$index]->level, ExpeditionCatalog::ELITE_MAX_LEVEL), $enemy->level);
            $this->assertSame($original[$index]->weapon->targeting, $enemy->weapon->targeting);
            $this->assertSame(WeaponDesign::MAX_ENHANCEMENT, $enemy->weapon->enhancement);
            $this->assertGreaterThanOrEqual($original[$index]->stats->hullPoints, $enemy->stats->hullPoints);
        }
        $this->assertSame(ChallengeCatalog::BOSS_LEVEL, end($original)->level);
    }

    public function test_buying_hull_points_and_a_hull_level_together_preserves_damage(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('wolfpack'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 3]);
        $ships = $expedition->ships()->orderBy('position')->get();
        $target = $ships[0];
        $others = $ships->slice(1)->values();
        $others[0]->update(['sunk' => true, 'hull' => 0]);
        $target->update(['hull' => $target->maxHull() - 20]);
        $maxima = $ships->mapWithKeys(fn ($ship) => [$ship->id => $ship->maxHull()]);
        $hulls = $ships->mapWithKeys(fn ($ship) => [$ship->id => $ship->fresh()->hull]);
        $level = $target->hull_level;

        $this->postJson('/api/expedition/upgrades', [
            'allocations' => [['shipId' => $target->id, 'upgrade' => 'hull', 'amount' => 1], ['shipId' => $target->id, 'upgrade' => 'hull', 'amount' => 5]],
            'statAllocations' => ['hullPoints' => 2],
        ])->assertUnprocessable();
        $this->assertSame(3, $expedition->refresh()->upgrade_points);
        $this->assertSame($hulls[$target->id], $target->fresh()->hull);

        $this->postJson('/api/expedition/upgrades', [
            'allocations' => [['shipId' => $target->id, 'upgrade' => 'hull', 'amount' => 1]],
            'statAllocations' => ['hullPoints' => 2],
        ])->assertOk()->assertJsonPath('expedition.upgradePoints', 0);

        $target->refresh();
        $this->assertSame($level + 1, $target->hull_level);
        $this->assertGreaterThan($maxima[$target->id] + 10, $target->maxHull());
        $this->assertSame($target->maxHull() - 20, $target->hull);

        $afloat = $others[1]->refresh();
        $this->assertSame($maxima[$afloat->id] + 10, $afloat->maxHull());
        $this->assertSame($hulls[$afloat->id] + 10, $afloat->hull);

        $sunk = $others[0]->refresh();
        $this->assertTrue($sunk->sunk);
        $this->assertSame(0, $sunk->hull);
    }

    public function test_voyage_stats_are_limited_per_act(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 100, 'act' => 10]);
        $ship = $expedition->ships()->where('position', 1)->sole();

        $this->getJson('/api/expedition')->assertJsonPath('expedition.mastery.maxPointsPerStat', 20)
            ->assertJsonPath('expedition.mastery.nextPointsPerStat', 30)
            ->assertJsonPath('expedition.mastery.nextPointsAct', 11);

        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 21]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 15]])->assertOk();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 6]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', [
            'allocations' => [['shipId' => $ship->id, 'upgrade' => 'hull', 'amount' => 1]],
            'statAllocations' => ['defense' => 2, 'attack' => 6],
        ])->assertUnprocessable()->assertJsonValidationErrors('statAllocations');
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 5, 'defense' => 20]])
            ->assertOk()->assertJsonPath('expedition.mastery.allocations.attack', 20);

        $expedition->refresh();
        $this->assertSame(60, $expedition->upgrade_points);
        $this->assertSame(0, $ship->refresh()->hull_level);

        $expedition->update(['act' => 11]);
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 10]])
            ->assertOk()->assertJsonPath('expedition.mastery.allocations.attack', 30)
            ->assertJsonPath('expedition.mastery.maxPointsPerStat', 30);
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 1]])->assertUnprocessable();
        $this->assertSame(50, $expedition->refresh()->upgrade_points);
    }

    public function test_invalid_stat_purchases_change_nothing(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $expedition->update(['upgrade_points' => 2]);
        $ship = $expedition->ships()->where('position', 1)->sole();

        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 3]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', [
            'allocations' => [['shipId' => $ship->id, 'upgrade' => 'hull', 'amount' => 1]],
            'statAllocations' => ['attack' => 2],
        ])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['luck' => 1]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 0]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => -1]])->assertUnprocessable();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => []])->assertUnprocessable();

        $expedition->refresh();
        $this->assertSame(2, $expedition->upgrade_points);
        $this->assertSame(0, $expedition->mastery()->total());
        $this->assertSame(0, $ship->refresh()->hull_level);

        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $this->postJson('/api/expedition/battle')->assertCreated();
        $this->postJson('/api/expedition/upgrades', ['allocations' => [], 'statAllocations' => ['attack' => 1]])
            ->assertUnprocessable()->assertJsonValidationErrors('expedition');
        $this->assertSame(2, $expedition->refresh()->upgrade_points);
    }

    public function test_voyage_stats_reach_player_combatants_only_and_respect_caps(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $before = $this->getJson('/api/expedition')->json('expedition.ships.0.stats');
        $expedition->update(['mastery_allocations' => ['attack' => 4, 'evasion' => 100]]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();

        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');

        $battle = $this->getJson("/api/battles/{$battleId}")->assertOk();
        $this->assertSame($before['attack'] + 4, $battle->json('combatants.0.stats.attack'));
        $this->assertSame(70, $battle->json('combatants.0.stats.evasion'));
        $enemy = collect($battle->json('combatants'))->firstWhere('side', 'enemy');
        $this->assertLessThan(50, $enemy['stats']['evasion']);
    }

    public function test_voyage_stats_raise_repairs_and_reset_with_a_new_voyage(): void
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        $ship = $expedition->ships()->where('position', 1)->sole();
        $base = $ship->maxHull();
        $expedition->update(['mastery_allocations' => ['hullPoints' => 4]]);
        $ship->update(['hull' => $base + 19]);
        $node = $expedition->nodes()->where('key', 'l0r0')->sole();
        $node->update(['type' => ExpeditionNodeType::Repair, 'state' => ExpeditionNodeState::Active]);
        $expedition->update(['current_node_key' => 'l0r0']);

        $this->postJson('/api/expedition/harbor', ['shipId' => $ship->id])->assertOk()
            ->assertJsonPath('expedition.ships.0.maxHull', $base + 20);
        $this->assertSame($base + 20, $ship->refresh()->hull);

        $this->deleteJson('/api/expedition')->assertOk();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated()
            ->assertJsonPath('expedition.mastery.allocations.hullPoints', 0);
    }

    private function clearActAt(Player $player, int $act, int $level): array
    {
        $before = [$player->level, $player->experience];
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $expedition = Expedition::query()->sole();
        app(BeginExpeditionAct::class)->execute($expedition, $act);
        $expedition->update(['level' => $level, 'upgrade_points' => 0]);
        $nodes = $expedition->nodes()->where('act', $act);
        $track = [];
        $snapshot = function () use ($expedition, &$track) {
            $expedition->refresh();
            array_push($track, $expedition->level, $expedition->upgrade_points);
        };

        (clone $nodes)->where('key', 'l0r0')->update(['type' => ExpeditionNodeType::Elite->value]);
        $this->postJson('/api/expedition/nodes/l0r0')->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $this->assertSame($expedition->refresh()->level, Battle::query()->findOrFail($battleId)->combatants()->where('combatant_key', 'p1')->sole()->snapshot['level']);
        $this->winBattle($battleId);
        $snapshot();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();

        $treasure = $expedition->refresh()->currentNode()->next_keys[0];
        (clone $nodes)->where('key', $treasure)->update(['type' => ExpeditionNodeType::Treasure->value]);
        $this->postJson("/api/expedition/nodes/{$treasure}")->assertOk();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
        $snapshot();

        $boss = $expedition->refresh()->currentNode()->next_keys[0];
        (clone $nodes)->where('key', $boss)->update(['type' => ExpeditionNodeType::Boss->value]);
        $this->postJson("/api/expedition/nodes/{$boss}")->assertOk();
        $battleId = $this->postJson('/api/expedition/battle')->assertCreated()->json('battleId');
        $combatants = Battle::query()->findOrFail($battleId)->combatants()->get();
        $flagship = $combatants->where('side', Side::Enemy)->max(fn ($c) => $c->snapshot['level']);
        $this->assertSame((new ExpeditionCatalog)->bossLevel($act), $flagship);
        foreach ($combatants->where('side', Side::Player) as $ship) {
            $this->assertSame(0, LevelGap::excess($ship->snapshot['level'], $flagship));
            $this->assertSame(0, LevelGap::excess($flagship, $ship->snapshot['level']));
        }
        $this->winBattle($battleId);
        $snapshot();
        $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
        $snapshot();

        $this->assertSame($act + 1, $expedition->refresh()->act);
        $this->assertSame($before, [$player->refresh()->level, $player->experience]);

        return $track;
    }

    private function sailActs(array $route, int $acts): array
    {
        $this->onboardPlayer();
        $this->postJson('/api/expedition', $this->fleet('line-of-battle'))->assertCreated();
        $catalog = new ExpeditionCatalog;
        $results = [];

        for ($act = 1; $act <= $acts; $act++) {
            $expedition = Expedition::query()->sole();
            foreach ($route as $layer => $type) {
                $node = $expedition->nodes()->where('act', $act)->where('layer', $layer)->firstOrFail();
                $node->update(['type' => $type->value]);
                $node->refresh();
                if ($type->isBattle()) {
                    $expedition->gainLevels($type === ExpeditionNodeType::Battle ? ExpeditionCatalog::LEVELS_PER_BATTLE : ExpeditionCatalog::LEVELS_PER_ELITE);
                }
                $expedition->completeNode($node);
            }
            $atBoss = $expedition->refresh()->level;
            $boss = $expedition->nodes()->where('act', $act)->where('type', ExpeditionNodeType::Boss->value)->firstOrFail();
            $boss->update(['state' => ExpeditionNodeState::Active, 'offer' => ['choices' => [], 'resolved' => false]]);
            $expedition->update(['current_node_key' => $boss->key]);
            $expedition->gainLevels(ExpeditionCatalog::LEVELS_PER_ELITE);
            $this->postJson('/api/expedition/offer', ['choiceId' => null])->assertOk();
            $results[] = [$act, $atBoss, $catalog->bossLevel($act), Expedition::query()->sole()->level];
        }

        return $results;
    }

    private function fleet(string $name): array
    {
        return match ($name) {
            'line-of-battle' => $this->custom([['brig', 'standard-cannon', ['weapon-enhancement' => 2, 'sails' => 1]], ['galleon', 'bombard', ['weapon-enhancement' => 2, 'armor-plating' => 1]]]),
            'skirmishers' => $this->custom([['sloop', 'long-gun', ['rudder' => 2, 'weapon-enhancement' => 1]], ['sloop', 'long-gun', ['rudder' => 2, 'weapon-enhancement' => 1]]], 'evasive-maneuver'),
            'privateers' => $this->custom([['sloop', 'long-gun', ['rudder' => 2, 'weapon-enhancement' => 1]], ['brig', 'twin-cannon', ['weapon-enhancement' => 2, 'sails' => 1]]], 'expose-weakness'),
            'broadsiders' => $this->custom([['brig', 'volley-cannon', ['weapon-enhancement' => 2, 'sails' => 1]], ['brig', 'scatter-cannon', ['weapon-enhancement' => 2, 'sails' => 1]]], 'full-broadside'),
            'ironclads' => $this->custom([['frigate', 'carronade', ['armor-plating' => 2, 'sails' => 1]], ['frigate', 'carronade', ['armor-plating' => 2, 'sails' => 1]]], 'defensive-formation'),
            'wolfpack' => $this->custom([['sloop', 'swivel-gun', ['weapon-enhancement' => 2]], ['brig', 'standard-cannon', ['weapon-enhancement' => 2]], ['brig', 'standard-cannon', ['weapon-enhancement' => 2]]], 'rally-the-fleet'),
        };
    }

    private function custom(array $ships, string $skillId = 'full-broadside'): array
    {
        $empty = ['hull' => 0, 'armor-plating' => 0, 'rudder' => 0, 'sails' => 0, 'bulkheads' => 0, 'weapon-enhancement' => 0];

        return [
            'ships' => array_map(fn (array $ship) => ['shipType' => $ship[0], 'weaponDesignId' => $ship[1], 'upgrades' => [...$empty, ...$ship[2]]], $ships),
            'skillId' => $skillId,
        ];
    }

    private function onboardPlayer(string $name = 'Voyager'): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => $name, 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();

        return Player::query()->where('name', $name)->sole();
    }

    private function offerOn(Expedition $expedition, array $choices): ExpeditionNode
    {
        $node = $expedition->nodes()->where('key', 'l0r0')->sole();
        $node->update(['state' => ExpeditionNodeState::Active, 'offer' => ['choices' => $choices, 'resolved' => false]]);
        $expedition->update(['current_node_key' => 'l0r0']);

        return $node;
    }

    private function node(array $state, string $key): array
    {
        return collect($state['expedition']['nodes'])->firstWhere('key', $key);
    }

    private function act(int $battleId, string $type): TestResponse
    {
        $battle = Battle::query()->findOrFail($battleId);

        return $this->postJson("/api/battles/{$battleId}/actions", [
            'version' => $battle->version,
            'clientActionId' => uniqid(),
            'type' => $type,
            'targets' => [],
            'afterSequence' => 0,
        ]);
    }

    private function winBattle(int $battleId): void
    {
        $battle = Battle::query()->findOrFail($battleId);
        $state = $battle->battleState();
        $target = $state->surviving(Side::Enemy)[0]->id;
        foreach ($state->surviving(Side::Enemy) as $enemy) {
            $state->hull[$enemy->id] = $enemy->id === $target ? 1 : 0;
        }
        $state->queue = array_values(array_filter($state->queue, fn (string $id) => $state->afloat($id)));
        $battle->update(['state' => $state->toArray()]);
        foreach ($state->hull as $key => $value) {
            $battle->combatants()->where('combatant_key', $key)->update(['hull' => $value]);
        }

        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer(FixedRolls::hits())));
        $guard = 0;
        while (Battle::query()->findOrFail($battleId)->isActive() && $guard++ < 20) {
            $current = Battle::query()->findOrFail($battleId);
            $live = $current->battleState();
            $needed = app(CombatEngine::class)->attackTargetsToSelect($live, $live->active());
            $this->postJson("/api/battles/{$battleId}/actions", [
                'version' => $current->version,
                'clientActionId' => uniqid(),
                'type' => 'attack',
                'targets' => $needed === 0 ? [] : [$target],
                'afterSequence' => 0,
            ])->assertOk();
        }
        $this->assertSame('victory', Battle::query()->findOrFail($battleId)->outcome->value);
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer(FixedRolls::misses())));
    }
}
