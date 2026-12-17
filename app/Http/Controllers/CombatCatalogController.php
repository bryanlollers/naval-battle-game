<?php

namespace App\Http\Controllers;

use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Data\BossDefinition;
use App\Data\CaptainSkill;
use App\Data\ShipDesign;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ShipPart;
use Illuminate\Http\JsonResponse;

/** Static game definitions the combat simulator needs to configure fleets. Stats are worked out by the server (/combat/preview). */
class CombatCatalogController extends Controller
{
    public function __invoke(ShipCatalog $ships, WeaponCatalog $weapons, CaptainSkillCatalog $skills, BossCatalog $bosses): JsonResponse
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
                'accuracy' => $weapon->type->baseAccuracy,
                'targeting' => $weapon->type->targeting->value,
                'count' => $weapon->type->count,
            ], $weapons->all()),
            'parts' => array_map(fn (ShipPart $part): array => [
                'id' => $part->value,
                'label' => $part->label(),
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
                'faction' => $skill->faction?->value,
            ], $skills->all()),
            // Boss fleets the simulator can face; their ships and skills come from BossCatalog.
            'bosses' => array_map(fn (BossDefinition $boss): array => [
                'id' => $boss->id,
                'name' => $boss->name,
                'background' => $boss->background,
            ], $bosses->all()),
            'maxLevel' => PlayerProgressionCatalog::MAX_LEVEL,
            'maxPartLevel' => ShipUpgrades::MAX_LEVEL,
            'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
        ]);
    }
}
