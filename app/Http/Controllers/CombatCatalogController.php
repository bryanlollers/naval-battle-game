<?php

namespace App\Http\Controllers;

use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Data\CaptainSkill;
use App\Data\ShipDesign;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ShipPart;
use App\Enums\WeaponRarity;
use Illuminate\Http\JsonResponse;

/** Static game definitions the combat page needs to build fleets from configuration. */
class CombatCatalogController extends Controller
{
    public function __invoke(ShipCatalog $ships, WeaponCatalog $weapons, CaptainSkillCatalog $skills): JsonResponse
    {
        return response()->json([
            'ships' => array_map(fn (ShipDesign $design): array => [
                'id' => $design->id,
                'name' => $design->name,
                'type' => $design->type->value,
                'faction' => $design->faction->value,
                'baseStats' => $design->baseStats,
            ], $ships->all()),
            'weapons' => array_map(fn (WeaponDesign $weapon): array => [
                'id' => $weapon->id,
                'name' => $weapon->name,
                'typeId' => $weapon->type->id,
                'rarity' => $weapon->rarity->value,
                'icon' => $weapon->icon(),
                // The type's damage percent, before the design's rarity multiplier.
                'damagePercent' => $weapon->type->damagePercentPerHit,
                'accuracy' => $weapon->type->baseAccuracy,
                'targeting' => $weapon->type->targeting->value,
                'count' => $weapon->type->count,
            ], $weapons->all()),
            'rarities' => array_map(fn (WeaponRarity $rarity): array => [
                'id' => $rarity->value,
                'damageMultiplier' => $rarity->damageMultiplier(),
            ], WeaponRarity::cases()),
            'parts' => array_map(fn (ShipPart $part): array => [
                'id' => $part->value,
                'label' => $part->label(),
                'stat' => $part->stat(),
                'bonusPercentPerLevel' => $part->bonusPercentPerLevel(),
            ], ShipPart::cases()),
            'skills' => array_map(fn (CaptainSkill $skill): array => [
                'id' => $skill->id,
                'name' => $skill->name,
                'description' => $skill->description,
                'category' => $skill->category->value,
                'target' => $skill->target->value,
                'modifiers' => (object) $skill->modifiers,
                'duration' => $skill->duration,
                'healPercent' => $skill->healPercent,
                'maxHullPercent' => $skill->maxHullPercent,
                'requiredTargeting' => $skill->requiredTargeting?->value,
            ], $skills->all()),
            'referenceDamage' => WeaponDesign::REFERENCE_DAMAGE,
            'maxPartLevel' => ShipUpgrades::MAX_LEVEL,
            'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
            'enhancementDamagePercentPerLevel' => WeaponDesign::ENHANCEMENT_DAMAGE_PERCENT_PER_LEVEL,
        ]);
    }
}
