<?php

namespace App\Http\Controllers;

use App\Actions\BuildShip;
use App\Actions\BuyWeapon;
use App\Actions\EnhanceWeapon;
use App\Actions\EquipWeapon;
use App\Actions\SaveActiveFleet;
use App\Actions\UpgradeShipPart;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\ShipDesign;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Enums\WeaponRarity;
use App\Models\OwnedShip;
use App\Models\OwnedWeapon;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use LogicException;

class GameController extends Controller
{
    public function __construct(
        private ShipCatalog $shipCatalog,
        private WeaponCatalog $weaponCatalog,
        private WorldCatalog $worldCatalog,
        private BuyWeapon $buyWeapon,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->game($request->user()->player));
    }

    public function rename(Request $request, int $ship): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $ownedShip = $request->user()->player->ships()->findOrFail($ship);
        $ownedShip->update(['name' => $data['name']]);

        return response()->json(['name' => $ownedShip->name]);
    }

    public function saveFleet(Request $request, SaveActiveFleet $fleet): JsonResponse
    {
        $data = $request->validate([
            'shipIds' => ['present', 'array', 'list', 'max:3'],
            'shipIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $shipIds = array_map(intval(...), $data['shipIds']);
        $fleet->execute($request->user()->player, $shipIds);

        return response()->json(['fleet' => $shipIds]);
    }

    public function equipWeapon(Request $request, int $ship, EquipWeapon $equip): JsonResponse
    {
        $data = $request->validate(['weaponId' => ['required', 'integer', 'min:1']]);
        $player = $request->user()->player;
        $equip->execute($player, $ship, (int) $data['weaponId']);

        return response()->json($this->game($player));
    }

    public function buildShip(Request $request, BuildShip $build): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', Rule::enum(ShipType::class)]]);
        $player = $request->user()->player;
        $build->execute($player, ShipType::from($data['type']));

        return response()->json($this->game($player->refresh()), 201);
    }

    public function upgradeShip(Request $request, int $ship, UpgradeShipPart $upgrade): JsonResponse
    {
        $data = $request->validate(['part' => ['required', 'string', Rule::enum(ShipPart::class)]]);
        $player = $request->user()->player;
        $upgrade->execute($player, $ship, ShipPart::from($data['part']));

        return response()->json($this->game($player->refresh()));
    }

    public function buyWeapon(Request $request): JsonResponse
    {
        $data = $request->validate([
            'designId' => ['required', 'string', 'max:40'],
            'rarity' => ['required', 'string', Rule::enum(WeaponRarity::class)],
        ]);
        $player = $request->user()->player;
        $this->buyWeapon->execute($player, $data['designId'], WeaponRarity::from($data['rarity']));

        return response()->json($this->game($player->refresh()), 201);
    }

    public function enhanceWeapon(Request $request, int $weapon, EnhanceWeapon $enhance): JsonResponse
    {
        $player = $request->user()->player;
        $enhance->execute($player, $weapon);

        return response()->json($this->game($player->refresh()));
    }

    /** @return array<string, mixed> */
    private function game(Player $player): array
    {
        $weapons = $player->weapons()->with('ship')->orderBy('id')->get();
        $summaries = $weapons->mapWithKeys(fn (OwnedWeapon $weapon) => [$weapon->id => $this->weapon($weapon)]);

        return [
            'player' => [
                'name' => $player->name,
                'faction' => $player->faction->value,
                'level' => $player->level,
                'gold' => $player->gold,
            ],
            'ships' => $player->ships()->orderBy('id')->get()->map(function (OwnedShip $ship) use ($summaries): array {
                $design = $this->shipCatalog->find($ship->design_id)
                    ?? throw new LogicException('Unknown owned ship design.');
                $upgrades = $ship->upgrades();

                return [
                    'id' => $ship->id,
                    'name' => $ship->name,
                    'type' => $design->type->value,
                    'faction' => $design->faction->value,
                    'stats' => $upgrades->applyTo($design->baseStats),
                    'upgrades' => $upgrades,
                    'upgradeCosts' => array_combine(
                        array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()),
                        array_map(fn (ShipPart $part) => ShipUpgrades::cost($design->type, $upgrades->level($part)), ShipPart::cases()),
                    ),
                    'weapon' => $summaries[$ship->owned_weapon_id] ?? throw new LogicException('Ship has no weapon.'),
                    'completesAt' => $ship->completes_at->toIso8601String(),
                ];
            }),
            'weapons' => $weapons->map(fn (OwnedWeapon $weapon): array => [
                ...$summaries[$weapon->id],
                'shipId' => $weapon->ship?->id,
            ])->values(),
            'fleet' => $player->fleetSlots()->pluck('owned_ship_id'),
            'shipyard' => [
                'designs' => array_values(array_map(fn (ShipDesign $design): array => [
                    'type' => $design->type->value,
                    'faction' => $design->faction->value,
                    'name' => $design->name,
                    'role' => $design->role,
                    'cost' => $design->type->buildCost(),
                    'buildHours' => $design->type->buildHours(),
                    'description' => $design->visualDescription,
                    'stats' => $design->baseStats,
                ], array_filter($this->shipCatalog->all(), fn (ShipDesign $design) => $design->faction === $player->faction))),
                'maxUpgradeLevel' => ShipUpgrades::MAX_LEVEL,
                'upgradeBonusPercent' => array_combine(
                    array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()),
                    array_map(fn (ShipPart $part) => $part->bonusPercentPerLevel(), ShipPart::cases()),
                ),
            ],
            'foundry' => [
                'designs' => array_map(fn (WeaponDesign $design): array => [
                    'id' => $design->id,
                    'name' => $design->name,
                    'baseDamage' => round($design->baseDamage(WeaponRarity::Common, 0), 1),
                    'accuracy' => $design->baseAccuracy,
                    'targeting' => $design->targeting->value,
                    'count' => $design->count,
                    'prices' => array_combine(
                        array_map(fn (WeaponRarity $rarity) => $rarity->value, WeaponRarity::cases()),
                        array_map(fn (WeaponRarity $rarity) => $design->purchasePrice($rarity), WeaponRarity::cases()),
                    ),
                ], $this->weaponCatalog->all()),
                'rarities' => array_map(fn (WeaponRarity $rarity): array => [
                    'rarity' => $rarity->value,
                    'damageMultiplier' => $rarity->damageMultiplier(),
                    'available' => $this->buyWeapon->isRarityAvailable($player, $rarity),
                    'unlockSea' => $this->worldCatalog->findSea($rarity->unlockSeaId())?->name,
                ], WeaponRarity::cases()),
                'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function weapon(OwnedWeapon $weapon): array
    {
        $design = $this->weaponCatalog->find($weapon->design_id)
            ?? throw new LogicException('Unknown owned weapon design.');

        return [
            'id' => $weapon->id,
            'designId' => $design->id,
            'name' => $design->name,
            'rarity' => $weapon->rarity->value,
            'enhancement' => $weapon->enhancement,
            'baseDamage' => round($design->baseDamage($weapon->rarity, $weapon->enhancement), 1),
            'accuracy' => $design->baseAccuracy,
            'targeting' => $design->targeting->value,
            'count' => $design->count,
            'enhancementCost' => $design->enhancementCost($weapon->rarity, $weapon->enhancement),
            'nextBaseDamage' => $weapon->enhancement < WeaponDesign::MAX_ENHANCEMENT
                ? round($design->baseDamage($weapon->rarity, $weapon->enhancement + 1), 1)
                : null,
        ];
    }
}
