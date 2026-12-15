<?php

namespace App\Actions;

use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\MissionDefinition;
use App\Enums\MissionType;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Sends one of the player's fleets on a salvage mission. The fleet is away until the timer ends, then pays its gold. */
final readonly class StartSalvage
{
    public function __construct(
        private MissionCatalog $missions,
        private WorldCatalog $world,
        private CollectSalvage $collect,
    ) {}

    public function execute(Player $player, int $fleetId, string $missionId, int $hours): void
    {
        $mission = $this->missions->find($missionId);

        if ($mission === null || $mission->type !== MissionType::Salvage) {
            throw ValidationException::withMessages(['missionId' => 'Unknown salvage mission.']);
        }

        if (! in_array($hours, MissionDefinition::SALVAGE_HOURS, true)) {
            throw ValidationException::withMessages(['hours' => 'Choose one of the listed durations.']);
        }

        $sea = $this->world->findSea($mission->seaId) ?? throw new LogicException('Unknown mission sea.');

        if (! $player->hasOpenedSea($sea)) {
            throw ValidationException::withMessages(['missionId' => "{$sea->name} is not open yet."]);
        }

        $this->collect->execute($player);

        DB::transaction(function () use ($player, $fleetId, $mission, $hours): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $minLevel = $this->minLevel($mission);

            if ($lockedPlayer->level < $minLevel) {
                throw ValidationException::withMessages(['missionId' => "This salvage requires level {$minLevel}."]);
            }

            $fleet = $lockedPlayer->fleets()->findOrFail($fleetId);

            if ($fleet->salvageDispatch()->exists()) {
                throw ValidationException::withMessages(['fleetId' => "{$fleet->name} is already away."]);
            }

            if ($lockedPlayer->fleetInBattle($fleet->id)) {
                throw ValidationException::withMessages(['fleetId' => "{$fleet->name} is in battle."]);
            }

            $ships = $fleet->slots()->with('ship')->get()->pluck('ship');

            if ($ships->isEmpty()) {
                throw ValidationException::withMessages(['fleetId' => "{$fleet->name} has no ships."]);
            }

            $ships->each->ensureReadyToSail('fleetId');

            $fleet->salvageDispatch()->create([
                'player_id' => $lockedPlayer->id,
                'mission_id' => $mission->id,
                'hours' => $hours,
                'gold' => $mission->salvageGold($hours),
                'completes_at' => now()->addHours($hours),
            ]);
        }, 3);
    }

    /** The player level a salvage needs: the minimum level of its subarea. */
    public function minLevel(MissionDefinition $mission): int
    {
        $subarea = $this->world->findSubarea($mission->subareaId ?? '') ?? throw new LogicException('Unknown mission subarea.');

        return $subarea->minLevel;
    }
}
