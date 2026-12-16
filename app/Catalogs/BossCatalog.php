<?php

namespace App\Catalogs;

use App\Data\BossCombatant;
use App\Data\BossDefinition;
use App\Data\BossSkill;
use App\Enums\BossRole;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Enums\SkillModifier;
use App\Enums\SkillTarget;

/** The five major bosses (references/plans/BOSS_PROGRESSION_PLAN.md), one guarding the end of each sea. */
final readonly class BossCatalog
{
    /** @var array<string, BossDefinition> */
    private array $bosses;

    public function __construct()
    {
        $damage = SkillModifier::DamageDealt->value;
        $taken = SkillModifier::DamageTaken->value;
        $volley = SkillModifier::FollowUpVolley->value;
        $turn = BossSkill::CURRENT_TURN;

        $bosses = [
            new BossDefinition(
                id: 'black-lantern',
                missionId: 'lantern-sea-boss',
                seaId: 'lantern-sea',
                name: 'The Black Lantern',
                description: 'A notorious raider responsible for extinguishing the coastal beacons and ambushing passing merchant ships.',
                requiredLevel: 10,
                combatants: [
                    new BossCombatant('Beacon Stalker', BossRole::Escort, ShipType::Sloop, 8, 'long-gun', 7),
                    new BossCombatant('The Black Lantern', BossRole::Flagship, ShipType::Brig, 10, 'heavy-cannon', 9),
                ],
                hullPercent: 140,
                attackPercent: 110,
                defensePercent: 105,
                skills: [
                    new BossSkill('black-broadside', 'Black Broadside', '+40% outgoing damage for 2 turns.', 50, SkillTarget::Self, [$damage => 40], 2),
                ],
                xp: 2_000,
                gold: 30_000,
                background: 'fog',
                faction: ShipFaction::BlackwakeBrotherhood,
            ),
            new BossDefinition(
                id: 'windreaver',
                missionId: 'trade-wind-sea-boss',
                seaId: 'trade-wind-sea',
                name: 'The Windreaver',
                description: 'A corsair admiral commanding a fast-moving fleet that controls the merchant passages and demands tribute from passing ships.',
                requiredLevel: 20,
                combatants: [
                    new BossCombatant('Gale Runner', BossRole::Escort, ShipType::Sloop, 18, 'precision-swivel-gun', 7),
                    new BossCombatant('Tradebreaker', BossRole::Escort, ShipType::Brig, 19, 'reinforced-twin-cannon', 8),
                    new BossCombatant('The Windreaver', BossRole::Flagship, ShipType::Frigate, 20, 'precision-long-gun', 9),
                ],
                hullPercent: 150,
                attackPercent: 115,
                defensePercent: 110,
                skills: [
                    new BossSkill('ride-the-winds', 'Ride the Winds', 'Every surviving ship of the fleet gains +15 evasion and +15% speed for 2 turns.', 70, SkillTarget::Allies, [SkillModifier::Evasion->value => 15, SkillModifier::Speed->value => 15], 2),
                ],
                xp: 4_000,
                gold: 60_000,
                background: 'overcast',
                faction: ShipFaction::SapphireMarauders,
            ),
            new BossDefinition(
                id: 'iron-tyrant',
                missionId: 'ironwater-sea-boss',
                seaId: 'ironwater-sea',
                name: 'The Iron Tyrant',
                description: 'An armored warlord ruling the wreck-strewn heart of the seas through overwhelming firepower and nearly impenetrable defenses.',
                requiredLevel: 30,
                combatants: [
                    new BossCombatant('Iron Sentinel', BossRole::Escort, ShipType::Frigate, 29, 'ironfang', 8),
                    new BossCombatant('Wreck Guardian', BossRole::Escort, ShipType::Frigate, 28, 'broadside-reaper', 7),
                    new BossCombatant('The Iron Tyrant', BossRole::Flagship, ShipType::Galleon, 30, 'hullbreaker', 9),
                ],
                hullPercent: 175,
                attackPercent: 120,
                defensePercent: 125,
                skills: [
                    new BossSkill('iron-bastion', 'Iron Bastion', '-35% incoming damage for 2 turns.', 75, SkillTarget::Self, [$taken => -35], 2),
                    new BossSkill('reinforced-bulkheads', 'Reinforced Bulkheads', 'Restores 20% of maximum hull.', 30, SkillTarget::Self, healPercent: 20),
                ],
                xp: 6_000,
                gold: 90_000,
                background: 'rain',
                faction: ShipFaction::RoyalLionArmada,
            ),
            new BossDefinition(
                id: 'stormbreaker',
                missionId: 'stormglass-sea-boss',
                seaId: 'stormglass-sea',
                name: 'The Stormbreaker',
                description: 'A legendary flagship that hunts fleets under the cover of violent ocean storms, overwhelming opponents with devastating barrages.',
                requiredLevel: 40,
                combatants: [
                    new BossCombatant('Thunder Fang', BossRole::Escort, ShipType::Frigate, 39, 'heavens-ruin', 8),
                    new BossCombatant('Squall Hunter', BossRole::Escort, ShipType::Brig, 38, 'serpents-bite', 7),
                    new BossCombatant('The Stormbreaker', BossRole::Flagship, ShipType::Galleon, 40, 'crimson-salvo', 9),
                ],
                hullPercent: 185,
                attackPercent: 125,
                defensePercent: 115,
                skills: [
                    new BossSkill('gathering-storm', 'Gathering Storm', 'Every surviving ship of the fleet gains +20% outgoing damage for 2 turns.', 75, SkillTarget::Allies, [$damage => 20], 2),
                    new BossSkill('tempest-barrage', 'Tempest Barrage', "This turn's attack fires a follow-up volley at 60% damage.", 35, SkillTarget::Self, [$volley => 60], $turn),
                ],
                xp: 8_000,
                gold: 120_000,
                background: 'storm',
                faction: ShipFaction::VioletCovenant,
            ),
            new BossDefinition(
                id: 'dread-sovereign',
                missionId: 'far-horizon-sea-boss',
                seaId: 'far-horizon-sea',
                name: 'The Dread Sovereign',
                description: 'The legendary commander waiting beyond the known charts, commanding the most formidable fleet in the world.',
                requiredLevel: 50,
                combatants: [
                    new BossCombatant("Horizon's Wrath", BossRole::Escort, ShipType::Galleon, 49, 'final-judgment', 8),
                    new BossCombatant('Abyssal Fang', BossRole::Escort, ShipType::Frigate, 48, 'twin-calamity', 7),
                    new BossCombatant('The Dread Sovereign', BossRole::Flagship, ShipType::Galleon, 50, 'worldbreaker', 10),
                ],
                hullPercent: 200,
                attackPercent: 130,
                defensePercent: 120,
                skills: [
                    new BossSkill('sovereigns-command', "Sovereign's Command", 'Every surviving ship of the fleet gains +25% outgoing damage and +15 accuracy for 2 turns.', 80, SkillTarget::Allies, [$damage => 25, SkillModifier::Accuracy->value => 15], 2),
                    new BossSkill('unbreakable-dominion', 'Unbreakable Dominion', '-30% incoming damage for 2 turns.', 50, SkillTarget::Self, [$taken => -30], 2),
                    new BossSkill('final-reckoning', 'Final Reckoning', "This turn's attack deals +50% damage and fires a follow-up volley at 60% damage.", 25, SkillTarget::Self, [$damage => 50, $volley => 60], $turn),
                ],
                xp: 0,
                gold: 150_000,
                background: 'vortex',
                faction: ShipFaction::CrimsonCorsairs,
            ),
        ];

        $byId = [];
        foreach ($bosses as $boss) {
            $byId[$boss->id] = $boss;
        }
        $this->bosses = $byId;
    }

    /** @return list<BossDefinition> In sea order. */
    public function all(): array
    {
        return array_values($this->bosses);
    }

    public function find(string $id): ?BossDefinition
    {
        return $this->bosses[$id] ?? null;
    }

    public function forMission(string $missionId): ?BossDefinition
    {
        foreach ($this->bosses as $boss) {
            if ($boss->missionId === $missionId) {
                return $boss;
            }
        }

        return null;
    }

    public function forSea(string $seaId): ?BossDefinition
    {
        foreach ($this->bosses as $boss) {
            if ($boss->seaId === $seaId) {
                return $boss;
            }
        }

        return null;
    }

    public function findSkill(string $skillId): ?BossSkill
    {
        foreach ($this->bosses as $boss) {
            foreach ($boss->skills as $skill) {
                if ($skill->id === $skillId) {
                    return $skill;
                }
            }
        }

        return null;
    }
}
