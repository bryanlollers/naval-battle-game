<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChallengeTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_every_faction_with_its_captains(): void
    {
        $this->signInPlayer(level: 1);

        $this->getJson('/api/challenges')->assertOk()
            ->assertJsonPath('unlockedCaptainIds.0', 'crimson-corsairs-1')
            ->assertJsonCount(7, 'unlockedCaptainIds')
            ->assertJsonPath('defeatedCaptainIds', []);

        $this->getJson('/api/challenges/roster')->assertOk()
            ->assertJsonCount(7, 'factions')
            ->assertJsonPath('factions.0.id', 'crimson-corsairs')
            ->assertJsonPath('factions.0.motto', 'Blood and plunder.')
            ->assertJsonCount(10, 'factions.0.captains')
            ->assertJsonCount(3, 'factions.0.captains.0.ships')
            ->assertJsonPath('factions.0.captains.0.captainId', 'crimson-corsairs-1')
            ->assertJsonPath('factions.0.captains.0.ships.0.designId', 'crimson-corsairs-sloop')
            ->assertJsonPath('factions.5.captains.9.name', 'Grand Admiral Leopold Ravensworth')
            ->assertJsonPath('factions.5.captains.9.boss', true)
            ->assertJsonPath('factions.6.id', 'dreadtide-legion');
    }

    public function test_it_needs_a_player(): void
    {
        $this->getJson('/api/challenges')->assertUnauthorized();
        $this->getJson('/api/challenges/roster')->assertUnauthorized();

        $this->actingAs(User::factory()->create())->getJson('/api/challenges')->assertForbidden();
    }

    private function signInPlayer(int $level): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $user->player()->create([
            'name' => 'Challenger', 'name_key' => 'challenger', 'faction' => 'royal-lion-armada', 'level' => $level, 'gold' => 0,
        ]);
    }
}
