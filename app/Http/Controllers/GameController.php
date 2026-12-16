<?php

namespace App\Http\Controllers;

use App\Actions\ActivateSkillLoadout;
use App\Actions\BuildShip;
use App\Actions\BuyWeapon;
use App\Actions\CollectSalvage;
use App\Actions\CreateFleet;
use App\Actions\DeleteFleet;
use App\Actions\EnhanceWeapon;
use App\Actions\EquipWeapon;
use App\Actions\SaveFleet;
use App\Actions\SaveSkillLoadout;
use App\Actions\StartSkillResearch;
use App\Actions\UpgradeShipPart;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\FactionCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Data\CaptainSkill;
use App\Data\ShipDesign;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Data\WeaponType;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Models\Fleet;
use App\Models\OwnedShip;
use App\Models\OwnedWeapon;
use App\Models\Player;
use App\Models\SkillLoadout;
use App\Models\SkillResearch;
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
        private CaptainSkillCatalog $skillCatalog,
        private StartSkillResearch $startResearch,
        private PlayerProgressionCatalog $progression,
        private MissionCatalog $missions,
        private FactionCatalog $factions,
    ) {}

    public function show(Request $request, CollectSalvage $collect): JsonResponse
    {
        $player = $request->user()->player;
        $collect->execute($player);

        return response()->json($this->game($player));
    }

    public function rename(Request $request, int $ship): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40']]);
        $ownedShip = $request->user()->player->ships()->findOrFail($ship);
        $ownedShip->update(['name' => $data['name']]);

        return response()->json(['name' => $ownedShip->name]);
    }

    public function createFleet(Request $request, CreateFleet $create): JsonResponse
    {
        $player = $request->user()->player;
        $create->execute($player);

        return response()->json($this->game($player), 201);
    }

    public function saveFleet(Request $request, int $fleet, SaveFleet $save): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24'],
            'shipIds' => ['present', 'array', 'list', 'max:'.Fleet::MAX_SHIPS],
            'shipIds.*' => ['required', 'integer', 'min:1', 'distinct'],
        ]);
        $player = $request->user()->player;
        $save->execute($player, $fleet, $data['name'], array_map(intval(...), $data['shipIds']));

        return response()->json($this->game($player));
    }

    public function deleteFleet(Request $request, int $fleet, DeleteFleet $delete): JsonResponse
    {
        $player = $request->user()->player;
        $delete->execute($player, $fleet);

        return response()->json($this->game($player));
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
        $data = $request->validate(['designId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $this->buyWeapon->execute($player, $data['designId']);

        return response()->json($this->game($player->refresh()), 201);
    }

    public function enhanceWeapon(Request $request, int $weapon, EnhanceWeapon $enhance): JsonResponse
    {
        $player = $request->user()->player;
        $enhance->execute($player, $weapon);

        return response()->json($this->game($player->refresh()));
    }

    public function researchSkill(Request $request): JsonResponse
    {
        $data = $request->validate(['skillId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $this->startResearch->execute($player, $data['skillId']);

        return response()->json($this->game($player->refresh()));
    }

    public function saveLoadout(Request $request, int $position, SaveSkillLoadout $save): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24'],
            'skillIds' => ['present', 'array', 'list', 'max:'.SkillLoadout::MAX_SKILLS],
            'skillIds.*' => ['required', 'string', 'max:40', 'distinct'],
        ]);
        $player = $request->user()->player;
        $save->execute($player, $position, $data['name'], $data['skillIds']);

        return response()->json($this->game($player->refresh()));
    }

    public function activateLoadout(Request $request, ActivateSkillLoadout $activate): JsonResponse
    {
        $data = $request->validate(['position' => ['required', 'integer', 'min:1', 'max:'.SkillLoadout::COUNT]]);
        $player = $request->user()->player;
        $activate->execute($player, (int) $data['position']);

        return response()->json($this->game($player->refresh()));
    }

    /** @return array<string, mixed> */
    private function skills(Player $player): array
    {
        $research = $player->skillResearch()->get()->keyBy('skill_id');
        // Research order: by the sea batch that unlocks each skill, then catalog order (usort is stable).
        $seaOrder = array_flip(array_keys(CaptainSkillCatalog::RESEARCH));
        $catalog = $this->skillCatalog->all();
        usort($catalog, fn (CaptainSkill $a, CaptainSkill $b) => $seaOrder[$a->seaId] <=> $seaOrder[$b->seaId]);

        return [
            'catalog' => array_map(function (CaptainSkill $skill) use ($player, $research): array {
                /** @var SkillResearch|null $entry */
                $entry = $research->get($skill->id);
                $state = match (true) {
                    $entry !== null && $entry->isComplete() => 'learned',
                    $entry !== null => 'researching',
                    $this->startResearch->isUnlocked($player, $skill) => 'available',
                    default => 'locked',
                };

                return [
                    'id' => $skill->id,
                    'name' => $skill->name,
                    'description' => $skill->description,
                    'target' => $skill->target->value,
                    'requiredTargeting' => $skill->requiredTargeting?->value,
                    'sea' => $this->worldCatalog->findSea($skill->seaId)?->name,
                    'researchCost' => $skill->researchCost,
                    'researchHours' => $skill->researchHours,
                    'state' => $state,
                    'startedAt' => $entry?->created_at->toIso8601String(),
                    'completesAt' => $entry?->completes_at->toIso8601String(),
                ];
            }, $catalog),
            'loadouts' => $player->skillLoadouts()->get()->map(fn (SkillLoadout $loadout): array => [
                'position' => $loadout->position,
                'name' => $loadout->name,
                'skillIds' => $loadout->skill_ids,
            ])->values(),
            'activeLoadout' => $player->active_skill_loadout,
            'maxLoadoutSkills' => SkillLoadout::MAX_SKILLS,
        ];
    }

    /** @return array<string, mixed> */
    private function game(Player $player): array
    {
        $weapons = $player->weapons()->with('ship')->orderBy('id')->get();
        $summaries = $weapons->mapWithKeys(fn (OwnedWeapon $weapon) => [$weapon->id => $this->weapon($weapon)]);

        return [
            'player' => [
                'name' => $player->name,
                'faction' => $this->factions->find($player->faction),
                'level' => $player->level,
                'experience' => $player->experience,
                'experienceToNextLevel' => $this->progression->xpToNextLevel($player->level),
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
                    // Destroyed in battle: under repair until completesAt, and cannot sail until then.
                    'repair' => $ship->isUnderRepair() ? [
                        'startedAt' => $ship->repair_started_at->toIso8601String(),
                        'completesAt' => $ship->repair_completes_at->toIso8601String(),
                    ] : null,
                ];
            }),
            'weapons' => $weapons->map(fn (OwnedWeapon $weapon): array => [
                ...$summaries[$weapon->id],
                'shipId' => $weapon->ship?->id,
            ])->values(),
            'fleets' => $player->fleets()->with(['slots', 'salvageDispatch'])->get()->map(fn (Fleet $fleet): array => [
                'id' => $fleet->id,
                'name' => $fleet->name,
                'shipIds' => $fleet->slots->pluck('owned_ship_id'),
                // The salvage the fleet is away on; null while it is in port.
                'salvage' => $fleet->salvageDispatch?->summary($this->missions, $this->worldCatalog),
            ]),
            'maxFleets' => Fleet::MAX_PER_PLAYER,
            'skills' => $this->skills($player),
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
                'types' => array_map(fn (WeaponType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                ], $this->weaponCatalog->types()),
                // Only designs whose rarity the player's progression has unlocked.
                'designs' => array_values(array_map(fn (WeaponDesign $design): array => [
                    ...$this->weaponDesign($design),
                    'baseDamage' => round($design->baseDamage(0), 1),
                    'price' => $design->purchasePrice(),
                ], array_filter($this->weaponCatalog->all(), fn (WeaponDesign $design) => $this->buyWeapon->isAvailable($player, $design)))),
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
            ...$this->weaponDesign($design),
            'enhancement' => $weapon->enhancement,
            'baseDamage' => round($design->baseDamage($weapon->enhancement), 1),
            'enhancementCost' => $design->enhancementCost($weapon->enhancement),
            'nextBaseDamage' => $weapon->enhancement < WeaponDesign::MAX_ENHANCEMENT
                ? round($design->baseDamage($weapon->enhancement + 1), 1)
                : null,
        ];
    }

    /** @return array<string, mixed> Identity and combat mechanics shared by Foundry entries and owned weapons. */
    private function weaponDesign(WeaponDesign $design): array
    {
        return [
            'designId' => $design->id,
            'name' => $design->name,
            'typeId' => $design->type->id,
            'rarity' => $design->rarity->value,
            'icon' => $design->icon(),
            'accuracy' => $design->type->baseAccuracy,
            'targeting' => $design->type->targeting->value,
            'count' => $design->type->count,
        ];
    }
}
