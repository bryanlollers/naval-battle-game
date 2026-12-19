<?php

namespace App\Actions\Expedition;

use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\WeaponCatalog;
use App\Data\CaptainSkill;
use App\Enums\ExpeditionNodeType;
use App\Enums\ExpeditionRewardKind;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Enums\WeaponRarity;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\ExpeditionShip;
use Random\Randomizer;

final readonly class GenerateExpeditionOffer
{
    public function __construct(
        private WeaponCatalog $weapons,
        private CaptainSkillCatalog $skills,
        private ExpeditionCatalog $catalog,
    ) {}

    public function execute(Expedition $expedition, ExpeditionNode $node): array
    {
        $random = RollExpeditionEncounter::randomFor($expedition, $node, 'offer');
        $elite = in_array($node->type, [ExpeditionNodeType::Elite, ExpeditionNodeType::Boss], true);
        $ships = $expedition->afloat();

        $kinds = array_values(array_filter(
            ExpeditionRewardKind::cases(),
            fn (ExpeditionRewardKind $kind) => $this->eligible($kind, $expedition, $ships->all()),
        ));
        $required = array_values(array_filter($this->required($expedition, $node, $ships->count()), fn (ExpeditionRewardKind $kind) => in_array($kind, $kinds, true)));
        $kinds = [...$required, ...$random->shuffleArray(array_values(array_filter($kinds, fn (ExpeditionRewardKind $kind) => ! in_array($kind, $required, true))))];
        $count = match ($node->type) {
            ExpeditionNodeType::Shop => ExpeditionCatalog::SHOP_ITEMS,
            ExpeditionNodeType::Elite, ExpeditionNodeType::Boss => ExpeditionCatalog::ELITE_OFFER_CHOICES,
            default => ExpeditionCatalog::OFFER_CHOICES,
        };

        $choices = [];
        $kinds = $random->shuffleArray(array_slice($kinds, 0, $count));
        foreach ($kinds as $index => $kind) {
            $details = $this->details($kind, $expedition, $node, $elite, $random);
            $choices[] = [
                'id' => 'c'.($index + 1),
                'kind' => $kind->value,
                ...$details,
                ...($node->type === ExpeditionNodeType::Shop ? ['price' => $this->price($kind, $details), 'sold' => false] : []),
            ];
        }

        return $choices;
    }

    private function required(Expedition $expedition, ExpeditionNode $node, int $afloat): array
    {
        $short = $afloat < ExpeditionCatalog::MAX_SHIPS;
        $firstVictory = $node->type === ExpeditionNodeType::Battle && $expedition->battles_won === 1;

        return match ($node->type) {
            ExpeditionNodeType::Boss => $short ? [ExpeditionRewardKind::Recruit, ExpeditionRewardKind::Weapon] : [ExpeditionRewardKind::Weapon],
            ExpeditionNodeType::Elite => [$short ? ExpeditionRewardKind::Recruit : ExpeditionRewardKind::Weapon],
            ExpeditionNodeType::Shop => $short ? [ExpeditionRewardKind::Recruit] : [],
            default => $short && $firstVictory ? [ExpeditionRewardKind::Recruit] : [],
        };
    }

    private function eligible(ExpeditionRewardKind $kind, Expedition $expedition, array $ships): bool
    {
        return match ($kind) {
            ExpeditionRewardKind::Skill => $this->unlearned($expedition) !== [],
            ExpeditionRewardKind::Enhancement => array_filter($ships, fn (ExpeditionShip $ship) => $ship->canEnhanceWeapon()) !== [],
            ExpeditionRewardKind::PartUpgrade => array_filter($ships, fn (ExpeditionShip $ship) => array_filter(ShipPart::cases(), $ship->canUpgrade(...)) !== []) !== [],
            ExpeditionRewardKind::HullRecovery => array_filter($ships, fn (ExpeditionShip $ship) => $ship->hull < $ship->maxHull()) !== [],
            default => true,
        };
    }

    private function details(ExpeditionRewardKind $kind, Expedition $expedition, ExpeditionNode $node, bool $elite, Randomizer $random): array
    {
        return match ($kind) {
            ExpeditionRewardKind::Recruit => $this->recruit($node, $random),
            ExpeditionRewardKind::Weapon => $this->rollWeapon($node->act, $elite, $random),
            ExpeditionRewardKind::Enhancement => ['amount' => 1],
            ExpeditionRewardKind::PartUpgrade => ['part' => ShipPart::cases()[$random->getInt(0, count(ShipPart::cases()) - 1)]->value],
            ExpeditionRewardKind::Skill => ['skillId' => $this->pick($this->unlearned($expedition), $random)],
            ExpeditionRewardKind::HullRecovery => ['percent' => ExpeditionCatalog::HULL_RECOVERY_PERCENT],
        };
    }

    private function price(ExpeditionRewardKind $kind, array $details): int
    {
        return $this->catalog->shopPrice($kind, $details);
    }

    private function recruit(ExpeditionNode $node, Randomizer $random): array
    {
        $type = $this->recruitType($node, $random);

        return ['shipType' => $type->value, 'weaponDesignId' => $this->catalog->recruitWeapon($type, $node->act)];
    }

    private function recruitType(ExpeditionNode $node, Randomizer $random): ShipType
    {
        $types = $node->layer >= ExpeditionCatalog::GALLEON_RECRUIT_MIN_LAYER ? ExpeditionCatalog::LATE_RECRUIT_SHIP_TYPES : ExpeditionCatalog::RECRUIT_SHIP_TYPES;

        return $types[$random->getInt(0, count($types) - 1)];
    }

    private function rollWeapon(int $act, bool $premium, Randomizer $random): array
    {
        $weights = $this->catalog->rarityWeights($act, $premium);
        $roll = $random->getInt(1, array_sum($weights));
        $rarity = WeaponRarity::Common;
        foreach ($weights as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                $rarity = WeaponRarity::from($value);
                break;
            }
        }

        $types = $this->weapons->types();
        $enhancement = $random->getInt(1, 100) <= ExpeditionCatalog::PRE_ENHANCED_PERCENT
            ? $random->getInt(1, min($act, ExpeditionCatalog::MAX_PRE_ENHANCEMENT))
            : 0;

        return [
            'weaponDesignId' => $this->weapons->design($types[$random->getInt(0, count($types) - 1)], $rarity)->id,
            'enhancement' => $enhancement,
        ];
    }

    private function unlearned(Expedition $expedition): array
    {
        return array_values(array_diff(
            array_map(fn (CaptainSkill $skill) => $skill->id, $this->skills->universal()),
            $expedition->learned_skills,
        ));
    }

    private function pick(array $values, Randomizer $random): string
    {
        return $values[$random->getInt(0, count($values) - 1)];
    }
}
