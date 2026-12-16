<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function onboard(string $email, string $name): User
    {
        $user = User::factory()->create(['email' => $email]);
        $this->actingAs($user)->postJson('/api/onboarding', ['name' => $name, 'faction' => 'royal-lion-armada', 'confirmed' => true])->assertNoContent();

        return $user;
    }

    public function test_settings_show_the_account_email(): void
    {
        $this->onboard('captain@example.test', 'Sea Captain');

        $this->getJson('/api/settings')->assertOk()->assertExactJson(['email' => 'captain@example.test']);
    }

    public function test_player_can_rename_with_a_valid_unique_name(): void
    {
        $this->onboard('rival@example.test', 'Rival');
        $user = $this->onboard('captain@example.test', 'Sea Captain');

        $this->patchJson('/api/player', ['name' => 'rival'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson('/api/player', ['name' => '-bad-'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->patchJson('/api/player', ['name' => '  Old   Salt  '])->assertOk()->assertExactJson(['name' => 'Old Salt']);
        $this->assertSame('old salt', $user->player->fresh()->name_key);
        $this->patchJson('/api/player', ['name' => 'OLD SALT'])->assertOk()->assertExactJson(['name' => 'OLD SALT']);
    }

    public function test_player_cannot_rename_during_a_battle(): void
    {
        $user = $this->onboard('captain@example.test', 'Sea Captain');
        $fleet = $user->player->fleets()->sole();
        $this->postJson('/api/battles', ['fleetId' => $fleet->id, 'missionId' => 'beacon-roads-battle'])->assertCreated();

        $this->patchJson('/api/player', ['name' => 'Old Salt'])->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertSame('Sea Captain', $user->player->fresh()->name);
    }

    public function test_settings_require_a_player(): void
    {
        $this->getJson('/api/settings')->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/settings')->assertForbidden();
        $this->patchJson('/api/player', ['name' => 'Sea Captain'])->assertForbidden();
    }
}
