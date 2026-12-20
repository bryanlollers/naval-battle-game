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

/** Sends one of the player's salvage ships on a salvage mission. It is away for the chosen days, then pays its gold. */
final readonly class StartSalvage
{
    public const OCCUPIED_MESSAGE = 'A salvage ship is already operating at this location.';

    public function __construct(
        private MissionCatalog $missions,
        private WorldCatalog $world,
    ) {}

    public function execute(Player $player, int $salvageShipId, string $missionId, int $days): void
    {
        $mission = $this->missions->find($missionId);

        if ($mission === null || $mission->type !== MissionType::Salvage) {
            throw ValidationException::withMessages(['missionId' => 'Unknown salvage mission.']);
        }

        if (! in_array($days, MissionDefinition::SALVAGE_DAYS, true)) {
            throw ValidationException::withMessages(['days' => 'Choose one of the listed durations.']);
        }

        $sea = $this->world->findSea($mission->seaId) ?? throw new LogicException('Unknown mission sea.');

        DB::transaction(function () use ($player, $salvageShipId, $mission, $sea, $days): void {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $ship = $lockedPlayer->salvageShips()->findOrFail($salvageShipId);

            if (! $lockedPlayer->hasOpenedSea($sea)) {
                throw ValidationException::withMessages(['missionId' => "{$sea->name} is not open yet."]);
            }

            $minLevel = $this->minLevel($mission);

            if ($lockedPlayer->level < $minLevel) {
                throw ValidationException::withMessages(['missionId' => "This salvage requires level {$minLevel}."]);
            }

            if (! $ship->isBuilt($lockedPlayer->current_day)) {
                throw ValidationException::withMessages(['salvageShipId' => "The {$ship->size->shipName()} is still under construction."]);
            }

            if ($ship->dispatch()->exists()) {
                throw ValidationException::withMessages(['salvageShipId' => "The {$ship->size->shipName()} is already away."]);
            }

            if ($lockedPlayer->salvageDispatches()->where('mission_id', $mission->id)->exists()) {
                throw ValidationException::withMessages(['missionId' => self::OCCUPIED_MESSAGE]);
            }

            $lockedPlayer->salvageDispatches()->create([
                'salvage_ship_id' => $ship->id,
                'mission_id' => $mission->id,
                'days' => $days,
                'gold' => $mission->salvageGold($days, $ship->size),
                'completes_on_day' => $lockedPlayer->current_day + $days,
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
