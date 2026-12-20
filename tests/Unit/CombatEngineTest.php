<?php

namespace Tests\Unit;

use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\ActionType;
use App\Combat\BattleOutcome;
use App\Combat\BattleState;
use App\Combat\CombatAction;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\CombatEvent;
use App\Combat\CombatEventType;
use App\Combat\CombatWeapon;
use App\Combat\Effect;
use App\Combat\InvalidCombatAction;
use App\Combat\Side;
use App\Data\ShipStats;
use App\Data\ShipUpgrades;
use App\Enums\ShipType;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Tests\FixedRolls;

class CombatEngineTest extends TestCase
{
    private const WEAPONS = [
        'single' => [WeaponTargeting::SingleTarget, 1],
        'twin' => [WeaponTargeting::SingleTarget, 2],
        'distinct' => [WeaponTargeting::DistinctTargets, 2],
        'random' => [WeaponTargeting::RandomTargets, 3],
        'all' => [WeaponTargeting::AllEnemies, null],
    ];

    private function engine(bool $hit = true): CombatEngine
    {
        return new CombatEngine(randomizer: new Randomizer($hit ? FixedRolls::hits() : FixedRolls::misses()));
    }

    /** A ship whose hit deals exactly 40 damage against 0 defense: attack 20 + weapon 20. */
    private function ship(string $id, int $speed = 10, int $hull = 1000, string $weapon = 'single', int $defense = 0, int $evasion = 0, int $level = 1, int $crit = 0, int $accuracy = 100, int $weaponAccuracy = 100, int $resistance = 0): Combatant
    {
        [$targeting, $count] = self::WEAPONS[$weapon];

        return new Combatant(
            id: $id,
            side: str_starts_with($id, 'p') ? Side::Player : Side::Enemy,
            position: (int) substr($id, 1),
            name: $id,
            designId: 'royal-lion-armada-sloop',
            shipType: ShipType::Sloop,
            level: $level,
            stats: new ShipStats($hull, 20, $defense, $accuracy, $evasion, $speed, $crit, 150, $resistance),
            weapon: new CombatWeapon($weapon, $weapon, WeaponRarity::Common, 0, 20.0, $weaponAccuracy, $targeting, $count),
        );
    }

    /**
     * @param  list<Combatant>  $ships
     * @param  list<string>  $skills
     */
    private function start(CombatEngine $engine, array $ships, array $skills = []): BattleState
    {
        return $engine->start($ships, ['player' => $skills])[0];
    }

    /** @param  list<CombatEvent>  $events */
    private function types(array $events): array
    {
        return array_map(fn (CombatEvent $event) => $event->type, $events);
    }

    /** @param  list<CombatEvent>  $events */
    private function damage(array $events): array
    {
        return array_values(array_map(
            fn (CombatEvent $event) => $event->payload['amount'],
            array_filter($events, fn (CombatEvent $event) => $event->type === CombatEventType::DamageApplied),
        ));
    }

    public function test_initiative_orders_by_speed_with_ties_to_the_player_then_formation(): void
    {
        [$state, $events] = $this->engine()->start([
            $this->ship('e1', speed: 20), $this->ship('p2', speed: 10), $this->ship('e2', speed: 30), $this->ship('p1', speed: 10),
        ]);

        $this->assertSame(['e2', 'e1', 'p1', 'p2'], $state->queue);
        $this->assertSame(
            [CombatEventType::BattleStarted, CombatEventType::RoundStarted, CombatEventType::TurnStarted],
            $this->types($events),
        );
        $this->assertSame(['p1', 'p2', 'e1', 'e2'], array_keys($state->combatants));
    }

    public function test_resistance_reduces_critical_chance_proportionally(): void
    {
        foreach ([[0.224, 60], [0.226, 40]] as [$roll, $damage]) {
            $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::at($roll)));
            $state = $this->start($engine, [$this->ship('p1', crit: 45), $this->ship('e1', resistance: 50)]);

            $this->assertSame([$damage], $this->damage($engine->act($state, CombatAction::attack(['e1']))));
        }
    }

    public function test_attack_resolves_damage_and_advances_the_turn(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 20), $this->ship('e1', defense: 100)]);

        $events = $engine->act($state, CombatAction::attack(['e1']));

        $this->assertSame([20], $this->damage($events), '40 × 100 / (100 + 100)');
        $this->assertSame(980, $state->hull['e1']);
        $this->assertSame(['e1'], $state->queue);
        $this->assertSame(CombatEventType::TurnStarted, end($events)->type);
    }

    public function test_a_miss_deals_no_damage(): void
    {
        $engine = $this->engine(hit: false);
        $state = $this->start($engine, [$this->ship('p1', speed: 20), $this->ship('e1')]);

        $events = $engine->act($state, CombatAction::attack(['e1']));

        $this->assertContains(CombatEventType::AttackMissed, $this->types($events));
        $this->assertSame(1000, $state->hull['e1']);
    }

    public function test_attack_targets_follow_the_weapon_targeting(): void
    {
        $engine = $this->engine();
        $ships = fn (string $weapon) => [$this->ship('p1', speed: 20, weapon: $weapon), $this->ship('e1'), $this->ship('e2'), $this->ship('e3')];

        $state = $this->start($engine, $ships('twin'));
        $engine->act($state, CombatAction::attack(['e2']));
        $this->assertSame(920, $state->hull['e2'], 'two hits on the selected target');

        $state = $this->start($engine, $ships('distinct'));
        $engine->act($state, CombatAction::attack(['e1', 'e3']));
        $this->assertSame([960, 1000, 960], [$state->hull['e1'], $state->hull['e2'], $state->hull['e3']]);

        $state = $this->start($engine, $ships('all'));
        $engine->act($state, CombatAction::attack());
        $this->assertSame([960, 960, 960], [$state->hull['e1'], $state->hull['e2'], $state->hull['e3']]);

        $state = $this->start($engine, $ships('random'));
        $engine->act($state, CombatAction::attack());
        $this->assertSame(3 * 40, 3000 - $state->hull['e1'] - $state->hull['e2'] - $state->hull['e3']);
    }

    public function test_invalid_targets_are_rejected_without_changing_state(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 20), $this->ship('p2'), $this->ship('e1'), $this->ship('e2', weapon: 'distinct')]);
        $before = $state->toArray();

        foreach ([[], ['e1', 'e2'], ['p2'], ['nope']] as $targets) {
            try {
                $engine->act($state, CombatAction::attack($targets));
                $this->fail('Expected an invalid action.');
            } catch (InvalidCombatAction) {
                $this->assertSame($before, $state->toArray());
            }
        }
    }

    public function test_defend_reduces_damage_until_the_next_round_starts(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20), $this->ship('e2', speed: 10)]);

        $engine->act($state, CombatAction::defend());
        $this->assertSame([28], $this->damage($engine->act($state, CombatAction::attack(['p1']))), '40 × 70%');
        $engine->act($state, CombatAction::attack(['p1']));

        $this->assertSame(2, $state->round);
        $this->assertSame([], $state->defending);
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame([40], $this->damage($engine->act($state, CombatAction::attack(['p1']))));
    }

    public function test_wait_defers_the_turn_once_per_round(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)]);

        $events = $engine->act($state, CombatAction::wait());
        $this->assertSame(['e1', 'p1'], $state->queue);
        $this->assertSame([CombatEventType::ShipWaited, CombatEventType::TurnStarted], $this->types($events));

        $engine->act($state, CombatAction::defend());
        $this->expectException(InvalidCombatAction::class);
        $engine->act($state, CombatAction::wait());
    }

    public function test_skills_are_instant_once_per_battle_and_block_wait(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['full-broadside', 'deadeye']);

        $engine->act($state, CombatAction::skill('full-broadside'));
        $this->assertSame('p1', $state->active()->id, 'the turn is not consumed');
        $this->assertFalse($engine->canWait($state));
        $this->assertSame(['full-broadside'], $state->usedSkills['player']);

        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('deadeye')), 'one skill per turn');
        $engine->act($state, CombatAction::attack(['e1']));
        $engine->act($state, CombatAction::defend());
        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('full-broadside')), 'once per battle');
        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('rapid-reload')), 'not in the loadout');
    }

    public function test_timed_effects_count_the_affected_ships_completed_turns(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['full-broadside', 'expose-weakness']);

        // Activation turn counts: boosted on this turn and the next one.
        $engine->act($state, CombatAction::skill('full-broadside'));
        $this->assertSame([70], $this->damage($engine->act($state, CombatAction::attack(['e1']))), '40 × 1.75');
        $engine->act($state, CombatAction::defend());
        $engine->act($state, CombatAction::wait());
        $this->assertCount(1, $state->effects, 'Wait does not complete a turn');
        $engine->act($state, CombatAction::attack(['p1']));
        $events = $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame([70], $this->damage($events));
        $this->assertContains(CombatEventType::EffectExpired, $this->types($events));
        $this->assertSame([], $state->effects);

        // An enemy debuff counts the enemy's turns, not the activating ship's.
        $engine->act($state, CombatAction::skill('expose-weakness', ['e1']));
        $this->assertSame([50], $this->damage($engine->act($state, CombatAction::attack(['e1']))), '40 × 1.25');
        $this->assertSame(2, $state->effects[0]->turnsLeft);
        $engine->act($state, CombatAction::attack(['p1']));
        $this->assertSame(1, $state->effects[0]->turnsLeft);
    }

    public function test_rapid_reload_fires_a_60_percent_follow_up_and_survives_defend(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'twin'), $this->ship('e1', speed: 20)], ['rapid-reload']);

        $engine->act($state, CombatAction::skill('rapid-reload'));
        $engine->act($state, CombatAction::defend());
        $this->assertCount(1, $state->effects, 'Defend keeps the buff');
        $engine->act($state, CombatAction::defend());

        $events = $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame([40, 40, 24, 24], $this->damage($events));
        $this->assertSame([], $state->effects, 'consumed by Attack');
    }

    public function test_focused_assault_needs_a_random_weapon_and_focuses_its_hits(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1')], ['focused-assault']);
        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('focused-assault')), 'single-target weapon');

        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'random'), $this->ship('e1'), $this->ship('e2')], ['focused-assault']);
        $engine->act($state, CombatAction::skill('focused-assault'));
        $this->assertSame(1, $engine->attackTargetsToSelect($state, $state->active()));
        $engine->act($state, CombatAction::attack(['e2']));
        $this->assertSame([1000, 880], [$state->hull['e1'], $state->hull['e2']]);
    }

    public function test_emergency_repairs_heals_and_last_stand_needs_low_hull(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['emergency-repairs', 'last-stand']);
        $state->hull['p1'] = 500;

        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('last-stand')), 'hull above 25%');
        $engine->act($state, CombatAction::skill('emergency-repairs'));
        $this->assertSame(800, $state->hull['p1']);
    }

    public function test_an_enemy_fleet_activates_its_loadout_skill_once_from_round_three(): void
    {
        $engine = $this->engine();
        [$state] = $engine->start([$this->ship('p1', speed: 30), $this->ship('e1', speed: 20), $this->ship('e2', speed: 10)], ['enemy' => ['blackwake-terror']]);

        $activations = [];
        foreach ([1, 2, 3, 4] as $round) {
            $this->assertSame($round, $state->round);
            foreach ($engine->submit($state, CombatAction::attack(['e1'])) as $resolved) {
                foreach ($resolved->events as $event) {
                    if ($event->type === CombatEventType::SkillActivated) {
                        $activations[] = [$round, $resolved->combatantId, $event->payload['skill']];
                    }
                }
            }
        }

        $this->assertSame([[3, 'e1', 'blackwake-terror']], $activations);
        $this->assertSame(['blackwake-terror'], $state->usedSkills['enemy']);
        $this->assertSame(['p1'], array_map(fn ($effect) => $effect->combatantId, $state->effects));
    }

    public function test_faction_skills_resolve_through_the_ordinary_skill_rules(): void
    {
        $engine = $this->engine();

        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['crimson-fury']);
        $engine->act($state, CombatAction::skill('crimson-fury'));
        $this->assertSame([48], $this->damage($engine->act($state, CombatAction::attack(['e1']))), '40 × 1.2');

        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20), $this->ship('e2', speed: 10)], ['blackwake-terror']);
        $engine->act($state, CombatAction::skill('blackwake-terror'));
        $this->assertEqualsCanonicalizing(['e1', 'e2'], array_map(fn ($effect) => $effect->combatantId, $state->effects));
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame([32], $this->damage($engine->act($state, CombatAction::attack(['p1']))), '40 × 0.8');

        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('p2', speed: 25), $this->ship('e1', speed: 20)], ['reavers-resilience']);
        $state->hull['p1'] = 500;
        $state->hull['p2'] = 500;
        $engine->act($state, CombatAction::skill('reavers-resilience'));
        $this->assertSame([600, 600], [$state->hull['p1'], $state->hull['p2']]);
        $this->assertCount(2, $state->effects);

        // Royal Command: every surviving ally, once per battle side.
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('p2', speed: 25), $this->ship('e1', speed: 20)], ['royal-command']);
        $engine->act($state, CombatAction::skill('royal-command'));
        $this->assertCount(2, $state->effects);
        $this->assertSame([46], $this->damage($engine->act($state, CombatAction::attack(['e1']))), '40 × 1.15');
        $this->assertThrows(fn () => $engine->act($state, CombatAction::skill('royal-command')), 'once per battle side');
    }

    public function test_soul_harvest_heals_by_a_share_of_the_hull_its_hits_remove(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'twin'), $this->ship('e1', speed: 20), $this->ship('e2', speed: 10)], ['soul-harvest']);
        $state->hull['p1'] = 500;

        // Two hits of 40: 12 hull each.
        $engine->act($state, CombatAction::skill('soul-harvest'));
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame(524, $state->hull['p1']);

        // Overkill does not count: only the 10 hull the target had left.
        $engine->act($state, CombatAction::defend());
        $engine->act($state, CombatAction::defend());
        $state->hull['e1'] = 10;
        $before = $state->hull['p1'];
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame($before + 3, $state->hull['p1']);

        // Never above maximum hull.
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['soul-harvest']);
        $state->hull['p1'] = 995;
        $engine->act($state, CombatAction::skill('soul-harvest'));
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame(1000, $state->hull['p1']);
    }

    public function test_soul_harvest_restores_nothing_on_a_miss(): void
    {
        $engine = $this->engine(hit: false);
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['soul-harvest']);
        $state->hull['p1'] = 500;

        $engine->act($state, CombatAction::skill('soul-harvest'));
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame(500, $state->hull['p1']);
    }

    public function test_level_gap_reduces_every_hit_including_criticals_and_follow_ups(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'twin'), $this->ship('e1', speed: 20, level: 8)], ['rapid-reload']);

        $engine->act($state, CombatAction::skill('rapid-reload'));
        $events = $engine->act($state, CombatAction::attack(['e1']));
        $this->assertSame([32, 32, 19, 19], $this->damage($events), '7 levels below: 20% less, follow-up 40 × 60% × 80%');

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 20, crit: 50), $this->ship('e1', level: 8)]);
        $events = $engine->act($state, CombatAction::attack(['e1']));
        $this->assertContains(CombatEventType::CriticalHit, $this->types($events));
        $this->assertSame([48], $this->damage($events), '40 × 150% × 80%');
    }

    public function test_level_gap_is_resolved_per_target_and_the_same_for_both_sides(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [
            $this->ship('p1', speed: 30, weapon: 'all'), $this->ship('e1', speed: 20, level: 4), $this->ship('e2', level: 9),
        ]);

        $events = $engine->act($state, CombatAction::attack([]));
        $this->assertSame([40, 30], $this->damage($events), '3 levels below is free; 8 below is 25% less');

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('e1', speed: 20), $this->ship('p1', level: 10)]);
        $this->assertSame([28], $this->damage($engine->act($state, CombatAction::attack(['p1']))), 'an enemy 9 levels below deals 30% less');

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 20, level: 30), $this->ship('e1')]);
        $this->assertSame([60], $this->damage($engine->act($state, CombatAction::attack(['e1']))));
    }

    public function test_level_advantage_boosts_accuracy_and_each_critical_and_follow_up(): void
    {
        $this->assertHitChance(66, $this->ship('p1', speed: 30, level: 6), $this->ship('e1', evasion: 40));
        $this->assertHitChance(95, $this->ship('p1', speed: 30, level: 30), $this->ship('e1'));

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'twin', level: 9), $this->ship('e1')], ['rapid-reload']);
        $engine->act($state, CombatAction::skill('rapid-reload'));
        $this->assertSame([50, 50, 30, 30], $this->damage($engine->act($state, CombatAction::attack(['e1']))));

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('e1', speed: 30, crit: 50, level: 8), $this->ship('p1')]);
        $this->assertSame([72], $this->damage($engine->act($state, CombatAction::attack(['p1']))));
    }

    public function test_level_gap_lowers_the_hit_chance_before_its_limits(): void
    {
        $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::evens()));
        $state = $this->start($engine, [$this->ship('p1', speed: 20, level: 3), $this->ship('e1', evasion: 40, level: 9)]);
        $this->assertSame([34], $this->damage($engine->act($state, CombatAction::attack(['e1']))), '60% - 9 = 51% beats a 0.502 roll; 15% less damage');

        $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::evens()));
        $state = $this->start($engine, [$this->ship('p1', speed: 20, level: 1), $this->ship('e1', evasion: 40, level: 8)]);
        $this->assertContains(CombatEventType::AttackMissed, $this->types($engine->act($state, CombatAction::attack(['e1']))), '60% - 12 = 48%');

        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 20, level: 1), $this->ship('e1', evasion: 50, level: 40)]);
        $this->assertSame([20], $this->damage($engine->act($state, CombatAction::attack(['e1']))), 'the 10% floor holds; 50% less damage');
    }

    private function lands(float $roll, Combatant $attacker, Combatant $target, array $effects): bool
    {
        $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::at($roll)));
        $state = $this->start($engine, [$attacker, $target]);
        $state->effects = $effects;

        return in_array(CombatEventType::AttackHit, $this->types($engine->act($state, CombatAction::attack([$target->id]))), true);
    }

    private function assertHitChance(int $percent, Combatant $attacker, Combatant $target, array $effects = []): void
    {
        $this->assertTrue($this->lands(($percent - 0.5) / 100, $attacker, $target, $effects), "hits just below {$percent}%");
        $this->assertFalse($this->lands(($percent + 0.5) / 100, $attacker, $target, $effects), "misses just above {$percent}%");
    }

    private function effect(string $id, string $skill, array $modifiers): Effect
    {
        return new Effect($id, $skill, $modifiers, 2);
    }

    public function test_long_gun_offsets_evasion_but_respects_the_hit_chance_cap(): void
    {
        $accuracy = (new WeaponCatalog)->find('long-gun')->type->baseAccuracy;
        $attacker = $this->ship('p1', speed: 30, accuracy: 105, weaponAccuracy: $accuracy);

        $this->assertHitChance(95, $attacker, $this->ship('e1', evasion: 20));
        $this->assertHitChance(86, $attacker, $this->ship('e1', evasion: 40));
    }

    public function test_temporary_accuracy_and_evasion_apply_on_top_of_the_permanent_caps(): void
    {
        $deadeye = $this->effect('p1', 'deadeye', ['accuracy' => 20]);
        $suppressed = $this->effect('p1', 'suppressing-fire', ['accuracy' => -20]);
        $deceptive = $this->effect('e1', 'deceptive-tactics', ['evasion' => 15, 'accuracy' => 15]);
        $scatter = fn () => $this->ship('p1', speed: 30, accuracy: 150, weaponAccuracy: 80);
        $target = fn () => $this->ship('e1', evasion: 50);

        $this->assertHitChance(70, $scatter(), $target());
        $this->assertHitChance(86, $scatter(), $target(), [$deadeye]);
        $this->assertHitChance(70, $scatter(), $target(), [$deadeye, $suppressed]);
        $this->assertHitChance(55, $scatter(), $target(), [$deceptive]);
        $this->assertTrue($this->lands(0.945, $this->ship('p1', speed: 30, accuracy: 150), $target(), [$deadeye]), 'Long Gun with Deadeye reaches the 95% limit');
        $this->assertFalse($this->lands(0.955, $this->ship('p1', speed: 30, accuracy: 150), $target(), [$deadeye]));
        $this->assertHitChance(10, $this->ship('p1', speed: 30, weaponAccuracy: 55), $target());
    }

    public function test_level_penalty_and_debuffs_resolve_before_the_hit_chance_limits(): void
    {
        $this->assertHitChance(58, $this->ship('p1', speed: 30, accuracy: 150, weaponAccuracy: 80), $this->ship('e1', evasion: 50, level: 8));
        $this->assertHitChance(50, $this->ship('p1', speed: 30, weaponAccuracy: 50), $this->ship('e1', evasion: 10), [$this->effect('e1', 'exposed', ['evasion' => -30])]);
    }

    public function test_capped_accuracy_takes_debuffs_and_returns_once_they_expire(): void
    {
        $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::at(0.70)));
        $stats = Combatant::capped(new ShipStats(1000, 20, 0, 160, 0, 20, 0, 150, 0));
        $enemy = new Combatant(...[...get_object_vars($this->ship('e1', weaponAccuracy: 50)), 'stats' => $stats]);
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $enemy], ['suppressing-fire']);

        $engine->act($state, CombatAction::skill('suppressing-fire', ['e1']));
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertContains(CombatEventType::AttackMissed, $this->types($engine->act($state, CombatAction::attack(['p1']))), '130 × 50% = 65%');
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertContains(CombatEventType::AttackMissed, $this->types($engine->act($state, CombatAction::attack(['p1']))));
        $this->assertSame([], $state->effects);
        $engine->act($state, CombatAction::attack(['e1']));
        $this->assertContains(CombatEventType::AttackHit, $this->types($engine->act($state, CombatAction::attack(['p1']))), '150 × 50% = 75%');
        $this->assertSame(150, $state->combatant('e1')->stats->accuracy);
    }

    public function test_deadeye_expires_back_to_the_permanent_hit_chance(): void
    {
        $engine = new CombatEngine(randomizer: new Randomizer(FixedRolls::at(0.78)));
        $state = $this->start($engine, [$this->ship('p1', speed: 30, accuracy: 150, weaponAccuracy: 80), $this->ship('e1', evasion: 50)], ['deadeye']);

        $engine->act($state, CombatAction::skill('deadeye'));
        $this->assertContains(CombatEventType::AttackHit, $this->types($engine->act($state, CombatAction::attack(['e1']))), '86%');
        $engine->act($state, CombatAction::attack(['p1']));
        $this->assertContains(CombatEventType::AttackHit, $this->types($engine->act($state, CombatAction::attack(['e1']))));
        $this->assertSame([], $state->effects);
        $engine->act($state, CombatAction::attack(['p1']));
        $this->assertContains(CombatEventType::AttackMissed, $this->types($engine->act($state, CombatAction::attack(['e1']))), '70%');
        $this->assertSame(150, $state->combatant('p1')->stats->accuracy);
    }

    public function test_destroying_the_last_enemy_is_victory(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30, weapon: 'all'), $this->ship('e1', hull: 40), $this->ship('e2', hull: 30)]);

        $events = $engine->act($state, CombatAction::attack());

        $this->assertSame(BattleOutcome::Victory, $state->outcome);
        $this->assertSame([], $state->queue);
        $types = $this->types($events);
        $this->assertSame(2, count(array_keys($types, CombatEventType::ShipDestroyed, true)));
        $this->assertSame(CombatEventType::BattleEnded, end($types));
        $this->assertThrows(fn () => $engine->act($state, CombatAction::defend()), 'battle over');
    }

    public function test_no_victor_after_round_50_is_a_round_limit_loss(): void
    {
        $engine = $this->engine(hit: false);
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)]);

        while (! $state->isOver()) {
            $engine->act($state, CombatAction::defend());
        }

        $this->assertSame(BattleOutcome::RoundLimit, $state->outcome);
        $this->assertSame(CombatEngine::MAX_ROUNDS, $state->round);
    }

    public function test_escape_ends_the_battle(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 10), $this->ship('e1', speed: 20)]);

        $engine->act($state, CombatAction::escape());

        $this->assertSame(BattleOutcome::Escaped, $state->outcome);
    }

    public function test_submit_resolves_enemy_turns_after_the_player(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20), $this->ship('e2', speed: 10), $this->ship('p2', speed: 5)]);

        $resolved = $engine->submit($state, CombatAction::defend());

        $this->assertSame('p2', $state->active()->id);
        $this->assertSame([[Side::Player, 'p1'], [Side::Enemy, 'e1'], [Side::Enemy, 'e2']], array_map(fn ($r) => [$r->side, $r->combatantId], $resolved));
        $this->assertSame(CombatEventType::AttackStarted, $resolved[1]->events[0]->type);
    }

    public function test_submit_refuses_when_an_enemy_is_active(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 10), $this->ship('e1', speed: 20)]);

        $this->expectException(InvalidCombatAction::class);
        $engine->submit($state, CombatAction::defend());
    }

    public function test_a_badly_damaged_enemy_may_defend_but_not_two_rounds_running(): void
    {
        // Rolls of 0 make the defend roll succeed.
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)]);
        $state->hull['e1'] = 300;

        $resolved = $engine->submit($state, CombatAction::defend());
        $this->assertSame(ActionType::Defend, $resolved[1]->action->type);
        $this->assertSame(1000, $state->hull['p1']);

        // Next round it defended last round, so it attacks; round 3 then starts with only p1 having defended in round 2.
        $resolved = $engine->submit($state, CombatAction::defend());
        $this->assertSame(ActionType::Attack, $resolved[1]->action->type);
        $this->assertSame(['p1'], $state->defendedLastRound);

        // The round after, it may defend again.
        $resolved = $engine->submit($state, CombatAction::defend());
        $this->assertSame(ActionType::Defend, $resolved[1]->action->type);
    }

    public function test_a_badly_damaged_enemy_attacks_when_the_defend_roll_fails(): void
    {
        // Rolls near 1 make the defend roll fail.
        $engine = $this->engine(hit: false);
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)]);
        $state->hull['e1'] = 300;

        $resolved = $engine->submit($state, CombatAction::defend());

        $this->assertSame(ActionType::Attack, $resolved[1]->action->type);
    }

    public function test_a_healthy_enemy_always_attacks(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)]);
        $state->hull['e1'] = 301;

        $resolved = $engine->submit($state, CombatAction::defend());

        $this->assertSame(ActionType::Attack, $resolved[1]->action->type);
    }

    public function test_state_survives_a_round_trip(): void
    {
        $engine = $this->engine();
        $state = $this->start($engine, [$this->ship('p1', speed: 30), $this->ship('e1', speed: 20)], ['full-broadside']);
        $engine->act($state, CombatAction::skill('full-broadside'));

        $copy = BattleState::fromArray(json_decode(json_encode($state->toArray()), true));

        $this->assertEquals($state, $copy);
    }

    public function test_every_catalog_weapon_builds_a_combatant(): void
    {
        $design = (new ShipCatalog)->all()[0];

        foreach ((new WeaponCatalog)->all() as $index => $weapon) {
            $combatant = Combatant::fromShip("p{$index}", Side::Player, 0, 'Test', $design, new ShipUpgrades, $weapon, 10, 1);
            $this->assertEqualsWithDelta($weapon->baseDamage(10), $combatant->weapon->damage, 1e-9);
            $this->assertLessThanOrEqual(Combatant::STAT_CAPS['evasion'], $combatant->stats->evasion);
        }
    }

    private function assertThrows(callable $action, string $message): void
    {
        try {
            $action();
        } catch (InvalidCombatAction) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail("Expected an invalid action: {$message}.");
    }
}
