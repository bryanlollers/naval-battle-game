<?php

namespace App\Actions;

use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\Side;
use App\Data\EnemyShip;
use App\Enums\MissionType;
use App\Models\Battle;
use App\Models\FleetSlot;
use App\Models\Player;
use App\Models\SkillLoadout;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Starts a battle or boss mission with one of the player's fleets: snapshots the fleet, the active skill loadout plus the faction skill,
 * rolls the enemy fleet (or builds the boss's fixed fleet), and persists the initial state. Enemy ships faster than the
 * whole player fleet act at once.
 */
final readonly class StartBattle
{
    public function __construct(
        private MissionCatalog $missions,
        private WorldCatalog $world,
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
        private CombatEngine $engine,
        private RollEnemyFleet $rollEnemies,
        private CaptainSkillCatalog $skills,
        private RecordBattleProgress $record,
        private BossCatalog $bosses,
        private BuildBossFleet $buildBossFleet,
    ) {}

    public function execute(Player $player, int $fleetId, string $missionId): Battle
    {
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

        return DB::transaction(function () use ($player, $fleetId, $mission, $boss, $minLevel): Battle {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if ($lockedPlayer->level < $minLevel) {
                throw ValidationException::withMessages(['missionId' => "This battle requires level {$minLevel}."]);
            }

            if ($boss !== null && $lockedPlayer->hasDefeatedBoss($boss)) {
                throw ValidationException::withMessages(['missionId' => "{$boss->name} has already been defeated."]);
            }

            if ($lockedPlayer->activeBattle()->exists()) {
                throw ValidationException::withMessages(['missionId' => 'Finish the current battle first.']);
            }

            $fleet = $lockedPlayer->fleets()->findOrFail($fleetId);

            if ($fleet->isAway()) {
                throw ValidationException::withMessages(['fleetId' => "{$fleet->name} is away on salvage."]);
            }

            $slots = $fleet->slots()->with('ship.weapon')->get();

            if ($slots->isEmpty()) {
                throw ValidationException::withMessages(['fleetId' => "{$fleet->name} has no ships."]);
            }

            $combatants = $slots->map(fn (FleetSlot $slot) => $this->playerCombatant($slot, $lockedPlayer->level))->all();
            $bossSkills = [];
            if ($boss !== null) {
                $enemies = $this->buildBossFleet->execute($boss, $lockedPlayer->faction);
                $bossSkills = [end($enemies)->id => $boss->skills];
                array_push($combatants, ...$enemies);
            } else {
                foreach ($this->rollEnemies->execute($mission, $lockedPlayer->faction) as $index => $enemy) {
                    $combatants[] = $this->enemyCombatant($enemy, $index + 1);
                }
            }

            [$state, $events] = $this->engine->start($combatants, ['player' => $this->battleSkills($lockedPlayer)], $bossSkills);
            $resolved = $this->engine->resolveEnemyTurns($state);

            $battle = $lockedPlayer->battles()->create([
                'active_player_id' => $lockedPlayer->id,
                'fleet_id' => $fleet->id,
                'mission_id' => $mission->id,
                'rules_version' => CombatEngine::RULES_VERSION,
                'version' => 0,
                'state' => $state->toArray(),
            ]);

            foreach ($state->combatants as $combatant) {
                $battle->combatants()->create([
                    'combatant_key' => $combatant->id,
                    'side' => $combatant->side,
                    'position' => $combatant->position,
                    'owned_ship_id' => $combatant->shipId,
                    'snapshot' => $combatant->toArray(),
                    'hull' => $combatant->stats->hullPoints,
                ]);
            }

            $this->record->execute($battle, $state, $events, $resolved);

            return $battle->refresh();
        }, 3);
    }

    private function playerCombatant(FleetSlot $slot, int $level): Combatant
    {
        $ship = $slot->ship;
        $ship->ensureReadyToSail('fleetId');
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
            level: $level,
            shipId: $ship->id,
        );
    }

    private function enemyCombatant(EnemyShip $enemy, int $position): Combatant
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
        $learned = $player->skillResearch()->where('completes_at', '<=', now())->pluck('skill_id')->all();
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
