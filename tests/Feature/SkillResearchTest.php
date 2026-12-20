<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillResearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_players_learn_only_their_faction_skill_and_have_three_empty_loadouts(): void
    {
        $this->actingAs(User::factory()->create());
        $this->postJson('/api/onboarding', ['name' => 'Fresh Captain', 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertSuccessful();

        $response = $this->getJson('/api/game')->assertOk()
            ->assertJsonPath('player.experience', 0)
            ->assertJsonPath('player.experienceToNextLevel', 300)
            ->assertJsonPath('skills.activeLoadout', 1)
            ->assertJsonPath('skills.maxLoadoutSkills', 3)
            ->assertJsonCount(3, 'skills.loadouts')
            ->assertJsonPath('skills.loadouts.0.name', 'Loadout 1')
            ->assertJsonPath('skills.loadouts.0.skillIds', [])
            ->assertJsonPath('skills.factionSkill.id', 'royal-command')
            ->assertJsonPath('skills.factionSkill.faction', 'royal-lion-armada')
            ->assertJsonPath('player.gold', 50_000)
            ->assertJsonPath('player.currentDay', 1);

        $player = Player::query()->where('name', 'Fresh Captain')->sole();
        $this->assertSame(['royal-command'], $player->skillResearch()->where('completes_on_day', '<=', 1)->pluck('skill_id')->all());

        $this->assertSame([
            'full-broadside', 'deadeye', 'evasive-maneuver', 'emergency-repairs',
            'armor-piercing', 'rapid-reload', 'expose-weakness',
            'suppressing-fire', 'crippling-shot', 'focused-assault',
            'rally-the-fleet', 'defensive-formation', 'last-stand',
        ], $response->json('skills.catalog.*.id'));

        $states = collect($response->json('skills.catalog'))->pluck('state', 'id');
        $this->assertNotContains('learned', $states->all());
        $this->assertSame('available', $states['full-broadside']);
        $this->assertSame('locked', $states['rapid-reload']);
    }

    public function test_research_costs_gold_runs_one_at_a_time_and_completes_automatically(): void
    {
        $player = $this->signInPlayer(level: 1, gold: 24_000);

        $this->postJson('/api/skills/research', ['skillId' => 'rapid-reload'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');
        $this->postJson('/api/skills/research', ['skillId' => 'no-such-skill'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');

        $this->postJson('/api/skills/research', ['skillId' => 'deadeye'])->assertOk()
            ->assertJsonPath('player.gold', 14_000)
            ->assertJsonPath('skills.catalog.1.state', 'researching');
        $this->postJson('/api/skills/research', ['skillId' => 'full-broadside'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');

        $this->getJson('/api/game')->assertJsonPath('skills.catalog.1.completesOnDay', 5);
        $this->travel(30)->days();
        $this->getJson('/api/game')->assertJsonPath('skills.catalog.1.state', 'researching');
        $player->update(['current_day' => 5]);
        $this->actingAs(User::findOrFail($player->user_id));
        $this->getJson('/api/game')->assertJsonPath('skills.catalog.1.state', 'learned');
        $this->postJson('/api/skills/research', ['skillId' => 'deadeye'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');

        $this->postJson('/api/skills/research', ['skillId' => 'full-broadside'])->assertOk()
            ->assertJsonPath('player.gold', 4_000);
        $this->postJson('/api/skills/research', ['skillId' => 'evasive-maneuver'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');
        $this->assertSame(4_000, $player->refresh()->gold);
    }

    public function test_area_unlock_makes_a_batch_eligible_without_granting_it(): void
    {
        $player = $this->signInPlayer(level: 11, gold: 100_000);

        // Reaching the level is not enough: the Trade Wind Sea opens with the Black Lantern's defeat.
        $states = collect($this->getJson('/api/game')->json('skills.catalog'))->pluck('state', 'id');
        $this->assertSame('locked', $states['rapid-reload']);

        $player->bossVictories()->create(['boss_id' => 'black-lantern']);
        $states = collect($this->getJson('/api/game')->json('skills.catalog'))->pluck('state', 'id');
        $this->assertSame('available', $states['rapid-reload']);
        $this->assertSame('available', $states['deadeye']);
        $this->assertSame('locked', $states['suppressing-fire']);
    }

    public function test_loadouts_hold_up_to_three_distinct_learned_skills(): void
    {
        $player = $this->signInPlayer(level: 50, gold: 0);
        foreach (['deadeye', 'full-broadside', 'rapid-reload', 'last-stand'] as $skillId) {
            $player->skillResearch()->create(['skill_id' => $skillId, 'completes_on_day' => 1]);
        }
        $player->skillResearch()->create(['skill_id' => 'evasive-maneuver', 'completes_on_day' => 2]);

        $this->putJson('/api/skill-loadouts/2', ['name' => 'Gunnery', 'skillIds' => ['deadeye', 'rapid-reload']])->assertOk()
            ->assertJsonPath('skills.loadouts.1.name', 'Gunnery')
            ->assertJsonPath('skills.loadouts.1.skillIds', ['deadeye', 'rapid-reload']);
        $this->putJson('/api/skill-loadouts/3', ['name' => 'Same', 'skillIds' => ['deadeye']])->assertOk();
        $this->putJson('/api/skill-loadouts/2', ['name' => 'Empty', 'skillIds' => []])->assertOk()
            ->assertJsonPath('skills.loadouts.1.skillIds', []);

        foreach ([
            ['deadeye', 'deadeye'],
            ['deadeye', 'full-broadside', 'rapid-reload', 'last-stand'],
            ['evasive-maneuver'],
            ['crippling-shot'],
        ] as $skillIds) {
            $this->putJson('/api/skill-loadouts/1', ['name' => 'Bad', 'skillIds' => $skillIds])->assertUnprocessable();
        }
        $this->putJson('/api/skill-loadouts/9', ['name' => 'Nowhere', 'skillIds' => []])->assertNotFound();

        $this->putJson('/api/skill-loadouts/active', ['position' => 3])->assertOk()->assertJsonPath('skills.activeLoadout', 3);
        $this->putJson('/api/skill-loadouts/active', ['position' => 4])->assertUnprocessable();
    }

    public function test_repeated_onboarding_does_not_duplicate_the_faction_skill(): void
    {
        $this->actingAs(User::factory()->create());
        $payload = ['name' => 'Twice Captain', 'faction' => 'crimson-corsairs', 'confirmed' => true];
        $this->postJson('/api/onboarding', $payload)->assertSuccessful();
        $this->postJson('/api/onboarding', $payload)->assertSuccessful();

        $player = Player::query()->where('name', 'Twice Captain')->sole();
        $this->assertSame(['crimson-fury'], $player->skillResearch()->pluck('skill_id')->all());
    }

    public function test_onboarding_previews_each_faction_skill(): void
    {
        $this->actingAs(User::factory()->create());

        $skills = collect($this->getJson('/api/onboarding/factions')->assertOk()->json('factions'))->pluck('skill.id', 'id');
        $this->assertSame([
            'crimson-corsairs' => 'crimson-fury',
            'blackwake-brotherhood' => 'blackwake-terror',
            'violet-covenant' => 'deceptive-tactics',
            'sapphire-marauders' => 'riding-the-tide',
            'emerald-reavers' => 'reavers-resilience',
            'royal-lion-armada' => 'royal-command',
        ], $skills->all());
    }

    public function test_faction_skills_cannot_be_researched_or_put_in_a_loadout(): void
    {
        $player = $this->signInPlayer(level: 50, gold: 1_000_000);
        $player->skillResearch()->create(['skill_id' => 'royal-command', 'completes_on_day' => 1]);
        $player->skillResearch()->create(['skill_id' => 'deadeye', 'completes_on_day' => 1]);

        foreach (['royal-command', 'crimson-fury'] as $skillId) {
            $this->postJson('/api/skills/research', ['skillId' => $skillId])
                ->assertUnprocessable()->assertJsonValidationErrors('skillId');
            $this->putJson('/api/skill-loadouts/1', ['name' => 'Bad', 'skillIds' => ['deadeye', $skillId]])
                ->assertUnprocessable()->assertJsonValidationErrors('skillIds.1');
        }

        $this->assertSame(1_000_000, $player->refresh()->gold);
        $this->assertNotContains('royal-command', $this->getJson('/api/game')->json('skills.catalog.*.id'));
    }

    private function signInPlayer(int $level, int $gold): Player
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $player = $user->player()->create([
            'name' => 'Skill Captain', 'name_key' => 'skill captain', 'faction' => 'royal-lion-armada', 'level' => $level, 'gold' => $gold,
        ]);
        foreach ([1, 2, 3] as $position) {
            $player->skillLoadouts()->create(['position' => $position, 'name' => "Loadout {$position}", 'skill_ids' => []]);
        }

        return $player;
    }
}
