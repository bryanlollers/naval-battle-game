<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Data\MasteryAllocations;
use App\Enums\ShipPart;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use App\Models\ExpeditionWeapon;
use App\Models\Player;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class AllocateExpeditionUpgrades
{
    public function __construct(private ExpeditionCatalog $catalog) {}

    public function execute(Player $player, array $allocations, array $statAllocations = []): Expedition
    {
        $totals = [];
        foreach ($allocations as $allocation) {
            if ($allocation['weaponId'] !== null && $allocation['upgrade'] !== ExpeditionCatalog::WEAPON_ENHANCEMENT_UPGRADE) {
                throw ValidationException::withMessages(['allocations' => 'Stored weapons can only be enhanced.']);
            }
            $target = $allocation['weaponId'] !== null ? "weapon:{$allocation['weaponId']}" : "ship:{$allocation['shipId']}";
            $totals[$target][$allocation['upgrade']] = ($totals[$target][$allocation['upgrade']] ?? 0) + $allocation['amount'];
        }

        return DB::transaction(function () use ($player, $allocations, $statAllocations, $totals): Expedition {
            $lockedPlayer = Player::query()->lockForUpdate()->findOrFail($player->id);
            $expedition = Expedition::lockActive($lockedPlayer);
            $expedition->ensureNotInBattle($lockedPlayer);

            $cost = array_sum(array_column($allocations, 'amount')) + array_sum($statAllocations);
            if ($cost > $expedition->upgrade_points) {
                throw ValidationException::withMessages(['allocations' => 'Not enough voyage points.']);
            }

            $targets = [];
            foreach ($totals as $target => $upgrades) {
                [$kind, $id] = explode(':', $target);
                $model = $kind === 'weapon'
                    ? $expedition->weapons()->whereKey((int) $id)->lockForUpdate()->first()
                    : $expedition->ships()->whereKey((int) $id)->where('sunk', false)->lockForUpdate()->first();
                if ($model === null) {
                    throw ValidationException::withMessages(['allocations' => 'That ship or weapon is not in the fleet.']);
                }

                foreach ($upgrades as $upgrade => $amount) {
                    if ($this->level($model, $upgrade) + $amount > $this->catalog->maxUpgradeLevel($upgrade)) {
                        throw ValidationException::withMessages(['allocations' => 'An upgrade would exceed its maximum level.']);
                    }
                }
                $targets[] = [$model, $upgrades];
            }

            if ($statAllocations !== []) {
                $this->allocateStats($expedition, $statAllocations);
                foreach ($targets as [$model]) {
                    if ($model instanceof ExpeditionShip) {
                        $model->refresh();
                        $model->setRelation('expedition', $expedition);
                    }
                }
            }

            foreach ($targets as [$model, $upgrades]) {
                foreach ($upgrades as $upgrade => $amount) {
                    $this->apply($model, $upgrade, $amount);
                }
            }
            $expedition->update(['upgrade_points' => $expedition->upgrade_points - $cost]);

            return $expedition;
        }, 3);
    }

    private function allocateStats(Expedition $expedition, array $statAllocations): void
    {
        $points = $expedition->mastery()->points;
        $limit = $this->catalog->maxStatPoints($expedition->act);
        foreach ($statAllocations as $stat => $amount) {
            if ($amount < 1) {
                throw ValidationException::withMessages(['statAllocations' => 'Stat allocations must be positive.']);
            }
            $points[$stat] = ($points[$stat] ?? 0) + $amount;
            if ($points[$stat] > $limit) {
                throw ValidationException::withMessages(['statAllocations' => "Each stat can hold at most {$limit} points this act."]);
            }
        }

        try {
            $mastery = new MasteryAllocations($points);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['statAllocations' => $exception->getMessage()]);
        }

        $ships = $expedition->ships()->where('sunk', false)->lockForUpdate()->get();
        $missing = $ships->mapWithKeys(fn (ExpeditionShip $ship) => [$ship->id => $ship->maxHull() - $ship->hull]);

        $expedition->update(['mastery_allocations' => $mastery->points]);

        foreach ($ships as $ship) {
            $ship->setRelation('expedition', $expedition);
            $ship->update(['hull' => max(1, $ship->maxHull() - $missing[$ship->id])]);
        }
    }

    private function level(ExpeditionShip|ExpeditionWeapon $model, string $upgrade): int
    {
        if ($model instanceof ExpeditionWeapon) {
            return $model->enhancement;
        }

        return $upgrade === ExpeditionCatalog::WEAPON_ENHANCEMENT_UPGRADE ? $model->weapon_enhancement : $model->upgrades()->level(ShipPart::from($upgrade));
    }

    private function apply(ExpeditionShip|ExpeditionWeapon $model, string $upgrade, int $amount): void
    {
        if ($model instanceof ExpeditionWeapon) {
            $model->update(['enhancement' => $model->enhancement + $amount]);

            return;
        }

        if ($upgrade === ExpeditionCatalog::WEAPON_ENHANCEMENT_UPGRADE) {
            $model->update(['weapon_enhancement' => $model->weapon_enhancement + $amount]);

            return;
        }

        foreach (range(1, $amount) as $ignored) {
            $model->upgradePart(ShipPart::from($upgrade));
        }
    }
}
