<?php

namespace Tests\Feature;

use App\Actions\StartBattle;
use App\Actions\SubmitBattleAction;
use App\Catalogs\MissionCatalog;
use App\Combat\BattleOutcome;
use App\Combat\CombatAction;
use App\Combat\CombatEngine;
use App\Combat\CombatEventType;
use App\Combat\Side;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Models\Battle;
use App\Models\BattleEvent;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Random\Randomizer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\FixedRolls;
use Tests\TestCase;

class BattlePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private const MISSION = 'beacon-roads-battle';

    protected function setUp(): void
    {
        parent::setUp();

        // Every shot misses, so no battle ends on its own; tests that need hits switch engines.
        $this->useEngine(hit: false);
    }

    private function useEngine(bool $hit): void
    {
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer($hit ? FixedRolls::hits() : FixedRolls::misses())));
    }

    public function test_starting_a_battle_snapshots_both_fleets_and_records_the_opening(): void
    {
        $player = $this->onboardPlayer();

        $battle = $this->start($player);

        $this->assertTrue($battle->isActive());
        $this->assertSame($player->id, $battle->active_player_id);
        $this->assertSame(1, $battle->version);
        $this->assertSame(CombatEngine::RULES_VERSION, $battle->rules_version);

        $ship = $player->ships()->sole();
        $combatant = $battle->combatants()->where('side', Side::Player->value)->sole();
        $this->assertSame('p1', $combatant->combatant_key);
        $this->assertSame($ship->id, $combatant->owned_ship_id);
        $this->assertSame($ship->name, $combatant->snapshot['name']);
        $this->assertGreaterThanOrEqual(1, $battle->combatants()->where('side', Side::Enemy->value)->count());

        $events = $battle->events;
        $this->assertSame(range(1, $events->count()), $events->pluck('sequence')->all());
        $this->assertSame(CombatEventType::BattleStarted, $events->first()->type);
        $this->assertNull($events->first()->battle_action_id);

        // Enemies faster than the player fleet have already acted; now a player ship is up.
        $this->assertSame(Side::Player, $battle->battleState()->active()->side);
        $this->assertSame($battle->actions()->count(), $battle->actions()->where('side', Side::Enemy->value)->count());
    }

    public function test_a_player_has_at_most_one_active_battle(): void
    {
        $player = $this->onboardPlayer();
        $this->start($player);
        $fleet = $player->fleets()->create(['name' => 'Fleet 2']);

        $this->expectException(ValidationException::class);
        app(StartBattle::class)->execute($player, $fleet->id, self::MISSION);
    }

    public function test_actions_are_persisted_and_the_battle_resumes_from_storage(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);
        $before = $battle->events()->count();

        $battle = $this->submit($player, $battle, CombatAction::defend(), 'a1');

        $this->assertSame(2, $battle->version);
        $playerAction = $battle->actions()->where('client_action_id', 'a1')->sole();
        $this->assertSame(Side::Player, $playerAction->side);
        $this->assertSame('p1', $playerAction->combatant_key);
        $this->assertGreaterThan($before, $battle->events()->count());
        $this->assertSame(range(1, $battle->events()->count()), $battle->events()->pluck('sequence')->all());

        // Hull values mirror the stored engine state.
        $state = Battle::findOrFail($battle->id)->battleState();
        foreach ($battle->combatants as $combatant) {
            $this->assertSame($state->hull[$combatant->combatant_key], $combatant->hull);
        }
    }

    public function test_a_repeated_client_action_id_is_not_applied_twice(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);

        $first = $this->submit($player, $battle, CombatAction::defend(), 'same');
        $actions = $first->actions()->count();
        $repeat = app(SubmitBattleAction::class)->execute($player, $battle->id, $battle->version, 'same', CombatAction::defend());

        $this->assertSame($first->version, $repeat->version);
        $this->assertSame($actions, $repeat->actions()->count());
    }

    public function test_a_stale_version_is_a_conflict(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);
        $this->submit($player, $battle, CombatAction::defend(), 'a1');

        $this->expectException(ConflictHttpException::class);
        app(SubmitBattleAction::class)->execute($player, $battle->id, $battle->version, 'a2', CombatAction::defend());
    }

    public function test_an_invalid_action_changes_nothing(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);

        try {
            $this->submit($player, $battle, CombatAction::attack(['p1']), 'bad');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('action', $exception->errors());
        }

        $this->assertSame(1, $battle->refresh()->version);
        $this->assertFalse($battle->actions()->where('client_action_id', 'bad')->exists());
    }

    public function test_battles_are_scoped_to_their_player(): void
    {
        $owner = $this->onboardPlayer();
        $battle = $this->start($owner);
        $intruder = $this->onboardPlayer('Other Captain');

        $this->expectException(ModelNotFoundException::class);
        $this->submit($intruder, $battle, CombatAction::escape(), 'x');
    }

    public function test_escape_finalizes_once(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->submit($player, $this->start($player), CombatAction::escape(), 's1');

        $this->assertFalse($battle->isActive());
        $this->assertSame(BattleOutcome::Escaped, $battle->outcome);
        $this->assertNotNull($battle->finished_at);
        $this->assertSame(0, $battle->repair_cost, 'a surviving ship needs no repair');
        $this->assertSame(1, $player->refresh()->current_day, 'escaping does not advance the day');
        $this->assertSame(CombatEventType::BattleEnded, $battle->events()->get()->last()->type);
        $this->assertSame([0, 0, 0], [$battle->xp_reward, $battle->gold_reward, $battle->levels_gained], 'escape earns nothing');

        $this->expectException(ConflictHttpException::class);
        $this->submit($player, $battle, CombatAction::defend(), 's2');
    }

    public function test_victory_pays_the_mission_rewards_once(): void
    {
        $player = $this->onboardPlayer();
        $player->update(['experience' => 250]);
        $gold = $player->gold;
        $battle = $this->start($player);
        // A rival fleet, not the rare double-paying Dreadtide Legion the roller can pick.
        $this->setEnemyFaction($battle, ShipFaction::RoyalLionArmada->rivals()[0]);
        $this->leaveOneEnemyAt($battle, 1);
        $this->useEngine(hit: true);

        $battle = $this->submit($player, $battle, CombatAction::attack(['e1']), 'win');

        $mission = (new MissionCatalog)->find(self::MISSION);
        $this->assertSame(BattleOutcome::Victory, $battle->outcome);
        $xp = $mission->victoryXp($battle->enemyLevels());
        $this->assertSame($xp, $battle->xp_reward);
        $this->assertSame($mission->victoryGold($battle->enemyLevels()), $battle->gold_reward);
        $this->assertSame(1, $battle->levels_gained);
        $player->refresh();
        $this->assertSame($gold + $mission->victoryGold($battle->enemyLevels()), $player->gold);
        // 250 + at least 100 XP covers the 300 XP from level 1 to 2.
        $this->assertSame([2, 250 + $xp - 300], [$player->level, $player->experience]);

        $this->assertSame(2, $player->current_day);

        // The repeated submission returns the finished battle without paying again.
        app(SubmitBattleAction::class)->execute($player, $battle->id, $battle->version - 1, 'win', CombatAction::attack(['e1']));
        $this->assertSame($gold + $mission->victoryGold($battle->enemyLevels()), $player->refresh()->gold);
        $this->assertSame(2, $player->current_day);
    }

    public function test_victory_over_the_dreadtide_legion_pays_double(): void
    {
        $player = $this->onboardPlayer();
        $gold = $player->gold;
        $battle = $this->start($player);
        $this->setEnemyFaction($battle, ShipFaction::DreadtideLegion);
        $this->leaveOneEnemyAt($battle, 1);
        $this->useEngine(hit: true);

        $battle = $this->submit($player, $battle, CombatAction::attack(['e1']), 'win');

        $mission = (new MissionCatalog)->find(self::MISSION);
        $this->assertSame($mission->victoryXp($battle->enemyLevels()) * 2, $battle->xp_reward);
        $this->assertSame($mission->victoryGold($battle->enemyLevels()) * 2, $battle->gold_reward);
        $this->assertSame($gold + $battle->gold_reward, $player->refresh()->gold);
    }

    public function test_a_defeat_restores_sunk_ships_for_a_repair_fee_and_advances_the_day(): void
    {
        $player = $this->onboardPlayer();
        $gold = $player->gold;
        $battle = $this->start($player);
        $this->setPlayerHull($battle, 1);
        $this->useEngine(hit: true);

        $battle = $this->submit($player, $battle, CombatAction::defend(), 'd1');

        $this->assertSame(BattleOutcome::Defeat, $battle->outcome);
        $this->assertSame(ShipType::Sloop->repairCost(), $battle->repair_cost);
        $player->refresh();
        $this->assertSame($gold - ShipType::Sloop->repairCost(), $player->gold);
        $this->assertSame(2, $player->current_day);
        $this->getJson("/api/battles/{$battle->id}")->assertOk()->assertJsonPath('repairCost', ShipType::Sloop->repairCost());

        $ship = $player->ships()->sole();
        $player->update(['gold' => 1_000_000]);
        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])->assertOk();
        $this->useEngine(hit: false);
        $this->assertTrue($this->start($player)->isActive());
    }

    public function test_repairs_take_at_most_the_gold_on_hand(): void
    {
        foreach ([[200, 200], [0, 0]] as $index => [$balance, $charged]) {
            $player = $this->onboardPlayer("Broke Captain {$index}");
            $player->update(['gold' => $balance]);
            $this->useEngine(hit: false);
            $battle = $this->start($player);
            $this->setPlayerHull($battle, 1);
            $this->useEngine(hit: true);

            $battle = $this->submit($player, $battle, CombatAction::defend(), 'd1');

            $this->assertSame($charged, $battle->repair_cost);
            $this->assertSame([0, 2], [$player->refresh()->gold, $player->current_day]);
        }
    }

    public function test_escaping_still_pays_for_ships_already_sunk(): void
    {
        $player = $this->onboardPlayer();
        $gold = $player->gold;
        $weapon = $player->weapons()->create(['design_id' => 'standard-cannon']);
        $brig = $player->ships()->create(['design_id' => 'royal-lion-armada-brig', 'name' => 'Brig', 'owned_weapon_id' => $weapon->id, 'completes_on_day' => 1]);
        $player->fleets()->sole()->slots()->create(['owned_ship_id' => $brig->id, 'position' => 2]);
        $battle = $this->start($player);
        $state = $battle->battleState();
        $sunk = $state->queue[0] === 'p1' ? 'p2' : 'p1';
        $state->hull[$sunk] = 0;
        $state->queue = array_values(array_diff($state->queue, [$sunk]));
        $battle->update(['state' => $state->toArray()]);
        $battle->combatants()->where('combatant_key', $sunk)->update(['hull' => 0]);

        $battle = $this->submit($player, $battle, CombatAction::escape(), 'run');

        $cost = $sunk === 'p1' ? ShipType::Sloop->repairCost() : ShipType::Brig->repairCost();
        $this->assertSame(BattleOutcome::Escaped, $battle->outcome);
        $this->assertSame($cost, $battle->repair_cost);
        $this->assertSame([$gold - $cost, 1], [$player->refresh()->gold, $player->current_day]);
    }

    public function test_the_round_limit_advances_the_day(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);
        $state = $battle->battleState();
        $state->round = CombatEngine::MAX_ROUNDS;
        $state->queue = ['p1'];
        $battle->update(['state' => $state->toArray()]);

        $battle = $this->submit($player, $battle, CombatAction::defend(), 'last');

        $this->assertSame(BattleOutcome::RoundLimit, $battle->outcome);
        $this->assertSame(2, $player->refresh()->current_day);
    }

    public function test_advancing_the_day_settles_every_salvage_due_once(): void
    {
        $player = $this->onboardPlayer();
        $player->update(['current_day' => 3]);
        $skiff = $player->salvageShips()->sole();
        $schooner = $player->salvageShips()->create(['size' => 'medium', 'completes_on_day' => 1]);
        $merchantman = $player->salvageShips()->create(['size' => 'large', 'completes_on_day' => 1]);
        $player->salvageDispatches()->create(['salvage_ship_id' => $skiff->id, 'mission_id' => 'beacon-roads-salvage', 'days' => 2, 'gold' => 6_000, 'completes_on_day' => 4]);
        $player->salvageDispatches()->create(['salvage_ship_id' => $schooner->id, 'mission_id' => 'longwake-reach-salvage', 'days' => 2, 'gold' => 9_000, 'completes_on_day' => 3]);
        $player->salvageDispatches()->create(['salvage_ship_id' => $merchantman->id, 'mission_id' => 'whitecap-banks-salvage', 'days' => 4, 'gold' => 12_000, 'completes_on_day' => 5]);
        $gold = $player->gold;

        $battle = $this->submit($player, $this->start($player), CombatAction::escape(), 'run');
        $this->assertSame([$gold, 3, 3], [$player->refresh()->gold, $player->current_day, $player->salvageDispatches()->count()]);

        $battle = $this->start($player);
        $state = $battle->battleState();
        $state->round = CombatEngine::MAX_ROUNDS;
        $state->queue = ['p1'];
        $battle->update(['state' => $state->toArray()]);
        $battle = $this->submit($player, $battle, CombatAction::defend(), 'last');
        app(SubmitBattleAction::class)->execute($player, $battle->id, $battle->version - 1, 'last', CombatAction::defend());

        $this->assertSame([$gold + 15_000, 4], [$player->refresh()->gold, $player->current_day]);
        $this->assertSame([$merchantman->id], $player->salvageDispatches()->pluck('salvage_ship_id')->all());
    }

    public function test_the_battle_fleet_its_ships_and_skill_loadouts_are_locked_until_the_battle_ends(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->start($player);
        $fleet = $player->fleets()->sole();
        $ship = $player->ships()->sole();

        $this->putJson("/api/fleets/{$fleet->id}", ['name' => 'Renamed', 'shipIds' => [$ship->id]])->assertUnprocessable();
        $this->deleteJson("/api/fleets/{$fleet->id}")->assertUnprocessable();
        $this->postJson("/api/ships/{$ship->id}/upgrades", ['part' => 'hull'])->assertUnprocessable()->assertJsonValidationErrors('part');
        $this->postJson("/api/weapons/{$ship->owned_weapon_id}/enhancements")->assertUnprocessable()->assertJsonValidationErrors('weapon');
        $this->putJson('/api/skill-loadouts/1', ['name' => 'Loadout 1', 'skillIds' => []])->assertUnprocessable()->assertJsonValidationErrors('skillIds');
        $this->putJson('/api/skill-loadouts/active', ['position' => 2])->assertUnprocessable()->assertJsonValidationErrors('position');

        $this->submit($player, $battle, CombatAction::escape(), 'end');

        $this->putJson('/api/skill-loadouts/active', ['position' => 2])->assertSuccessful();
        $this->putJson("/api/fleets/{$fleet->id}", ['name' => 'Renamed', 'shipIds' => [$ship->id]])->assertSuccessful();
    }

    public function test_events_reference_their_actions(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->submit($player, $this->start($player), CombatAction::defend(), 'a1');
        $action = $battle->actions()->where('client_action_id', 'a1')->sole();

        $types = BattleEvent::query()->where('battle_action_id', $action->id)->orderBy('sequence')->pluck('type')->all();

        $this->assertSame(CombatEventType::ShipDefended, $types[0]);
    }

    private function onboardPlayer(string $name = 'Battle Captain'): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => $name, 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();

        return Player::query()->where('name', $name)->sole();
    }

    private function start(Player $player): Battle
    {
        return app(StartBattle::class)->execute($player, $player->fleets()->sole()->id, self::MISSION);
    }

    private function submit(Player $player, Battle $battle, CombatAction $action, string $clientActionId): Battle
    {
        return app(SubmitBattleAction::class)->execute($player, $battle->id, $battle->refresh()->version, $clientActionId, $action);
    }

    /** Makes every enemy ship a design of the given faction, so rewards do not depend on the faction the roller picked. */
    private function setEnemyFaction(Battle $battle, ShipFaction $faction): void
    {
        $battle->combatants()->where('side', Side::Enemy->value)->get()->each(function ($enemy) use ($faction): void {
            $enemy->update(['snapshot' => [...$enemy->snapshot, 'designId' => $faction->value.'-'.$enemy->snapshot['shipType']]]);
        });
    }

    /** Sinks every enemy but e1 and leaves e1 at the given hull, as if earlier rounds had played out. */
    private function leaveOneEnemyAt(Battle $battle, int $hull): void
    {
        $state = $battle->battleState();
        foreach ($state->surviving(Side::Enemy) as $enemy) {
            $state->hull[$enemy->id] = $enemy->id === 'e1' ? $hull : 0;
        }
        $state->queue = array_values(array_filter($state->queue, fn (string $id) => $state->afloat($id)));
        $battle->update(['state' => $state->toArray()]);
        foreach ($state->hull as $key => $value) {
            $battle->combatants()->where('combatant_key', $key)->update(['hull' => $value]);
        }
    }

    private function setPlayerHull(Battle $battle, int $hull): void
    {
        $state = $battle->battleState();
        $state->hull['p1'] = $hull;
        $battle->update(['state' => $state->toArray()]);
        $battle->combatants()->where('combatant_key', 'p1')->update(['hull' => $hull]);
    }

    private function assertThrowsValidation(callable $action, string $field): void
    {
        try {
            $action();
            $this->fail("Expected a validation error on {$field}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
