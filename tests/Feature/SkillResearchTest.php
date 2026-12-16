<?php

namespace Tests\Feature;

use App\Models\Player;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SkillResearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_players_have_no_learned_skills_and_three_empty_loadouts(): void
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
            ->assertJsonPath('skills.loadouts.0.skillIds', []);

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

        $this->travel(241)->minutes();
        $this->getJson('/api/game')->assertJsonPath('skills.catalog.1.state', 'learned');
        $this->postJson('/api/skills/research', ['skillId' => 'deadeye'])
            ->assertUnprocessable()->assertJsonValidationErrors('skillId');

        $this->postJson('/api/skills/research', ['skillId' => 'full-broadside'])->assertOk()
            ->assertJsonPath('player.gold', 4_000);
        $this->travel(5)->hours();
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
            $player->skillResearch()->create(['skill_id' => $skillId, 'completes_at' => now()->subMinute()]);
        }
        $player->skillResearch()->create(['skill_id' => 'evasive-maneuver', 'completes_at' => now()->addHour()]);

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
