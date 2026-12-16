<?php

namespace Tests\Unit;

use App\Combat\BattleState;
use App\Combat\CombatAction;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\CombatEvent;
use App\Combat\CombatEventType;
use App\Combat\CombatWeapon;
use App\Combat\ResolvedAction;
use App\Combat\Side;
use App\Data\BossSkill;
use App\Data\ShipStats;
use App\Enums\BossRole;
use App\Enums\ShipType;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use App\Enums\WeaponRarity;
use App\Enums\WeaponTargeting;
use PHPUnit\Framework\TestCase;
use Random\Randomizer;
use Tests\FixedRolls;

class BossSkillTest extends TestCase
{
    private function engine(): CombatEngine
    {
        return new CombatEngine(randomizer: new Randomizer(FixedRolls::hits()));
    }

    /** A ship whose hit deals exactly 40 damage against 0 defense. */
    private function ship(string $id, int $speed = 10, int $hull = 1000, ?BossRole $role = null): Combatant
    {
        return new Combatant(
            id: $id,
            side: str_starts_with($id, 'p') ? Side::Player : Side::Enemy,
            position: (int) substr($id, 1),
            name: $id,
            designId: 'crimson-corsairs-sloop',
            shipType: ShipType::Sloop,
            level: 1,
            stats: new ShipStats($hull, 20, 0, 100, 0, $speed, 0, 150, 0),
            weapon: new CombatWeapon('single', 'single', WeaponRarity::Common, 0, 20.0, 100, WeaponTargeting::SingleTarget, 1),
            role: $role,
        );
    }

    private function skill(string $id, int $threshold, array $modifiers = [], int $duration = 0, SkillTarget $target = SkillTarget::Self, int $heal = 0): BossSkill
    {
        return new BossSkill($id, ucfirst($id), $id, $threshold, $target, $modifiers, $duration, $heal);
    }

    /**
     * The player ship p1 (faster) against the flagship e1 and any escorts.
     *
     * @param  list<BossSkill>  $skills
     * @param  list<Combatant>  $escorts
     */
    private function battle(CombatEngine $engine, array $skills, int $flagshipHull, array $escorts = [], int $playerSpeed = 20): BattleState
    {
        $flagship = $this->ship('e1', role: BossRole::Flagship);
        [$state] = $engine->start([$this->ship('p1', $playerSpeed), $flagship, ...$escorts], [], ['e1' => $skills]);
        $state->hull['e1'] = $flagshipHull;

        return $state;
    }

    /** @param  list<ResolvedAction>  $resolved */
    private function events(array $resolved, ?string $actor = null): array
    {
        return array_merge(...array_map(
            fn (ResolvedAction $action) => $actor === null || $action->combatantId === $actor ? $action->events : [],
            $resolved,
        ));
    }

    /** @return list<string> */
    private function activated(array $events): array
    {
        return array_values(array_map(
            fn (CombatEvent $event) => $event->payload['skill'],
            array_filter($events, fn (CombatEvent $event) => $event->type === CombatEventType::SkillActivated),
        ));
    }

    private function damageTo(array $events, string $target): array
    {
        return array_values(array_map(
            fn (CombatEvent $event) => $event->payload['amount'],
            array_filter($events, fn (CombatEvent $event) => $event->type === CombatEventType::DamageApplied && $event->payload['target'] === $target),
        ));
    }

    public function test_a_skill_activates_at_its_threshold_before_the_flagship_acts(): void
    {
        $engine = $this->engine();
        $state = $this->battle($engine, [$this->skill('broadside', 50, [SkillModifier::DamageDealt->value => 40], 2)], 541);

        // 541 - 40 = 501: still above half hull.
        $resolved = $engine->submit($state, CombatAction::attack(['e1']));
        $this->assertSame([], $this->activated($this->events($resolved)));

        $resolved = $engine->submit($state, CombatAction::attack(['e1']));
        $events = $this->events($resolved, 'e1');
        $this->assertSame(['broadside'], $this->activated($events));
        $this->assertSame(CombatEventType::SkillActivated, $events[0]->type);
        $this->assertSame([56], $this->damageTo($events, 'p1'));
        $this->assertSame(['broadside'], $state->usedSkills['enemy']);
    }

    public function test_the_highest_threshold_goes_first_and_one_skill_activates_per_turn(): void
    {
        $engine = $this->engine();
        $skills = [
            $this->skill('bulkheads', 30, heal: 20),
            $this->skill('bastion', 75, [SkillModifier::DamageTaken->value => -35], 2),
        ];
        $state = $this->battle($engine, $skills, 240);

        $this->assertSame(['bastion'], $this->activated($this->events($engine->submit($state, CombatAction::attack(['e1'])))));
        $this->assertSame(['bulkheads'], $this->activated($this->events($engine->submit($state, CombatAction::attack(['e1'])))));
        $this->assertSame([], $this->activated($this->events($engine->submit($state, CombatAction::attack(['e1'])))));
        $this->assertSame(['bastion', 'bulkheads'], $state->usedSkills['enemy']);
    }

    public function test_healing_never_exceeds_maximum_hull(): void
    {
        $engine = $this->engine();
        $state = $this->battle($engine, [$this->skill('patch', 100, heal: 20)], 990);

        $events = $this->events($engine->submit($state, CombatAction::attack(['e1'])), 'e1');
        $healing = array_values(array_filter($events, fn (CombatEvent $event) => $event->type === CombatEventType::HealingApplied));
        $this->assertSame(50, $healing[0]->payload['amount']);
        $this->assertSame(1000, $healing[0]->payload['hull']);
    }

    public function test_fleet_buffs_reach_every_surviving_ally_with_their_own_durations_and_escorts_never_activate(): void
    {
        $engine = $this->engine();
        $skills = [$this->skill('storm', 75, [SkillModifier::DamageDealt->value => 20], 2, SkillTarget::Allies)];
        $state = $this->battle($engine, $skills, 700, [$this->ship('e2', 5, role: BossRole::Escort)]);

        $resolved = $engine->submit($state, CombatAction::attack(['e1']));
        $this->assertSame(['storm'], $this->activated($this->events($resolved)));
        $this->assertSame([], $this->activated($this->events($resolved, 'e2')));
        // e1 attacked once (1 turn left); e2 attacked once too, so both tick independently.
        $turns = [];
        foreach ($state->effects as $effect) {
            $turns[$effect->combatantId] = $effect->turnsLeft;
        }
        $this->assertSame(['e1' => 1, 'e2' => 1], $turns);
        $this->assertSame([48], $this->damageTo($this->events($resolved, 'e2'), 'p1'));
    }

    public function test_a_current_turn_volley_fires_once_and_expires_and_a_badly_damaged_flagship_still_attacks(): void
    {
        $engine = $this->engine();
        $skills = [$this->skill('barrage', 35, [SkillModifier::FollowUpVolley->value => 60], BossSkill::CURRENT_TURN)];
        // At 20% hull the fixed rolls would otherwise make the enemy defend.
        $state = $this->battle($engine, $skills, 240);

        $events = $this->events($engine->submit($state, CombatAction::attack(['e1'])), 'e1');
        $this->assertSame([40, 24], $this->damageTo($events, 'p1'));
        $this->assertSame([], $state->effectsOn('e1'));

        // The next turn the flagship, still badly damaged and without a volley, defends.
        $events = $this->events($engine->submit($state, CombatAction::attack(['e1'])), 'e1');
        $this->assertSame([], $this->damageTo($events, 'p1'));
    }

    public function test_speed_effects_change_initiative_from_the_next_round(): void
    {
        $engine = $this->engine();
        $skills = [$this->skill('winds', 70, [SkillModifier::Speed->value => 15], 2, SkillTarget::Allies)];
        $state = $this->battle($engine, $skills, 700, playerSpeed: 11);

        $resolved = $engine->submit($state, CombatAction::attack(['e1']));
        $rounds = array_values(array_filter($this->events($resolved), fn (CombatEvent $event) => $event->type === CombatEventType::RoundStarted));
        $this->assertSame(['e1', 'p1'], $rounds[0]->payload['queue']);
    }

    public function test_boss_skills_and_their_use_survive_a_round_trip(): void
    {
        $engine = $this->engine();
        $state = $this->battle($engine, [$this->skill('broadside', 50, [SkillModifier::DamageDealt->value => 40], 2)], 500);
        $engine->submit($state, CombatAction::attack(['e1']));

        $restored = BattleState::fromArray(json_decode(json_encode($state->toArray()), true));
        $this->assertEquals($state, $restored);
        $this->assertSame(BossRole::Flagship, $restored->combatant('e1')->role);
    }
}
