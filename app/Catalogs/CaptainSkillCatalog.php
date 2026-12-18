<?php

namespace App\Catalogs;

use App\Data\CaptainSkill;
use App\Enums\ShipFaction;
use App\Enums\SkillCategory;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;
use App\Enums\WeaponTargeting;
use LogicException;

/**
 * Authoritative player battle skill definitions, with their research requirements. Independent of captain characters.
 * Universal skills are researched; each selectable faction also has one exclusive skill granted at onboarding.
 */
final readonly class CaptainSkillCatalog
{
    /** Turns most temporary skill effects last. */
    public const EFFECT_TURNS = 2;

    /**
     * Provisional research cost (gold) and duration (hours) of each sea's skill batch.
     *
     * @var array<string, array{int, int}>
     */
    public const RESEARCH = [
        'lantern-sea' => [10_000, 4],
        'trade-wind-sea' => [20_000, 6],
        'ironwater-sea' => [60_000, 8],
        'stormglass-sea' => [150_000, 10],
        'far-horizon-sea' => [400_000, 12],
    ];

    /** Which sea's batch each skill belongs to. */
    private const BATCHES = [
        'full-broadside' => 'lantern-sea',
        'deadeye' => 'lantern-sea',
        'evasive-maneuver' => 'lantern-sea',
        'emergency-repairs' => 'lantern-sea',
        'armor-piercing' => 'trade-wind-sea',
        'rapid-reload' => 'trade-wind-sea',
        'expose-weakness' => 'trade-wind-sea',
        'suppressing-fire' => 'ironwater-sea',
        'crippling-shot' => 'ironwater-sea',
        'focused-assault' => 'ironwater-sea',
        'rally-the-fleet' => 'stormglass-sea',
        'defensive-formation' => 'stormglass-sea',
        'last-stand' => 'far-horizon-sea',
    ];

    /** @var array<string, CaptainSkill> */
    private array $skills;

    public function __construct()
    {
        $turns = self::EFFECT_TURNS;
        // Adds each skill's research requirements from its sea's batch.
        $define = function (string $id, mixed ...$definition): CaptainSkill {
            $seaId = self::BATCHES[$id];
            [$cost, $hours] = self::RESEARCH[$seaId];

            return new CaptainSkill(...['id' => $id, 'seaId' => $seaId, 'researchCost' => $cost, 'researchHours' => $hours, ...$definition]);
        };

        $skills = [
            $define(
                id: 'full-broadside',
                name: 'Full Broadside',
                description: 'Increases weapon damage by 75% for 2 turns.',
                category: SkillCategory::OffensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::DamageDealt->value => 75],
                duration: $turns,
            ),
            $define(
                id: 'deadeye',
                name: 'Deadeye',
                description: 'Increases accuracy by 20 percentage points for 2 turns.',
                category: SkillCategory::AccuracyBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::Accuracy->value => 20],
                duration: $turns,
            ),
            $define(
                id: 'evasive-maneuver',
                name: 'Evasive Maneuver',
                description: 'Increases evasion by 15 percentage points for 2 turns.',
                category: SkillCategory::DefensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::Evasion->value => 15],
                duration: $turns,
            ),
            $define(
                id: 'armor-piercing',
                name: 'Armor Piercing',
                description: 'Ignores 60% of the target\'s armor for 2 turns.',
                category: SkillCategory::OffensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::ArmorIgnored->value => 60],
                duration: $turns,
            ),
            $define(
                id: 'emergency-repairs',
                name: 'Emergency Repairs',
                description: 'Restores 30% of maximum hull HP.',
                category: SkillCategory::Recovery,
                target: SkillTarget::Self,
                healPercent: 30,
            ),
            $define(
                id: 'rapid-reload',
                name: 'Rapid Reload',
                description: 'The ship\'s next attack fires the equipped weapon a second time, at 60% of normal damage.',
                category: SkillCategory::OffensiveBuff,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::FollowUpVolley->value => 60],
                duration: 1,
            ),
            $define(
                id: 'expose-weakness',
                name: 'Expose Weakness',
                description: 'A selected enemy takes 25% more damage for 2 turns.',
                category: SkillCategory::OffensiveDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::DamageTaken->value => 25],
                duration: $turns,
            ),
            $define(
                id: 'suppressing-fire',
                name: 'Suppressing Fire',
                description: 'Reduces a selected enemy\'s accuracy by 20 percentage points for 2 turns.',
                category: SkillCategory::AccuracyDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::Accuracy->value => -20],
                duration: $turns,
            ),
            $define(
                id: 'crippling-shot',
                name: 'Crippling Shot',
                description: 'Reduces a selected enemy\'s outgoing damage by 25% for 2 turns.',
                category: SkillCategory::OffensiveDebuff,
                target: SkillTarget::Enemy,
                modifiers: [SkillModifier::DamageDealt->value => -25],
                duration: $turns,
            ),
            $define(
                id: 'focused-assault',
                name: 'Focused Assault',
                description: 'The ship\'s next attack directs all of the equipped weapon\'s random hits at a selected enemy.',
                category: SkillCategory::TargetingAction,
                target: SkillTarget::Self,
                modifiers: [SkillModifier::FocusedFire->value => 100],
                duration: 1,
                requiredTargeting: WeaponTargeting::RandomTargets,
            ),
            $define(
                id: 'rally-the-fleet',
                name: 'Rally the Fleet',
                description: 'Increases weapon damage of all allied ships by 15% for 2 turns.',
                category: SkillCategory::FleetOffensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageDealt->value => 15],
                duration: $turns,
            ),
            $define(
                id: 'defensive-formation',
                name: 'Defensive Formation',
                description: 'Reduces damage taken by all allied ships by 20% for 2 turns.',
                category: SkillCategory::FleetDefensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageTaken->value => -20],
                duration: $turns,
            ),
            $define(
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

        // One exclusive skill per selectable faction: free, never researched, outside the loadout presets.
        $exclusive = fn (ShipFaction $faction, mixed ...$definition): CaptainSkill => new CaptainSkill(
            ...['faction' => $faction, 'seaId' => null, 'researchCost' => 0, 'researchHours' => 0, 'duration' => $turns, ...$definition],
        );

        array_push(
            $skills,
            $exclusive(
                ShipFaction::CrimsonCorsairs,
                id: 'crimson-fury',
                name: 'Crimson Fury',
                description: 'Increases weapon damage of all allied ships by 20% and their accuracy by 10 percentage points for 2 turns.',
                category: SkillCategory::FleetOffensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageDealt->value => 20, SkillModifier::Accuracy->value => 10],
            ),
            $exclusive(
                ShipFaction::BlackwakeBrotherhood,
                id: 'blackwake-terror',
                name: 'Blackwake Terror',
                description: 'Reduces outgoing damage of all enemy ships by 20% and their accuracy by 10 percentage points for 2 turns.',
                category: SkillCategory::OffensiveDebuff,
                target: SkillTarget::Enemies,
                modifiers: [SkillModifier::DamageDealt->value => -20, SkillModifier::Accuracy->value => -10],
            ),
            $exclusive(
                ShipFaction::VioletCovenant,
                id: 'deceptive-tactics',
                name: 'Deceptive Tactics',
                description: 'Increases evasion of all allied ships by 15 and their accuracy by 15 percentage points for 2 turns.',
                category: SkillCategory::FleetDefensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::Evasion->value => 15, SkillModifier::Accuracy->value => 15],
            ),
            $exclusive(
                ShipFaction::SapphireMarauders,
                id: 'riding-the-tide',
                name: 'Riding the Tide',
                description: 'Increases evasion of all allied ships by 15 percentage points and their weapon damage by 15% for 2 turns.',
                category: SkillCategory::FleetOffensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::Evasion->value => 15, SkillModifier::DamageDealt->value => 15],
            ),
            $exclusive(
                ShipFaction::EmeraldReavers,
                id: 'reavers-resilience',
                name: 'Reaver\'s Resilience',
                description: 'Restores 10% of maximum hull HP of all allied ships and reduces their damage taken by 20% for 2 turns.',
                category: SkillCategory::Recovery,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageTaken->value => -20],
                healPercent: 10,
            ),
            $exclusive(
                ShipFaction::RoyalLionArmada,
                id: 'royal-command',
                name: 'Royal Command',
                description: 'Increases weapon damage of all allied ships by 15% and reduces their damage taken by 15% for 2 turns.',
                category: SkillCategory::FleetDefensiveBuff,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::DamageDealt->value => 15, SkillModifier::DamageTaken->value => -15],
            ),
            // Dreadtide Legion is not selectable yet; its skill is defined ahead and testable in the simulator.
            $exclusive(
                ShipFaction::DreadtideLegion,
                id: 'soul-harvest',
                name: 'Soul Harvest',
                description: 'Each hit by any allied ship restores its hull HP equal to 30% of the damage dealt for 2 turns.',
                category: SkillCategory::OffensiveRecovery,
                target: SkillTarget::Allies,
                modifiers: [SkillModifier::LifeSteal->value => 30],
            ),
        );

        foreach (ShipFaction::cases() as $faction) {
            $owned = array_filter($skills, fn (CaptainSkill $skill): bool => $skill->faction === $faction);
            if (count($owned) !== 1) {
                throw new LogicException("Faction [{$faction->value}] needs exactly one exclusive skill.");
            }
        }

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

    /** @return list<CaptainSkill> Skills every player can research. */
    public function universal(): array
    {
        return array_values(array_filter($this->skills, fn (CaptainSkill $skill): bool => ! $skill->isExclusive()));
    }

    public function forFaction(ShipFaction $faction): ?CaptainSkill
    {
        foreach ($this->skills as $skill) {
            if ($skill->faction === $faction) {
                return $skill;
            }
        }

        return null;
    }

    /** @return list<CaptainSkill> The universal skills plus the faction's exclusive skill. */
    public function availableTo(ShipFaction $faction): array
    {
        $exclusive = $this->forFaction($faction);

        return $exclusive === null ? $this->universal() : [...$this->universal(), $exclusive];
    }
}
