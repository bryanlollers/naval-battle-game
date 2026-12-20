<?php

namespace App\Http\Controllers;

use App\Actions\ActivateSkillLoadout;
use App\Actions\AllocateMasteryPoints;
use App\Actions\BuildSalvageShip;
use App\Actions\BuildShip;
use App\Actions\BuyWeapon;
use App\Actions\CreateFleet;
use App\Actions\DeleteFleet;
use App\Actions\EnhanceWeapon;
use App\Actions\EquipWeapon;
use App\Actions\ResetMasteryPoints;
use App\Actions\SaveFleet;
use App\Actions\SaveSkillLoadout;
use App\Actions\SellSalvageShip;
use App\Actions\SellShip;
use App\Actions\SellWeapon;
use App\Actions\StartSkillResearch;
use App\Actions\StashWeapon;
use App\Actions\UnstashWeapon;
use App\Actions\UpgradeShipPart;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\FactionCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\Combatant;
use App\Data\CaptainSkill;
use App\Data\MasteryAllocations;
use App\Data\ShipDesign;
use App\Data\ShipTypeMastery;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Data\WeaponType;
use App\Enums\SalvageShipSize;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Models\Fleet;
use App\Models\OwnedShip;
use App\Models\OwnedWeapon;
use App\Models\Player;
use App\Models\SalvageShip;
use App\Models\SkillLoadout;
use App\Models\SkillResearch;
use Illuminate\Database\Eloquent\Collection;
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

    public function createFleet(Request $request, CreateFleet $create): JsonResponse
    {
        $player = $request->user()->player;
        $create->execute($player);

        return response()->json(['fleets' => $this->fleets($player)], 201);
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

        return response()->json(['fleets' => $this->fleets($player)]);
    }

    public function deleteFleet(Request $request, int $fleet, DeleteFleet $delete): JsonResponse
    {
        $player = $request->user()->player;
        $delete->execute($player, $fleet);

        return response()->json(['fleets' => $this->fleets($player)]);
    }

    public function equipWeapon(Request $request, int $ship, EquipWeapon $equip): JsonResponse
    {
        $data = $request->validate(['weaponId' => ['required', 'integer', 'min:1']]);
        $player = $request->user()->player;
        // The ship's current weapon goes to the weapon's holder, if any: both weapons and both ships change.
        $replaced = $player->ships()->whereKey($ship)->value('owned_weapon_id');
        $equip->execute($player, $ship, (int) $data['weaponId']);

        return response()->json($this->inventory($player, [(int) $data['weaponId'], $replaced]));
    }

    public function buildShip(Request $request, BuildShip $build): JsonResponse
    {
        $data = $request->validate(['type' => ['required', 'string', Rule::enum(ShipType::class)]]);
        $player = $request->user()->player;
        $built = $build->execute($player, ShipType::from($data['type']));

        return response()->json($this->inventory($player->refresh(), [$built->owned_weapon_id]), 201);
    }

    public function buildSalvageShip(Request $request, BuildSalvageShip $build): JsonResponse
    {
        $data = $request->validate(['size' => ['required', 'string', Rule::enum(SalvageShipSize::class)]]);
        $player = $request->user()->player;
        $build->execute($player, SalvageShipSize::from($data['size']));

        return response()->json(['player' => $this->player($player->refresh()), 'salvageShips' => $this->salvageShips($player)], 201);
    }

    public function sellShip(Request $request, int $ship, SellShip $sell): JsonResponse
    {
        $player = $request->user()->player;
        $weaponId = $sell->execute($player, $ship);

        return response()->json([...$this->inventory($player->refresh(), [$weaponId]), 'fleets' => $this->fleets($player)]);
    }

    public function sellSalvageShip(Request $request, int $ship, SellSalvageShip $sell): JsonResponse
    {
        $player = $request->user()->player;
        $sell->execute($player, $ship);

        return response()->json(['player' => $this->player($player->refresh()), 'salvageShips' => $this->salvageShips($player)]);
    }

    public function upgradeShip(Request $request, int $ship, UpgradeShipPart $upgrade): JsonResponse
    {
        $data = $request->validate(['part' => ['required', 'string', Rule::enum(ShipPart::class)]]);
        $player = $request->user()->player;
        $upgrade->execute($player, $ship, ShipPart::from($data['part']));

        return response()->json($this->inventory($player->refresh(), [$player->ships()->whereKey($ship)->value('owned_weapon_id')]));
    }

    public function buyWeapon(Request $request): JsonResponse
    {
        $data = $request->validate(['designId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $bought = $this->buyWeapon->execute($player, $data['designId']);

        return response()->json($this->inventory($player->refresh(), [$bought->id]), 201);
    }

    public function enhanceWeapon(Request $request, int $weapon, EnhanceWeapon $enhance): JsonResponse
    {
        $player = $request->user()->player;
        $enhance->execute($player, $weapon);

        return response()->json($this->inventory($player->refresh(), [$weapon]));
    }

    public function stashWeapon(Request $request, int $weapon, StashWeapon $stash): JsonResponse
    {
        $player = $request->user()->player;
        $stash->execute($player, $weapon);

        return response()->json($this->inventory($player->refresh(), [$weapon]));
    }

    public function unstashWeapon(Request $request, int $weapon, UnstashWeapon $unstash): JsonResponse
    {
        $player = $request->user()->player;
        $unstash->execute($player, $weapon);

        return response()->json($this->inventory($player->refresh(), [$weapon]));
    }

    public function sellWeapon(Request $request, int $weapon, SellWeapon $sell): JsonResponse
    {
        $player = $request->user()->player;
        $sell->execute($player, $weapon);

        return response()->json(['player' => $this->player($player->refresh())]);
    }

    public function researchSkill(Request $request): JsonResponse
    {
        $data = $request->validate(['skillId' => ['required', 'string', 'max:40']]);
        $player = $request->user()->player;
        $this->startResearch->execute($player, $data['skillId']);
        $player->refresh();

        return response()->json(['player' => $this->player($player), 'skills' => $this->skills($player)]);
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

        return response()->json(['skills' => $this->skills($player->refresh())]);
    }

    public function activateLoadout(Request $request, ActivateSkillLoadout $activate): JsonResponse
    {
        $data = $request->validate(['position' => ['required', 'integer', 'min:1', 'max:'.SkillLoadout::COUNT]]);
        $player = $request->user()->player;
        $activate->execute($player, (int) $data['position']);

        return response()->json(['skills' => $this->skills($player->refresh())]);
    }

    public function allocateMastery(Request $request, AllocateMasteryPoints $allocate): JsonResponse
    {
        $stats = array_keys(MasteryAllocations::BONUS_PER_POINT);
        $types = array_map(fn (ShipType $type) => $type->value, ShipType::cases());
        $rules = ['allocations' => ['required', 'array:'.implode(',', $types)]];

        foreach ($types as $type) {
            $rules["allocations.{$type}"] = ['required', 'array:'.implode(',', $stats)];

            foreach ($stats as $stat) {
                $rules["allocations.{$type}.{$stat}"] = ['required', 'integer', 'min:0', 'max:'.ShipTypeMastery::MAX_POINTS_PER_STAT];
            }
        }

        $data = $request->validate($rules);
        $player = $request->user()->player;
        $allocate->execute($player, array_map(fn (array $points) => array_map(intval(...), $points), $data['allocations']));

        return response()->json($this->masteryUpdate($player->refresh()));
    }

    public function resetMastery(Request $request, ResetMasteryPoints $reset): JsonResponse
    {
        $data = $request->validate(['shipType' => ['required', 'string', 'in:all,'.implode(',', array_map(fn (ShipType $type) => $type->value, ShipType::cases()))]]);
        $player = $request->user()->player;
        $reset->execute($player, ShipType::tryFrom($data['shipType']));

        return response()->json($this->masteryUpdate($player->refresh()));
    }

    private function masteryUpdate(Player $player): array
    {
        return ['player' => $this->player($player), ...$this->ships($player, $player->ships()->orderBy('id')->get(), $player->weapons()->with('ship')->whereHas('ship')->orderBy('id')->get())];
    }

    /** @return array<string, mixed> */
    private function skills(Player $player): array
    {
        $research = $player->skillResearch()->get()->keyBy('skill_id');
        // Research order: by the sea batch that unlocks each skill, then catalog order (usort is stable).
        $seaOrder = array_flip(array_keys(CaptainSkillCatalog::RESEARCH));
        $catalog = $this->skillCatalog->universal();
        usort($catalog, fn (CaptainSkill $a, CaptainSkill $b) => $seaOrder[$a->seaId] <=> $seaOrder[$b->seaId]);

        return [
            'catalog' => array_map(function (CaptainSkill $skill) use ($player, $research): array {
                /** @var SkillResearch|null $entry */
                $entry = $research->get($skill->id);
                $state = match (true) {
                    $entry !== null && $entry->isComplete($player->current_day) => 'learned',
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
                    'researchDays' => $skill->researchDays,
                    'state' => $state,
                    'completesOnDay' => $entry?->completes_on_day,
                ];
            }, $catalog),
            'loadouts' => $player->skillLoadouts()->get()->map(fn (SkillLoadout $loadout): array => [
                'position' => $loadout->position,
                'name' => $loadout->name,
                'skillIds' => $loadout->skill_ids,
            ])->values(),
            'activeLoadout' => $player->active_skill_loadout,
            'maxLoadoutSkills' => SkillLoadout::MAX_SKILLS,
            // Always learned and always in battle; never researched or placed in a preset.
            'factionSkill' => ($factionSkill = $this->skillCatalog->forFaction($player->faction)) === null ? null : [
                'id' => $factionSkill->id,
                'name' => $factionSkill->name,
                'description' => $factionSkill->description,
                'target' => $factionSkill->target->value,
                'requiredTargeting' => $factionSkill->requiredTargeting?->value,
                'faction' => $player->faction->value,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function game(Player $player): array
    {
        // Skill and weapon availability both check boss gates: load the victories once for the whole response.
        $player->load('bossVictories');

        return [
            'player' => $this->player($player),
            ...$this->ships($player, $player->ships()->orderBy('id')->get(), $player->weapons()->with('ship')->orderBy('id')->get()),
            'fleets' => $this->fleets($player),
            'salvageShips' => $this->salvageShips($player),
            // Ships in the active battle: they cannot be upgraded or change weapons until it ends.
            'battleShipIds' => $player->battleShipIds(),
            'maxFleets' => Fleet::MAX_PER_PLAYER,
            'maxSalvageShips' => SalvageShip::MAX_PER_PLAYER,
            'inventoryCapacity' => OwnedWeapon::INVENTORY_CAPACITY,
            'stashCapacity' => OwnedWeapon::STASH_CAPACITY,
            'skills' => $this->skills($player),
            'shipyard' => [
                'designs' => [
                    ...array_values(array_map(fn (ShipDesign $design): array => [
                        'category' => 'combat',
                        'type' => $design->type->value,
                        'faction' => $design->faction->value,
                        'name' => $design->name,
                        'role' => $design->role,
                        'cost' => $design->type->buildCost(),
                        'buildDays' => $design->type->buildDays(),
                        'description' => $design->visualDescription,
                        'stats' => $design->baseStats,
                    ], array_filter($this->shipCatalog->all(), fn (ShipDesign $design) => $design->faction === $player->faction))),
                    ...array_map(fn (SalvageShipSize $size): array => [
                        'category' => 'salvage',
                        'type' => $size->value,
                        'name' => $size->shipName(),
                        'role' => 'Salvage vessel',
                        'cost' => $size->buildCost(),
                        'buildDays' => $size->buildDays(),
                        'description' => $size->description(),
                        'goldMultiplier' => $size->goldMultiplierPercent() / 100,
                    ], SalvageShipSize::cases()),
                ],
                'maxUpgradeLevel' => ShipUpgrades::MAX_LEVEL,
                'partGains' => ShipUpgrades::gainsByType(),
            ],
            'foundry' => [
                'types' => array_map(fn (WeaponType $type): array => [
                    'id' => $type->id,
                    'name' => $type->name,
                ], $this->weaponCatalog->types()),
                // Only designs whose rarity the player's progression has unlocked.
                'designs' => array_values(array_map(fn (WeaponDesign $design): array => [
                    ...$this->weaponDesign($design),
                    'baseDamage' => $design->baseDamage(0),
                    'price' => $design->purchasePrice(),
                ], array_filter($this->weaponCatalog->all(), fn (WeaponDesign $design) => $this->buyWeapon->isAvailable($player, $design)))),
                'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
            ],
        ];
    }

    /**
     * The inventory a change touched: the given weapons and the ships that hold them, with the player for their gold.
     * The client merges these into its lists by id.
     *
     * @param  list<int|null>  $weaponIds
     * @return array<string, mixed>
     */
    private function inventory(Player $player, array $weaponIds): array
    {
        $weaponIds = array_values(array_filter($weaponIds));
        $ships = $player->ships()->whereIn('owned_weapon_id', $weaponIds)->orderBy('id')->get();
        $weapons = $player->weapons()->with('ship')->whereIn('id', [...$weaponIds, ...$ships->pluck('owned_weapon_id')])->orderBy('id')->get();

        return ['player' => $this->player($player), ...$this->ships($player, $ships, $weapons)];
    }

    /** @return array<string, mixed> */
    private function player(Player $player): array
    {
        return [
            'id' => $player->id,
            'name' => $player->name,
            'faction' => $this->factions->find($player->faction),
            'level' => $player->level,
            'experience' => $player->experience,
            'experienceToNextLevel' => $this->progression->xpToNextLevel($player->level),
            'gold' => $player->gold,
            'currentDay' => $player->current_day,
            'mastery' => $this->mastery($player),
        ];
    }

    private function mastery(Player $player): array
    {
        $mastery = $player->mastery();

        return [
            'earned' => $player->masteryEarned(),
            'allocated' => $mastery->total(),
            'available' => $player->masteryEarned() - $mastery->total(),
            'resetCost' => $mastery->resetCost(),
            'perPoint' => MasteryAllocations::BONUS_PER_POINT,
            'maxPerStat' => ShipTypeMastery::MAX_POINTS_PER_STAT,
            'caps' => Combatant::STAT_CAPS,
            'shipTypes' => array_map(fn (ShipType $type) => [
                'type' => $type->value,
                'allocations' => $mastery->for($type)->all(),
                'bonuses' => $mastery->for($type)->bonuses(),
                'allocated' => $mastery->for($type)->total(),
                'resetCost' => $mastery->resetCost($type),
            ], ShipType::cases()),
        ];
    }

    /**
     * Ship and weapon entries. Every ship's weapon must be among the weapons.
     *
     * @param  Collection<int, OwnedShip>  $ships
     * @param  Collection<int, OwnedWeapon>  $weapons
     * @return array{ships: list<array<string, mixed>>, weapons: list<array<string, mixed>>}
     */
    private function ships(Player $player, Collection $ships, Collection $weapons): array
    {
        $summaries = $weapons->mapWithKeys(fn (OwnedWeapon $weapon) => [$weapon->id => $this->weapon($weapon)]);
        $mastery = $player->mastery();

        return [
            'ships' => $ships->map(function (OwnedShip $ship) use ($summaries, $mastery): array {
                $design = $this->shipCatalog->find($ship->design_id)
                    ?? throw new LogicException('Unknown owned ship design.');
                $upgrades = $ship->upgrades();

                return [
                    'id' => $ship->id,
                    'name' => $ship->name,
                    'type' => $design->type->value,
                    'faction' => $design->faction->value,
                    'stats' => Combatant::effectiveStats($design->type, $upgrades, $mastery->for($design->type)),
                    'upgradedStats' => $upgrades->applyTo($design->type),
                    'upgrades' => $upgrades,
                    'upgradeCosts' => array_combine(
                        array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()),
                        array_map(fn (ShipPart $part) => ShipUpgrades::cost($design->type, $upgrades->level($part)), ShipPart::cases()),
                    ),
                    'weapon' => $summaries[$ship->owned_weapon_id] ?? throw new LogicException('Ship has no weapon.'),
                    'completesOnDay' => $ship->completes_on_day,
                    'sellPrice' => $ship->sellPrice($design->type),
                ];
            })->values()->all(),
            'weapons' => $weapons->map(fn (OwnedWeapon $weapon): array => [
                ...$summaries[$weapon->id],
                'shipId' => $weapon->ship?->id,
                'stashed' => $weapon->stashed,
            ])->values()->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function fleets(Player $player): array
    {
        return $player->fleets()->with('slots')->get()->map(fn (Fleet $fleet): array => [
            'id' => $fleet->id,
            'name' => $fleet->name,
            'shipIds' => $fleet->slots->pluck('owned_ship_id'),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function salvageShips(Player $player): array
    {
        return $player->salvageShips()->with('dispatch')->get()
            ->map(fn (SalvageShip $ship): array => $ship->summary($this->missions, $this->worldCatalog))->values()->all();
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
            'sellPrice' => $design->sellPrice($weapon->enhancement),
            'baseDamage' => $design->baseDamage($weapon->enhancement),
            'enhancementCost' => $design->enhancementCost($weapon->enhancement),
            'nextBaseDamage' => $weapon->enhancement < WeaponDesign::MAX_ENHANCEMENT
                ? $design->baseDamage($weapon->enhancement + 1)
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
