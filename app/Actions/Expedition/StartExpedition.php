<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Data\CaptainSkill;
use App\Data\ExpeditionStartingShip;
use App\Data\WeaponDesign;
use App\Enums\ExpeditionStatus;
use App\Enums\ShipPart;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Random\Randomizer;

final readonly class StartExpedition
{
    public function __construct(
        private ExpeditionCatalog $catalog,
        private ShipCatalog $ships,
        private WeaponCatalog $weapons,
        private BeginExpeditionAct $beginAct,
        private Randomizer $randomizer = new Randomizer,
    ) {}

    public function execute(Player $player, array $fleet, string $skillId): Expedition
    {
        $shipPoints = $this->validateFleet($fleet);
        $skill = $this->validateSkill($fleet, $skillId);

        return DB::transaction(function () use ($player, $fleet, $skill, $shipPoints): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);

            if ($lockedPlayer->activeExpedition()->exists()) {
                throw ValidationException::withMessages(['ships' => 'Finish or abandon the current expedition first.']);
            }

            $expedition = $lockedPlayer->expeditions()->create([
                'active_player_id' => $lockedPlayer->id,
                'seed' => $this->randomizer->getInt(1, 2_000_000_000),
                'faction' => $lockedPlayer->faction,
                'level' => 1,
                'upgrade_points' => 0,
                'currency' => $this->catalog->startingCurrency(count($fleet), $shipPoints),
                'act' => 1,
                'learned_skills' => [$skill->id],
                'equipped_skills' => [$skill->id],
                'mastery_allocations' => [],
                'status' => ExpeditionStatus::Active,
            ]);

            foreach ($fleet as $index => $entry) {
                $design = $this->ships->find("{$lockedPlayer->faction->value}-{$entry->shipType->value}")
                    ?? throw new LogicException('Unknown fleet ship design.');
                $ship = $expedition->ships()->make([
                    'design_id' => $design->id,
                    'name' => $expedition->uniqueShipName($design->name),
                    'position' => $index + 1,
                    'hull' => 1,
                    'weapon_design_id' => $entry->weaponDesignId,
                    'weapon_enhancement' => $entry->level(ExpeditionCatalog::WEAPON_ENHANCEMENT_UPGRADE),
                ]);
                foreach (ShipPart::cases() as $part) {
                    $ship->{ExpeditionShip::partColumn($part)} = $entry->level($part->value);
                }
                $ship->hull = $ship->maxHull();
                $ship->save();
            }

            $this->beginAct->execute($expedition, 1);

            return $expedition;
        }, 3);
    }

    private function validateFleet(array $fleet): int
    {
        if (count($fleet) < ExpeditionCatalog::MIN_STARTING_SHIPS || count($fleet) > ExpeditionCatalog::MAX_SHIPS) {
            throw ValidationException::withMessages(['ships' => 'Choose between '.ExpeditionCatalog::MIN_STARTING_SHIPS.' and '.ExpeditionCatalog::MAX_SHIPS.' ships.']);
        }

        $shipPoints = array_sum(array_map(fn (ExpeditionStartingShip $ship) => $this->catalog->shipPointCost($ship->shipType), $fleet));
        if ($shipPoints > ExpeditionCatalog::SHIP_POINT_BUDGET) {
            throw ValidationException::withMessages(['ships' => 'The fleet costs more than '.ExpeditionCatalog::SHIP_POINT_BUDGET.' ship points.']);
        }

        $starterWeapons = array_map(fn (WeaponDesign $design) => $design->id, $this->catalog->starterWeapons());
        $upgradePoints = 0;
        foreach ($fleet as $index => $ship) {
            if (! in_array($ship->weaponDesignId, $starterWeapons, true)) {
                throw ValidationException::withMessages(["ships.{$index}.weaponDesignId" => 'Choose a common weapon.']);
            }

            if (array_diff(array_keys($ship->upgrades), $this->catalog->upgradeKeys()) !== []) {
                throw ValidationException::withMessages(["ships.{$index}.upgrades" => 'Unknown upgrade.']);
            }

            foreach ($this->catalog->upgradeKeys() as $upgrade) {
                if ($ship->level($upgrade) > ExpeditionCatalog::STARTING_UPGRADE_CAP) {
                    throw ValidationException::withMessages(["ships.{$index}.upgrades" => 'Starting upgrades are limited to +'.ExpeditionCatalog::STARTING_UPGRADE_CAP.'.']);
                }
                $upgradePoints += $ship->level($upgrade);
            }
        }

        if ($upgradePoints !== ExpeditionCatalog::STARTING_UPGRADE_POINTS) {
            throw ValidationException::withMessages(['ships' => 'Allocate exactly '.ExpeditionCatalog::STARTING_UPGRADE_POINTS.' upgrade points.']);
        }

        return $shipPoints;
    }

    private function validateSkill(array $fleet, string $skillId): CaptainSkill
    {
        $skill = collect($this->catalog->starterSkills())->firstWhere('id', $skillId)
            ?? throw ValidationException::withMessages(['skillId' => 'Choose a starting skill.']);

        if ($skill->requiredTargeting !== null) {
            $supported = array_filter($fleet, fn (ExpeditionStartingShip $ship) => $this->weapons->find($ship->weaponDesignId)?->type->targeting === $skill->requiredTargeting);
            if ($supported === []) {
                throw ValidationException::withMessages(['skillId' => "{$skill->name} needs a {$skill->requiredTargeting->value} weapon in the fleet."]);
            }
        }

        return $skill;
    }
}
