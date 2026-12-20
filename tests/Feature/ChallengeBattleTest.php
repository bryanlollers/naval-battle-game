<?php

namespace Tests\Feature;

use App\Catalogs\ChallengeCatalog;
use App\Combat\CombatEngine;
use App\Combat\Side;
use App\Data\ChallengeDefinition;
use App\Models\Battle;
use App\Models\ChallengeVictory;
use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Random\Randomizer;
use Tests\FixedRolls;
use Tests\TestCase;

class ChallengeBattleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Every shot misses, so no battle ends on its own; tests that need hits switch engines.
        $this->useEngine(hit: false);
    }

    public function test_a_locked_captain_is_rejected(): void
    {
        $player = $this->onboardPlayer();

        $this->startChallenge($player, 'crimson-corsairs-2')->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->startChallenge($player, 'crimson-corsairs-10')->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => 'challenge-nobody'])
            ->assertUnprocessable()->assertJsonValidationErrors('missionId');
        $this->assertSame(0, Battle::query()->count());
    }

    public function test_a_challenge_fields_the_captains_preset_fleet_with_no_level_or_sea_gate(): void
    {
        $player = $this->onboardPlayer();
        $player->challengeVictories()->create(['captain_id' => 'dreadtide-legion-9']);
        $challenge = $this->challenge('dreadtide-legion-10');

        $response = $this->startChallenge($player, 'dreadtide-legion-10')->assertCreated()
            ->assertJsonPath('missionId', 'challenge-dreadtide-legion-10')
            ->assertJsonPath('seaId', null)
            ->assertJsonPath('boss', null)
            ->assertJsonPath('challenge.captainId', 'dreadtide-legion-10')
            ->assertJsonPath('challenge.name', $challenge->name)
            ->assertJsonPath('challenge.faction', 'dreadtide-legion')
            ->assertJsonPath('challenge.boss', true)
            ->assertJsonPath('challenge.firstVictory', false);

        $enemies = Battle::query()->findOrFail($response->json('id'))->combatants()->where('side', Side::Enemy->value)->orderBy('position')->get();
        $this->assertSame(
            array_map(fn ($ship) => $ship->loadout->designId, $challenge->ships),
            $enemies->map(fn ($enemy) => $enemy->snapshot['designId'])->all(),
        );
        $this->assertSame($challenge->name, $enemies->last()->snapshot['name']);
        $this->assertSame('flagship', $enemies->last()->snapshot['role']);
        $this->assertSame(ChallengeCatalog::BOSS_LEVEL, $enemies->last()->snapshot['level']);
        $this->assertSame([140, 110, 110], $enemies->map(fn ($enemy) => $enemy->snapshot['stats']['speed'])->all());
        $this->assertSame([10, 10, 10], $enemies->map(fn ($enemy) => $enemy->snapshot['weapon']['enhancement'])->all());
        $this->assertSame(['soul-harvest'], Battle::query()->findOrFail($response->json('id'))->state['loadouts']['enemy']);
    }

    public function test_the_players_own_faction_can_be_challenged_and_keeps_its_colors(): void
    {
        $player = $this->onboardPlayer();

        $id = $this->startChallenge($player, 'royal-lion-armada-1')->assertCreated()->json('id');

        $designs = Battle::query()->findOrFail($id)->combatants()->where('side', Side::Enemy->value)->get()
            ->map(fn ($enemy) => $enemy->snapshot['designId'])->all();
        $this->assertNotEmpty($designs);
        foreach ($designs as $designId) {
            $this->assertStringStartsWith('royal-lion-armada-', $designId);
        }
    }

    public function test_a_first_win_pays_in_full_and_unlocks_the_next_captain_and_a_replay_pays_less(): void
    {
        $player = $this->onboardPlayer();
        $challenge = $this->challenge('crimson-corsairs-1');
        $gold = $player->gold;
        $experience = $player->experience;
        $level = $player->level;

        $this->winChallenge($player, 'crimson-corsairs-1', 'first')
            ->assertJsonPath('rewards.xp', 0)
            ->assertJsonPath('rewards.gold', $challenge->gold)
            ->assertJsonPath('challenge.firstVictory', true);
        $this->assertSame($gold + $challenge->gold, $player->refresh()->gold);
        $this->assertSame($experience, $player->experience);
        $this->assertSame($level, $player->level);
        $this->assertSame(1, ChallengeVictory::query()->where('captain_id', 'crimson-corsairs-1')->count());

        $this->actingAs(User::findOrFail($player->user_id));
        $this->getJson('/api/challenges')->assertOk()
            ->assertJsonPath('activeBattleId', null)
            ->assertJsonPath('gold', $player->gold)
            ->assertJsonPath('fleets.0.id', $player->fleets()->sole()->id)
            ->assertJsonPath('defeatedCaptainIds', ['crimson-corsairs-1'])
            ->assertJsonFragment(['unlockedCaptainIds' => [
                'crimson-corsairs-1', 'crimson-corsairs-2', 'royal-lion-armada-1', 'sapphire-marauders-1',
                'emerald-reavers-1', 'violet-covenant-1', 'blackwake-brotherhood-1', 'dreadtide-legion-1',
            ]]);

        $this->winChallenge($player, 'crimson-corsairs-1', 'replay')
            ->assertJsonPath('rewards.xp', 0)
            ->assertJsonPath('rewards.gold', $challenge->replayGold())
            ->assertJsonPath('challenge.firstVictory', false);
        $this->assertSame($gold + $challenge->gold + $challenge->replayGold(), $player->refresh()->gold);
        $this->assertSame($experience, $player->experience);
        $this->assertSame($level, $player->level);
        $this->assertSame(1, ChallengeVictory::query()->count());

        $this->assertSame(
            ChallengeDefinition::REPLAY_REWARD_PERCENT,
            intdiv($challenge->replayGold() * 100, $challenge->gold),
        );
    }

    public function test_a_lost_challenge_pays_nothing_and_unlocks_nothing(): void
    {
        $player = $this->onboardPlayer();
        $battle = Battle::query()->findOrFail($this->startChallenge($player, 'crimson-corsairs-1')->json('id'));

        $this->postJson("/api/battles/{$battle->id}/actions", [...$this->action($battle, [], 'flee'), 'type' => 'escape'])->assertOk();

        $this->assertSame(0, ChallengeVictory::query()->count());
        $this->getJson('/api/challenges')->assertOk()->assertJsonPath('defeatedCaptainIds', [])->assertJsonCount(7, 'unlockedCaptainIds');
    }

    private function winChallenge(Player $player, string $captainId, string $clientActionId): TestResponse
    {
        $this->useEngine(hit: false);
        $battle = Battle::query()->findOrFail($this->startChallenge($player, $captainId)->assertCreated()->json('id'));
        $this->leaveFlagshipAt($battle, 1);
        $this->useEngine(hit: true);

        return $this->postJson("/api/battles/{$battle->id}/actions", $this->action($battle, ['e3'], $clientActionId))->assertOk()
            ->assertJsonPath('outcome', 'victory');
    }

    private function challenge(string $captainId): ChallengeDefinition
    {
        return (new ChallengeCatalog)->find($captainId) ?? $this->fail("No challenge [{$captainId}].");
    }

    private function useEngine(bool $hit): void
    {
        $this->app->instance(CombatEngine::class, new CombatEngine(randomizer: new Randomizer($hit ? FixedRolls::hits() : FixedRolls::misses())));
    }

    private function onboardPlayer(): Player
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Challenger', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();

        return Player::query()->where('name', 'Challenger')->sole();
    }

    private function startChallenge(Player $player, string $captainId): TestResponse
    {
        return $this->postJson('/api/battles', ['fleetId' => $player->fleets()->sole()->id, 'missionId' => "challenge-{$captainId}"]);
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
