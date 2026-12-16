<?php

namespace Tests\Feature;

use App\Catalogs\ShipCatalog;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Data\ShipUpgrades;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CombatSimulatorTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function ship(string $designId, int $level = 1, string $weaponId = 'standard-cannon'): array
    {
        return ['name' => 'Ship', 'designId' => $designId, 'weaponId' => $weaponId, 'enhancement' => 0, 'level' => $level, 'upgrades' => ['hull' => 2]];
    }

    public function test_the_simulator_is_off_unless_enabled(): void
    {
        config(['app.combat_simulator' => false]);

        $this->postJson('/combat/battle', ['skillIds' => [], 'player' => [$this->ship('royal-lion-armada-sloop')]])->assertNotFound();
        $this->getJson('/combat/battle')->assertNotFound();
    }

    public function test_a_simulated_battle_runs_on_the_combat_engine(): void
    {
        config(['app.combat_simulator' => true]);
        $this->getJson('/combat/battle')->assertNotFound();

        $battle = $this->postJson('/combat/battle', [
            'skillIds' => ['rapid-reload'],
            'player' => [$this->ship('royal-lion-armada-galleon', level: 1)],
            'enemy' => [$this->ship('crimson-corsairs-sloop', level: 10)],
        ])->assertCreated()
            ->assertJsonPath('maxRounds', CombatEngine::MAX_ROUNDS)
            ->assertJsonPath('combatants.0.id', 'p1')
            ->assertJsonPath('combatants.0.level', 1)
            ->assertJsonPath('skills.0.id', 'rapid-reload')
            ->assertJsonPath('boss', null)
            ->assertJsonPath('events.0.type', 'battle_started')
            // Nine levels below its target, six beyond the free three: the engine's level-gap penalty applies.
            ->assertJsonPath('combatants.0.levelPenalties.e1.accuracy', 18)
            ->json();

        // Opening enemy turns are already resolved: the player acts next.
        $this->assertNotNull($battle['controls']);
        $next = $this->postJson('/combat/battle/actions', [
            'version' => $battle['version'], 'clientActionId' => 'a1', 'type' => 'defend', 'targets' => [], 'afterSequence' => $battle['lastSequence'],
        ])->assertOk()->assertJsonPath('version', 1)->json();
        $this->assertGreaterThan($battle['lastSequence'], $next['lastSequence']);
        $this->assertSame($battle['lastSequence'] + 1, $next['events'][0]['sequence']);

        // A retried submission changes nothing; a stale version is a conflict.
        $this->postJson('/combat/battle/actions', [
            'version' => 0, 'clientActionId' => 'a1', 'type' => 'defend', 'targets' => [], 'afterSequence' => 0,
        ])->assertOk()->assertJsonPath('version', 1);
        $this->postJson('/combat/battle/actions', [
            'version' => 0, 'clientActionId' => 'a2', 'type' => 'defend', 'targets' => [], 'afterSequence' => 0,
        ])->assertConflict();
        $this->postJson('/combat/battle/actions', [
            'version' => 1, 'clientActionId' => 'a3', 'type' => 'skill', 'skillId' => 'full-broadside', 'targets' => [], 'afterSequence' => 0,
        ])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_a_simulated_battle_can_test_any_faction_skill(): void
    {
        config(['app.combat_simulator' => true]);
        $fleet = ['player' => [$this->ship('royal-lion-armada-galleon')], 'enemy' => [$this->ship('crimson-corsairs-sloop')]];

        $this->postJson('/combat/battle', [...$fleet, 'skillIds' => ['deadeye', 'full-broadside', 'evasive-maneuver'], 'factionSkillId' => 'crimson-fury'])
            ->assertCreated()
            ->assertJsonCount(4, 'skills')
            ->assertJsonPath('skills.0.id', 'crimson-fury');

        $this->postJson('/combat/battle', [...$fleet, 'skillIds' => [], 'factionSkillId' => 'deadeye'])
            ->assertUnprocessable()->assertJsonValidationErrors('factionSkillId');
        $this->postJson('/combat/battle', [...$fleet, 'skillIds' => ['crimson-fury']])
            ->assertUnprocessable()->assertJsonValidationErrors('skillIds.0');
    }

    public function test_a_simulated_boss_battle_uses_the_boss_fleet_and_skills(): void
    {
        config(['app.combat_simulator' => true]);

        $this->postJson('/combat/battle', [
            'bossId' => 'black-lantern',
            'skillIds' => [],
            'player' => [$this->ship('royal-lion-armada-frigate', level: 10)],
        ])->assertCreated()
            ->assertJsonPath('boss.name', 'The Black Lantern')
            ->assertJsonPath('boss.skills.0.id', 'black-broadside')
            ->assertJsonPath('combatants.2.role', 'flagship')
            ->assertJsonPath('combatants.2.sprite', 'boss-black-lantern-brig');

        $this->postJson('/combat/battle', ['bossId' => 'nobody', 'skillIds' => [], 'player' => [$this->ship('royal-lion-armada-frigate')]])
            ->assertUnprocessable()->assertJsonValidationErrors('bossId');
        $this->postJson('/combat/battle', ['skillIds' => [], 'player' => [$this->ship('royal-lion-armada-frigate')]])
            ->assertUnprocessable()->assertJsonValidationErrors('enemy');
        $this->postJson('/combat/battle', ['skillIds' => ['no-such-skill'], 'player' => [$this->ship('royal-lion-armada-frigate')], 'enemy' => [$this->ship('crimson-corsairs-sloop')]])
            ->assertUnprocessable()->assertJsonValidationErrors('skillIds');
    }

    public function test_the_preview_gives_each_ship_its_battle_stats(): void
    {
        config(['app.combat_simulator' => true]);
        $design = (new ShipCatalog)->find('royal-lion-armada-sloop');
        $expected = Combatant::capped((new ShipUpgrades(hull: 2))->applyTo($design->baseStats));

        $this->postJson('/combat/preview', [
            'player' => [$this->ship('royal-lion-armada-sloop')],
            'enemy' => [$this->ship('crimson-corsairs-sloop', weaponId: 'ironfang'), $this->ship('crimson-corsairs-brig')],
        ])->assertOk()
            ->assertJsonPath('player.0.stats', get_object_vars($expected))
            ->assertJsonPath('player.0.weaponDamage', 20)
            ->assertJsonPath('enemy.0.weaponDamage', 26)
            ->assertJsonCount(2, 'enemy');

        $this->postJson('/combat/preview', ['player' => [['designId' => 'nope']]])->assertUnprocessable();
        config(['app.combat_simulator' => false]);
        $this->postJson('/combat/preview', ['player' => []])->assertNotFound();
    }
}
