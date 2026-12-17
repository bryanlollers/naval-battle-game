<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_known_spa_urls_share_the_shell_and_the_combat_catalog_stays_public(): void
    {
        $this->withoutVite();

        foreach (['/', '/sign-in', '/sign-up', '/onboarding', '/docks', '/ships', '/fleet', '/weapons', '/shipyard'] as $path) {
            $this->get($path)->assertOk()->assertViewIs('spa');
        }

        // Set explicitly: a developer's .env may turn the simulator on.
        config(['app.combat_simulator' => false]);
        $this->get('/combat')->assertNotFound();
        config(['app.combat_simulator' => true]);
        $this->get('/combat')->assertOk()->assertViewIs('combat');
        $this->getJson('/combat/catalog')->assertOk()
            ->assertJsonCount(28, 'ships')
            ->assertJsonCount(50, 'weapons')
            ->assertJsonPath('weapons.2.id', 'ironfang')
            ->assertJsonPath('weapons.2.typeId', 'standard-cannon')
            ->assertJsonPath('weapons.2.rarity', 'rare')
            ->assertJsonPath('ships.0.baseStats.hullPoints', 85)
            ->assertJsonPath('parts.1', ['id' => 'armor-plating', 'label' => 'Armor Plating'])
            ->assertJsonCount(5, 'bosses')
            ->assertJsonMissingPath('referenceDamage');
        $this->get('/unknown')->assertNotFound();
        $this->get('/docks/unknown')->assertNotFound();
        $this->getJson('/api/unknown')->assertNotFound()->assertJsonStructure(['message']);
        $this->get('/session')->assertOk()->assertJsonPath('state', 'guest');
    }
}
