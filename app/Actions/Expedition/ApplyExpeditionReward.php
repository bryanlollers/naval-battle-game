<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\ShipCatalog;
use App\Enums\ExpeditionRewardKind;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use App\Models\SkillLoadout;
use Illuminate\Validation\ValidationException;
use LogicException;

final readonly class ApplyExpeditionReward
{
    public function __construct(
        private ShipCatalog $ships,
        private ExpeditionCatalog $catalog,
    ) {}

    public function execute(Expedition $expedition, array $choice, ?int $shipId, ?int $replaceShipId): void
    {
        match (ExpeditionRewardKind::from($choice['kind'])) {
            ExpeditionRewardKind::Recruit => $this->recruit($expedition, $choice, $replaceShipId),
            ExpeditionRewardKind::Weapon => $this->weapon($expedition, $choice['weaponDesignId'], $choice['enhancement'] ?? 0, $shipId),
            ExpeditionRewardKind::Enhancement => $this->enhance($this->ship($expedition, $shipId)),
            ExpeditionRewardKind::PartUpgrade => $this->ship($expedition, $shipId)->upgradePart(ShipPart::from($choice['part'])),
            ExpeditionRewardKind::Skill => $this->learn($expedition, $choice['skillId']),
            ExpeditionRewardKind::HullRecovery => $expedition->afloat()->each(fn (ExpeditionShip $ship) => $ship->repair($choice['percent'])),
        };
    }

    private function learn(Expedition $expedition, string $skillId): void
    {
        $equipped = $expedition->equipped_skills;

        $expedition->update([
            'learned_skills' => array_values(array_unique([...$expedition->learned_skills, $skillId])),
            'equipped_skills' => count($equipped) < SkillLoadout::MAX_SKILLS && ! in_array($skillId, $equipped, true)
                ? [...$equipped, $skillId]
                : $equipped,
        ]);
    }

    private function ship(Expedition $expedition, ?int $shipId): ExpeditionShip
    {
        if ($shipId === null) {
            throw ValidationException::withMessages(['shipId' => 'Choose a ship.']);
        }

        return $expedition->ships()->where('sunk', false)->findOrFail($shipId);
    }

    private function recruit(Expedition $expedition, array $choice, ?int $replaceShipId): void
    {
        $afloat = $expedition->afloat();

        if ($afloat->count() >= ExpeditionCatalog::MAX_SHIPS) {
            if ($replaceShipId === null) {
                throw ValidationException::withMessages(['replaceShipId' => 'The fleet is full. Choose a ship to replace.']);
            }
            $replaced = $this->ship($expedition, $replaceShipId);
            if ($expedition->weapons()->count() >= ExpeditionCatalog::INVENTORY_LIMIT) {
                throw ValidationException::withMessages(['replaceShipId' => "The hold is full. Discard a weapon to keep {$replaced->name}'s weapon."]);
            }
            $expedition->weapons()->create(['design_id' => $replaced->weapon_design_id, 'enhancement' => $replaced->weapon_enhancement]);
            $position = $replaced->position;
            $replaced->delete();
        } else {
            $position = ($afloat->max('position') ?? 0) + 1;
        }

        $shipType = ShipType::from($choice['shipType']);
        $design = $this->ships->find("{$expedition->faction->value}-{$shipType->value}") ?? throw new LogicException('Unknown recruit design.');
        $ship = $expedition->ships()->make([
            'design_id' => $design->id,
            'name' => $expedition->uniqueShipName($design->name),
            'position' => $position,
            'hull' => 1,
            'weapon_design_id' => $choice['weaponDesignId'] ?? $this->catalog->recruitWeapon($shipType, $expedition->act),
            'weapon_enhancement' => 0,
        ]);
        $ship->hull = $ship->maxHull();
        $ship->save();
    }

    private function weapon(Expedition $expedition, string $designId, int $enhancement, ?int $shipId): void
    {
        if ($expedition->weapons()->count() >= ExpeditionCatalog::INVENTORY_LIMIT) {
            throw ValidationException::withMessages(['choiceId' => 'The hold is full. Discard a weapon first.']);
        }

        if ($shipId === null) {
            $expedition->weapons()->create(['design_id' => $designId, 'enhancement' => $enhancement]);

            return;
        }

        $ship = $this->ship($expedition, $shipId);
        $expedition->weapons()->create(['design_id' => $ship->weapon_design_id, 'enhancement' => $ship->weapon_enhancement]);
        $ship->update(['weapon_design_id' => $designId, 'weapon_enhancement' => $enhancement]);
    }

    private function enhance(ExpeditionShip $ship): void
    {
        if (! $ship->canEnhanceWeapon()) {
            throw ValidationException::withMessages(['shipId' => "{$ship->name}'s weapon is fully enhanced."]);
        }

        $ship->update(['weapon_enhancement' => $ship->weapon_enhancement + 1]);
    }
}
