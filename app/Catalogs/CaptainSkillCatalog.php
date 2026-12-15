<?php

namespace App\Catalogs;

use App\Data\CaptainSkill;
use App\Enums\SkillCategory;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use App\Enums\WeaponTargeting;

/** Authoritative captain skill definitions (references/SKILL_PLAN.md). Independent of captain characters. */
final readonly class CaptainSkillCatalog
{
    /** Turns most temporary skill effects last. */
    public const EFFECT_TURNS = 2;

    /** @var array<string, CaptainSkill> */
    private array $skills;

    public function __construct()
    {
        $turns = self::EFFECT_TURNS;

        $skills = [
            new CaptainSkill(
                id: 'full-broadside',
                name: 'Full Broadside',
                description: 'Increases weapon damage by 75% for 2 turns.',
                category: SkillCategory::OffensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::DamageDealt->value => 75],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'deadeye',
                name: 'Deadeye',
                description: 'Increases accuracy by 20 percentage points for 2 turns.',
                category: SkillCategory::AccuracyBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::Accuracy->value => 20],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'evasive-maneuver',
                name: 'Evasive Maneuver',
                description: 'Increases evasion by 15 percentage points for 2 turns.',
                category: SkillCategory::DefensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::Evasion->value => 15],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'armor-piercing',
                name: 'Armor Piercing',
                description: 'Ignores 60% of the target\'s armor for 2 turns.',
                category: SkillCategory::OffensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::ArmorIgnored->value => 60],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'emergency-repairs',
                name: 'Emergency Repairs',
                description: 'Restores 30% of maximum hull HP.',
                category: SkillCategory::Recovery,
                target: SkillTarget::Self,
                healPercent: 30,
            ),
            new CaptainSkill(
                id: 'rapid-reload',
                name: 'Rapid Reload',
                description: 'Fires the equipped weapon twice, at 100% and then 60% of normal damage.',
                category: SkillCategory::OffensiveAction,
                target: SkillTarget::Weapon,
                attackPercents: [100, 60],
            ),
            new CaptainSkill(
                id: 'expose-weakness',
                name: 'Expose Weakness',
                description: 'A selected enemy takes 25% more damage for 2 turns.',
                category: SkillCategory::OffensiveDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::DamageTaken->value => 25],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'suppressing-fire',
                name: 'Suppressing Fire',
                description: 'Reduces a selected enemy\'s accuracy by 20 percentage points for 2 turns.',
                category: SkillCategory::AccuracyDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::Accuracy->value => -20],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'crippling-shot',
                name: 'Crippling Shot',
                description: 'Reduces a selected enemy\'s outgoing damage by 25% for 2 turns.',
                category: SkillCategory::OffensiveDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::DamageDealt->value => -25],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'focused-assault',
                name: 'Focused Assault',
                description: 'Fires the equipped weapon, directing all of its random hits at a selected enemy.',
                category: SkillCategory::TargetingAction,
                target: SkillTarget::Enemy,
                attackPercents: [100],
                requiredTargeting: WeaponTargeting::RandomTargets,
            ),
            new CaptainSkill(
                id: 'rally-the-fleet',
                name: 'Rally the Fleet',
                description: 'Increases weapon damage of all allied ships by 15% for 2 turns.',
                category: SkillCategory::FleetOffensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageDealt->value => 15],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'defensive-formation',
                name: 'Defensive Formation',
                description: 'Reduces damage taken by all allied ships by 20% for 2 turns.',
                category: SkillCategory::FleetDefensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageTaken->value => -20],
                duration: $turns,
            ),
            new CaptainSkill(
                id: 'last-stand',
                name: 'Last Stand',
                description: 'At or below 25% hull HP: increases weapon damage by 50% and reduces damage taken by 25% for 2 turns.',
                category: SkillCategory::ConditionalHybridBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::DamageDealt->value => 50, SkillModifier::DamageTaken->value => -25],
                duration: $turns,
                maxHullPercent: 25,
            ),
        ];

        $byId = [];
        foreach ($skills as $skill) {
            $byId[$skill->id] = $skill;
        }

        $this->skills = $byId;
    }

    /** @return list<CaptainSkill> */
    public function all(): array
    {
        return array_values($this->skills);
    }

    public function find(string $id): ?CaptainSkill
    {
        return $this->skills[$id] ?? null;
    }
}
