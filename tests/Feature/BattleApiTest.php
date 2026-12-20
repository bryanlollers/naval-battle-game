<?php

namespace Tests\Feature;

use App\Combat\CombatEngine;
use App\Models\Battle;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Random\Randomizer;
use Tests\FixedRolls;
use Tests\TestCase;

class BattleApiTest extends TestCase
{
    use RefreshDatabase;

    private const MISSION = 'beacon-roads-battle';

    protected function setUp(): void
    {
        parent::setUp();

        // Every shot misses, so no battle ends on its own.
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer(FixedRolls::misses())));
    }

    public function test_starting_a_battle_returns_the_state_and_every_event(): void
    {
        $player = $this->onboardPlayer();
        $fleet = $player->fleets()->sole();

        $response = $this->postJson('/api/battles', ['fleetId' => $fleet->id, 'missionId' => self::MISSION])->assertCreated()
            ->assertJsonPath('missionId', self::MISSION)
            ->assertJsonPath('seaId', 'lantern-sea')
            ->assertJsonPath('fleetId', $fleet->id)
            ->assertJsonPath('version', 1)
            ->assertJsonPath('round', 1)
            ->assertJsonPath('maxRounds', 50)
            ->assertJsonPath('outcome', null)
            ->assertJsonPath('combatants.0.id', 'p1')
            ->assertJsonPath('combatants.0.side', 'player')
            ->assertJsonPath('combatants.0.shipId', $player->ships()->sole()->id)
            ->assertJsonPath('events.0.sequence', 1)
            ->assertJsonPath('events.0.type', 'battle_started')
            ->assertJsonPath('skills', [['id' => 'royal-command', 'used' => false, 'blocker' => null]])
            ->assertJsonPath('controls.attackTargets', 1)
            ->assertJsonPath('controls.skillUsedThisTurn', false)
            ->assertJsonPath('repairCost', 0);

        $this->assertSame('p1', $response->json('activeCombatantId'));
        $this->assertSame(count($response->json('events')), $response->json('lastSequence'));
        $this->assertSame($response->json('combatants.0.maxHull'), $response->json('combatants.0.hull'));
    }

    public function test_combatants_report_the_level_gap_modifiers_of_their_attacks(): void
    {
        $player = $this->onboardPlayer();
        $battle = Battle::query()->findOrFail($this->startBattle($player)['id']);

        // Snapshot levels decide the penalties: the player's fleet trails the first enemy by 8 levels.
        $state = $battle->state;
        foreach ($state['combatants'] as &$combatant) {
            $combatant['level'] = $combatant['side'] === 'player' ? 2 : ($combatant['id'] === 'e1' ? 10 : 2);
        }
        $battle->update(['state' => $state]);

        $response = $this->getJson("/api/battles/{$battle->id}")->assertOk()
            ->assertJsonPath('combatants.0.level', 2)
            ->assertJsonPath('combatants.0.levelModifiers.e1', ['accuracy' => -15, 'damage' => -25]);

        $this->assertArrayNotHasKey('e2', $response->json('combatants.0.levelModifiers'));
        foreach ($response->json('combatants') as $combatant) {
            if ($combatant['id'] === 'e1') {
                $this->assertSame(['accuracy' => 15, 'damage' => 25], $combatant['levelModifiers'][$response->json('combatants.0.id')]);
            }
        }
    }

    public function test_starting_a_battle_validates_input(): void
    {
        $player = $this->onboardPlayer();
        $fleet = $player->fleets()->sole()->id;

        $this->postJson('/api/battles', [])->assertUnprocessable()->assertJsonValidationErrors(['fleetId', 'missionId']);
        $this->postJson('/api/battles', ['fleetId' => $fleet, 'missionId' => 'beacon-roads-salvage'])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->postJson('/api/battles', ['fleetId' => 999_999, 'missionId' => self::MISSION])->assertNotFound();

        $this->postJson('/api/battles', ['fleetId' => $fleet, 'missionId' => self::MISSION])->assertCreated();
        $this->postJson('/api/battles', ['fleetId' => $fleet, 'missionId' => self::MISSION])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
    }

    public function test_the_active_battle_can_be_resumed(): void
    {
        $player = $this->onboardPlayer();
        $this->getJson('/api/battles/active')->assertOk()->assertJsonPath('battle', null);

        $started = $this->startBattle($player);

        $resumed = $this->getJson('/api/battles/active')->assertOk()->assertJsonPath('battle.id', $started['id'])->json('battle');
        $this->assertSame($started['events'], $resumed['events']);
        $this->assertSame($started['combatants'], $resumed['combatants']);

        $this->getJson("/api/battles/active?afterSequence={$started['lastSequence']}")->assertOk()->assertJsonPath('battle.events', []);
        $this->getJson('/api/battles/active?afterSequence=-1')->assertUnprocessable();
    }

    public function test_submitting_an_action_returns_only_new_events(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->startBattle($player);

        $response = $this->postJson("/api/battles/{$battle['id']}/actions", $this->action($battle, 'defend', 'a1'))->assertOk()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('events.0.sequence', $battle['lastSequence'] + 1)
            ->assertJsonPath('events.0.type', 'ship_defended');

        // A repeat of the same submission is not applied again and returns the same result.
        $this->postJson("/api/battles/{$battle['id']}/actions", $this->action($battle, 'defend', 'a1'))->assertOk()
            ->assertJsonPath('version', 2)
            ->assertJsonPath('events', $response->json('events'));
    }

    public function test_submissions_are_validated(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->startBattle($player);
        $url = "/api/battles/{$battle['id']}/actions";

        $this->postJson($url, [])->assertUnprocessable()
            ->assertJsonValidationErrors(['version', 'clientActionId', 'type', 'targets', 'afterSequence']);
        $this->postJson($url, $this->action($battle, 'fly', 'x'))->assertUnprocessable()->assertJsonValidationErrors('type');
        $this->postJson($url, $this->action($battle, 'skill', 'x'))->assertUnprocessable()->assertJsonValidationErrors('skillId');
        $this->postJson($url, [...$this->action($battle, 'defend', 'x'), 'skillId' => 'deadeye'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');

        // Rules the engine enforces.
        $this->postJson($url, $this->action($battle, 'attack', 'x', ['p1']))->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson($url, $this->action($battle, 'skill', 'x', [], 'deadeye'))->assertUnprocessable()->assertJsonValidationErrors('action');

        // A stale version is a conflict.
        $this->postJson($url, [...$this->action($battle, 'defend', 'y'), 'version' => 0])->assertConflict();
        $this->assertSame(1, Battle::findOrFail($battle['id'])->version);
    }

    public function test_the_faction_skill_joins_the_active_preset_in_battle(): void
    {
        $player = $this->onboardPlayer();
        foreach (['deadeye', 'full-broadside', 'evasive-maneuver'] as $skillId) {
            $player->skillResearch()->create(['skill_id' => $skillId, 'completes_on_day' => 1]);
        }
        $player->skillLoadouts()->where('position', 1)->update(['skill_ids' => ['deadeye', 'full-broadside', 'evasive-maneuver']]);

        $battle = $this->startBattle($player);
        $this->assertSame(['royal-command', 'deadeye', 'full-broadside', 'evasive-maneuver'], array_column($battle['skills'], 'id'));
        $this->assertSame(['deadeye', 'full-broadside', 'evasive-maneuver'], $player->skillLoadouts()->where('position', 1)->sole()->skill_ids);

        // The faction skill activates under the ordinary rules: one skill per turn, once per battle.
        $url = "/api/battles/{$battle['id']}/actions";
        $after = $this->postJson($url, $this->action($battle, 'skill', 's1', [], 'royal-command'))->assertOk()->json();
        $this->assertTrue(collect($after['skills'])->firstWhere('id', 'royal-command')['used']);
        $this->postJson($url, $this->action($after, 'skill', 's2', [], 'deadeye'))->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_an_empty_preset_still_carries_the_faction_skill(): void
    {
        $player = $this->onboardPlayer();
        $player->update(['active_skill_loadout' => 3]);

        $this->assertSame(['royal-command'], array_column($this->startBattle($player)['skills'], 'id'));
    }

    public function test_escape_returns_the_finalized_result(): void
    {
        $player = $this->onboardPlayer();
        $battle = $this->startBattle($player);

        $this->postJson("/api/battles/{$battle['id']}/actions", $this->action($battle, 'escape', 's1'))->assertOk()
            ->assertJsonPath('outcome', 'escaped')
            ->assertJsonPath('activeCombatantId', null)
            ->assertJsonPath('controls', null)
            ->assertJsonPath('repairCost', 0)
            ->assertJsonPath('events.0.type', 'battle_ended');

        $this->getJson('/api/battles/active')->assertOk()->assertJsonPath('battle', null);
        $this->getJson("/api/battles/{$battle['id']}")->assertOk()->assertJsonPath('outcome', 'escaped');
        $this->postJson("/api/battles/{$battle['id']}/actions", [...$this->action($battle, 'defend', 's2'), 'version' => 2])->assertConflict();
    }

    public function test_battles_are_private_to_their_player(): void
    {
        $owner = $this->onboardPlayer();
        $battle = $this->startBattle($owner);

        $this->onboardPlayer('Other Captain');

        $this->getJson("/api/battles/{$battle['id']}")->assertNotFound();
        $this->postJson("/api/battles/{$battle['id']}/actions", $this->action($battle, 'escape', 'x'))->assertNotFound();
        $this->getJson('/api/battles/active')->assertOk()->assertJsonPath('battle', null);
    }

    public function test_exploration_reports_the_active_battle_and_battle_level_requirements(): void
    {
        $player = $this->onboardPlayer();
        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('activeBattleId', null)
            ->assertJsonPath('fleets.0.ships.0.name', $player->ships()->sole()->name);
        $this->getJson('/api/world')->assertOk()
            ->assertJsonPath('seas.0.missions.1.id', self::MISSION)
            ->assertJsonPath('seas.0.missions.1.minLevel', 1);

        $battle = $this->startBattle($player);

        $this->getJson('/api/exploration')->assertOk()->assertJsonPath('activeBattleId', $battle['id']);
    }

    public function test_guests_cannot_use_battles(): void
    {
        $this->getJson('/api/battles/active')->assertUnauthorized();
        $this->postJson('/api/battles', ['fleetId' => 1, 'missionId' => self::MISSION])->assertUnauthorized();
        $this->getJson('/api/battles/1')->assertUnauthorized();
        $this->postJson('/api/battles/1/actions', [])->assertUnauthorized();
    }

    private function onboardPlayer(string $name = 'Battle Captain'): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => $name, 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();

        return Player::query()->where('name', $name)->sole();
    }

    /** @return array<string, mixed> */
    private function startBattle(Player $player): array
    {
        return $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => self::MISSION])
            ->assertCreated()->json();
    }

    /**
     * @param  array<string, mixed>  $battle
     * @param  list<string>  $targets
     * @return array<string, mixed>
     */
    private function action(array $battle, string $type, string $clientActionId, array $targets = [], ?string $skillId = null): array
    {
        return [
            'version' => $battle['version'],
            'clientActionId' => $clientActionId,
            'type' => $type,
            'targets' => $targets,
            'skillId' => $skillId,
            'afterSequence' => $battle['lastSequence'],
        ];
    }
}
