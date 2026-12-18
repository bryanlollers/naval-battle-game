<?php

namespace Tests\Feature;

use App\Combat\CombatEngine;
use App\Combat\Side;
use App\Models\Battle;
use App\Models\BossVictory;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Random\Randomizer;
use Tests\FixedRolls;
use Tests\TestCase;

class BossProgressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every shot misses, so no battle ends on its own; tests that need hits switch engines.
        $this->useEngine(hit: false);
    }

    public function test_a_boss_needs_its_level_and_an_open_sea(): void
    {
        $player = $this->onboardPlayer(level: 9);

        $this->startBoss($player, 'lantern-sea-boss')->assertUnprocessable()
            ->assertJsonValidationErrors(['missionId' => 'This battle requires level 10.']);

        $player->update(['level' => 20]);
        $this->startBoss($player, 'trade-wind-sea-boss')->assertUnprocessable()
            ->assertJsonValidationErrors(['missionId' => 'The Trade Wind Sea is not open yet.']);
    }

    public function test_a_boss_fields_its_fixed_fleet_with_its_flagship_last(): void
    {
        $player = $this->onboardPlayer(level: 10);

        $this->startBoss($player, 'lantern-sea-boss')->assertCreated()
            ->assertJsonPath('combatants.1.id', 'e1')
            ->assertJsonPath('combatants.1.name', 'Beacon Stalker')
            ->assertJsonPath('combatants.1.role', 'escort')
            ->assertJsonPath('combatants.1.level', 8)
            ->assertJsonPath('combatants.2.name', 'The Black Lantern')
            ->assertJsonPath('combatants.2.designId', 'blackwake-brotherhood-brig')
            ->assertJsonPath('combatants.2.role', 'flagship')
            ->assertJsonPath('combatants.2.weapon.designId', 'heavy-cannon')
            ->assertJsonPath('combatants.2.weapon.enhancement', 9)
            ->assertJsonPath('boss.name', 'The Black Lantern')
            ->assertJsonPath('boss.skills.0.id', 'black-broadside')
            ->assertJsonPath('boss.skills.0.used', false)
            ->assertJsonPath('boss.defeated', false)
            ->assertJsonPath('combatants.0.role', null);
    }

    public function test_the_first_victory_pays_once_records_the_boss_and_opens_the_next_sea(): void
    {
        $player = $this->onboardPlayer(level: 10);
        $gold = $player->gold;
        $battle = Battle::query()->findOrFail($this->startBoss($player, 'lantern-sea-boss')->json('id'));
        $this->leaveFlagshipAt($battle, 1);
        $this->useEngine(hit: true);

        $response = $this->postJson("/api/battles/{$battle->id}/actions", $this->action($battle, ['e2'], 'win'))->assertOk()
            ->assertJsonPath('outcome', 'victory')
            ->assertJsonPath('rewards.xp', 2_000)
            ->assertJsonPath('rewards.gold', 30_000)
            ->assertJsonPath('boss.defeated', true)
            ->assertJsonPath('boss.unlockedSea', ['id' => 'trade-wind-sea', 'name' => 'The Trade Wind Sea'])
            ->assertJsonPath('boss.gameCompleted', false);
        $this->assertGreaterThan(0, $response->json('rewards.levelsGained'));
        $this->assertSame($gold + 30_000, $player->refresh()->gold);
        $this->assertSame(1, BossVictory::query()->where('boss_id', 'black-lantern')->count());

        // A repeated submission returns the finished battle without paying again.
        $battle->refresh();
        $this->postJson("/api/battles/{$battle->id}/actions", [...$this->action($battle, ['e2'], 'win'), 'version' => $battle->version - 1])->assertOk();
        $this->assertSame($gold + 30_000, $player->refresh()->gold);

        $this->getJson('/api/exploration')->assertOk()
            ->assertJsonPath('defeatedBossIds', ['black-lantern'])
            ->assertJsonPath('unlockedSeaIds', ['lantern-sea', 'trade-wind-sea']);
        $this->startBoss($player, 'lantern-sea-boss')->assertUnprocessable()
            ->assertJsonValidationErrors(['missionId' => 'The Black Lantern has already been defeated.']);
    }

    public function test_a_lost_attempt_pays_nothing_and_the_boss_may_be_retried_at_full_strength(): void
    {
        $player = $this->onboardPlayer(level: 10);
        $gold = $player->gold;
        $battle = Battle::query()->findOrFail($this->startBoss($player, 'lantern-sea-boss')->json('id'));
        $this->leaveFlagshipAt($battle, 1);

        $this->postJson("/api/battles/{$battle->id}/actions", [...$this->action($battle, [], 'give-up'), 'type' => 'escape'])->assertOk()
            ->assertJsonPath('outcome', 'escaped')
            ->assertJsonPath('rewards.gold', 0)
            ->assertJsonPath('boss.defeated', false)
            ->assertJsonPath('boss.unlockedSea', null);
        $this->assertSame($gold, $player->refresh()->gold);
        $this->assertSame(0, BossVictory::query()->count());

        $retry = $this->startBoss($player, 'lantern-sea-boss')->assertCreated();
        $this->assertSame($retry->json('combatants.2.maxHull'), $retry->json('combatants.2.hull'));
        $retry->assertJsonPath('boss.skills.0.used', false);
    }

    public function test_defeating_the_final_boss_completes_the_base_game(): void
    {
        $player = $this->onboardPlayer(level: 50);
        foreach (['black-lantern', 'windreaver', 'iron-tyrant', 'stormbreaker'] as $bossId) {
            $player->bossVictories()->create(['boss_id' => $bossId]);
        }
        $battle = Battle::query()->findOrFail($this->startBoss($player, 'far-horizon-sea-boss')->assertCreated()->json('id'));
        $this->leaveFlagshipAt($battle, 1);
        $this->useEngine(hit: true);

        $this->postJson("/api/battles/{$battle->id}/actions", $this->action($battle, ['e3'], 'win'))->assertOk()
            ->assertJsonPath('outcome', 'victory')
            ->assertJsonPath('rewards.xp', 0)
            ->assertJsonPath('rewards.gold', 150_000)
            ->assertJsonPath('boss.unlockedSea', null)
            ->assertJsonPath('boss.gameCompleted', true);
        $this->getJson('/api/exploration')->assertOk()->assertJsonPath('gameCompleted', true);
    }

    private function useEngine(bool $hit): void
    {
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer($hit ? FixedRolls::hits() : FixedRolls::misses())));
    }

    private function onboardPlayer(int $level): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Boss Hunter', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();
        $player = Player::query()->where('name', 'Boss Hunter')->sole();
        $player->update(['level' => $level]);

        return $player;
    }

    private function startBoss(Player $player, string $missionId): TestResponse
    {
        return $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => $missionId]);
    }

    /** Sinks every escort and leaves the flagship (the last enemy) at the given hull, as if earlier rounds had played out. */
    private function leaveFlagshipAt(Battle $battle, int $hull): void
    {
        $state = $battle->battleState();
        $enemies = $state->surviving(Side::Enemy);
        $flagship = end($enemies)->id;
        foreach ($enemies as $enemy) {
            $state->hull[$enemy->id] = $enemy->id === $flagship ? $hull : 0;
        }
        $state->queue = array_values(array_filter($state->queue, fn (string $id) => $state->afloat($id)));
        $battle->update(['state' => $state->toArray()]);
        foreach ($state->hull as $key => $value) {
            $battle->combatants()->where('combatant_key', $key)->update(['hull' => $value]);
        }
    }

    /**
     * @param  list<string>  $targets
     * @return array<string, mixed>
     */
    private function action(Battle $battle, array $targets, string $clientActionId): array
    {
        $battle->refresh();

        return [
            'version' => $battle->version,
            'clientActionId' => $clientActionId,
            'type' => 'attack',
            'targets' => $targets,
            'skillId' => null,
            'afterSequence' => 0,
        ];
    }
}
