<?php

namespace App\Actions;

use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\Combatant;
use App\Combat\Side;
use App\Data\ChallengeDefinition;
use App\Data\EnemyShip;
use App\Data\MasteryAllocations;
use App\Enums\MissionType;
use App\Models\Battle;
use App\Models\FleetSlot;
use App\Models\Player;
use App\Models\SkillLoadout;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Starts a battle or boss mission with one of the player's fleets: snapshots the fleet, the active skill loadout plus the faction skill,
 * rolls the enemy fleet (or builds a boss's or challenge captain's fixed fleet), and persists the initial state. Enemy ships faster than the
 * whole player fleet act at once.
 */
final readonly class StartBattle
{
    public function __construct(
        private MissionCatalog $missions,
        private WorldCatalog $world,
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
        private RollEnemyFleet $rollEnemies,
        private CaptainSkillCatalog $skills,
        private BossCatalog $bosses,
        private BuildBossFleet $buildBossFleet,
        private ChallengeCatalog $challenges,
        private BuildChallengeFleet $buildChallengeFleet,
        private BeginBattle $beginBattle,
    ) {}

    public function execute(Player $player, int $fleetId, string $missionId): Battle
    {
        $challenge = $this->challenges->forMission($missionId);
        if ($challenge !== null) {
            return $this->startChallenge($player, $fleetId, $challenge);
        }

        $mission = $this->missions->find($missionId);

        if ($mission === null || $mission->type === MissionType::Salvage) {
            throw ValidationException::withMessages(['missionId' => 'Unknown battle mission.']);
        }

        $sea = $this->world->findSea($mission->seaId) ?? throw new LogicException('Unknown mission sea.');
        $boss = $mission->type === MissionType::Boss
            ? $this->bosses->forMission($mission->id) ?? throw new LogicException('Unknown mission boss.')
            : null;
        $minLevel = $boss?->requiredLevel
            ?? ($this->world->findSubarea((string) $mission->subareaId) ?? throw new LogicException('Unknown mission subarea.'))->minLevel;

        if (! $player->hasOpenedSea($sea)) {
            throw ValidationException::withMessages(['missionId' => "{$sea->name} is not open yet."]);
        }

        return DB::transaction(function () use ($player, $fleetId, $mission, $boss, $minLevel, $sea): Battle {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if ($lockedPlayer->level < $minLevel) {
                throw ValidationException::withMessages(['missionId' => "This battle requires level {$minLevel}."]);
            }

            if ($boss !== null && $lockedPlayer->hasDefeatedBoss($boss)) {
                throw ValidationException::withMessages(['missionId' => "{$boss->name} has already been defeated."]);
            }

            $slots = $this->readySlots($lockedPlayer, $fleetId);

            $bossSkills = [];
            if ($boss !== null) {
                $enemies = $this->buildBossFleet->execute($boss, $lockedPlayer->faction);
                $bossSkills = [end($enemies)->id => $boss->skills];
            } else {
                $mastery = $sea->battleEnemyMastery();
                $enemies = array_map(
                    fn (EnemyShip $enemy, int $index) => $this->enemyCombatant($enemy, $index + 1, $mastery),
                    $rolled = $this->rollEnemies->execute($mission, $lockedPlayer->faction),
                    array_keys($rolled),
                );
            }

            return $this->begin($lockedPlayer, $fleetId, $slots, $enemies, $bossSkills, $mission->id);
        }, 3);
    }

    /** A Faction Challenge: no sea or level gate, but captains unlock in roster order. Replays are allowed. */
    private function startChallenge(Player $player, int $fleetId, ChallengeDefinition $challenge): Battle
    {
        return DB::transaction(function () use ($player, $fleetId, $challenge): Battle {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if (! $lockedPlayer->canChallenge($challenge)) {
                throw ValidationException::withMessages(['missionId' => "Defeat the previous captain before challenging {$challenge->name}."]);
            }

            $slots = $this->readySlots($lockedPlayer, $fleetId);

            $factionSkill = $this->skills->forFaction($challenge->faction) ?? throw new LogicException('Challenge faction has no skill.');

            $enemies = $this->buildChallengeFleet->execute($challenge, mastery: $challenge->mastery());

            return $this->begin($lockedPlayer, $fleetId, $slots, $enemies, [], $challenge->missionId(), [$factionSkill->id]);
        }, 3);
    }

    /**
     * The fleet's slots, checked ready to sail: no battle in progress, the fleet crewed.
     *
     * @return Collection<int, FleetSlot>
     */
    private function readySlots(Player $lockedPlayer, int $fleetId): Collection
    {
        if ($lockedPlayer->activeBattle()->exists()) {
            throw ValidationException::withMessages(['missionId' => 'Finish the current battle first.']);
        }

        $fleet = $lockedPlayer->fleets()->findOrFail($fleetId);

        $slots = $fleet->slots()->with('ship.weapon')->get();

        if ($slots->isEmpty()) {
            throw ValidationException::withMessages(['fleetId' => "{$fleet->name} has no ships."]);
        }

        return $slots;
    }

    /**
     * Snapshots the fleet's ships and the player's battle skills, then starts the battle against the given enemies.
     *
     * @param  Collection<int, FleetSlot>  $slots
     * @param  list<Combatant>  $enemies
     * @param  array<string, mixed>  $bossSkills
     */
    private function begin(Player $lockedPlayer, int $fleetId, Collection $slots, array $enemies, array $bossSkills, string $missionId, array $enemySkills = []): Battle
    {
        $combatants = [
            ...$slots->map(fn (FleetSlot $slot) => $this->playerCombatant($slot, $lockedPlayer))->all(),
            ...$enemies,
        ];

        return $this->beginBattle->execute($lockedPlayer, $fleetId, $combatants, $this->battleSkills($lockedPlayer), $bossSkills, $missionId, $enemySkills);
    }

    private function playerCombatant(FleetSlot $slot, Player $player): Combatant
    {
        $ship = $slot->ship;
        $ship->ensureBuilt($player->current_day, 'fleetId');
        $design = $this->ships->find($ship->design_id) ?? throw new LogicException('Unknown owned ship design.');
        $weapon = $this->weapons->find($ship->weapon->design_id) ?? throw new LogicException('Unknown owned weapon design.');

        return Combatant::fromShip(
            id: "p{$slot->position}",
            side: Side::Player,
            position: $slot->position,
            name: $ship->name,
            design: $design,
            upgrades: $ship->upgrades(),
            weapon: $weapon,
            enhancement: $ship->weapon->enhancement,
            level: $player->level,
            shipId: $ship->id,
            mastery: $player->mastery()->for($design->type),
        );
    }

    private function enemyCombatant(EnemyShip $enemy, int $position, MasteryAllocations $mastery): Combatant
    {
        $design = $this->ships->find($enemy->designId) ?? throw new LogicException('Unknown enemy ship design.');
        $weapon = $this->weapons->find($enemy->weaponDesignId) ?? throw new LogicException('Unknown enemy weapon design.');

        return Combatant::fromShip(
            id: "e{$position}",
            side: Side::Enemy,
            position: $position,
            name: $design->name,
            design: $design,
            upgrades: $enemy->upgrades,
            weapon: $weapon,
            enhancement: $enemy->weaponEnhancement,
            level: $enemy->level,
            mastery: $mastery,
        );
    }

    /**
     * The player's battle skills: the faction skill, always present, then the active preset's learned universal skills.
     *
     * @return list<string>
     */
    private function battleSkills(Player $player): array
    {
        $loadout = $player->skillLoadouts()->where('position', $player->active_skill_loadout)->first();
        $learned = $player->learnedSkillIds();
        $universal = array_filter(
            $loadout->skill_ids ?? [],
            fn (string $id): bool => in_array($id, $learned, true) && $this->skills->find($id)?->isExclusive() === false,
        );
        $factionSkill = $this->skills->forFaction($player->faction);

        return array_values(array_unique([
            ...($factionSkill === null ? [] : [$factionSkill->id]),
            ...array_slice(array_values($universal), 0, SkillLoadout::MAX_SKILLS),
        ]));
    }
}
