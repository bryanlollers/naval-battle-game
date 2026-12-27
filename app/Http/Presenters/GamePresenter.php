<?php

namespace App\Http\Presenters;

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
use Illuminate\Database\Eloquent\Collection;
use LogicException;

final readonly class GamePresenter
{
    public function __construct(
        private ShipCatalog $shipCatalog,
        private WeaponCatalog $weaponCatalog,
        private WorldCatalog $worldCatalog,
        private CaptainSkillCatalog $skillCatalog,
        private PlayerProgressionCatalog $progression,
        private MissionCatalog $missions,
        private FactionCatalog $factions,
    ) {}

    public function game(Player $player): array
    {
        $player->load('bossVictories');

        return [
            'player' => $this->player($player),
            ...$this->ships($player, $player->ships()->orderBy('id')->get(), $player->weapons()->with('ship')->orderBy('id')->get()),
            'fleets' => $this->fleets($player),
            'salvageShips' => $this->salvageShips($player),
            'battleShipIds' => $player->battleShipIds(),
            'maxFleets' => Fleet::MAX_PER_PLAYER,
            'maxSalvageShips' => SalvageShip::MAX_PER_PLAYER,
            'inventoryCapacity' => OwnedWeapon::INVENTORY_CAPACITY,
            'stashCapacity' => OwnedWeapon::STASH_CAPACITY,
            'skills' => $this->skills($player),
            'shipyard' => $this->shipyard($player),
            'foundry' => $this->foundry($player),
        ];
    }

    public function player(Player $player): array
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

    public function inventory(Player $player, array $weaponIds): array
    {
        $weaponIds = array_values(array_filter($weaponIds));
        $ships = $player->ships()->whereIn('owned_weapon_id', $weaponIds)->orderBy('id')->get();
        $weapons = $player->weapons()->with('ship')->whereIn('id', [...$weaponIds, ...$ships->pluck('owned_weapon_id')])->orderBy('id')->get();

        return ['player' => $this->player($player), ...$this->ships($player, $ships, $weapons)];
    }

    public function masteryUpdate(Player $player): array
    {
        return ['player' => $this->player($player), ...$this->ships($player, $player->ships()->orderBy('id')->get(), $player->weapons()->with('ship')->whereHas('ship')->orderBy('id')->get())];
    }

    public function fleets(Player $player): array
    {
        return $player->fleets()->with('slots')->get()->map(fn (Fleet $fleet): array => [
            'id' => $fleet->id,
            'name' => $fleet->name,
            'shipIds' => $fleet->slots->pluck('owned_ship_id'),
        ])->values()->all();
    }

    public function salvageShips(Player $player): array
    {
        return $player->salvageShips()->with('dispatch')->get()
            ->map(fn (SalvageShip $ship): array => $ship->summary($this->missions, $this->worldCatalog))->values()->all();
    }

    public function skills(Player $player): array
    {
        $research = $player->skillResearch()->get()->keyBy('skill_id');
        $seaOrder = array_flip(array_keys(CaptainSkillCatalog::RESEARCH));
        $catalog = $this->skillCatalog->universal();
        usort($catalog, fn (CaptainSkill $a, CaptainSkill $b) => $seaOrder[$a->seaId] <=> $seaOrder[$b->seaId]);

        return [
            'catalog' => array_map(function (CaptainSkill $skill) use ($player, $research): array {
                $entry = $research->get($skill->id);
                $sea = $this->worldCatalog->skillResearchSea($skill);
                $state = match (true) {
                    $entry !== null && $entry->isComplete($player->current_day) => 'learned',
                    $entry !== null => 'researching',
                    $sea !== null && $player->hasOpenedSea($sea) => 'available',
                    default => 'locked',
                };

                return [
                    'id' => $skill->id,
                    'name' => $skill->name,
                    'description' => $skill->description,
                    'target' => $skill->target->value,
                    'requiredTargeting' => $skill->requiredTargeting?->value,
                    'sea' => $sea?->name,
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

    private function shipyard(Player $player): array
    {
        return [
            'designs' => [
                ...array_map(fn (ShipDesign $design): array => [
                    'category' => 'combat',
                    'type' => $design->type->value,
                    'faction' => $design->faction->value,
                    'name' => $design->name,
                    'role' => $design->role,
                    'cost' => $design->type->buildCost(),
                    'buildDays' => $design->type->buildDays(),
                    'description' => $design->visualDescription,
                    'stats' => $design->baseStats,
                ], array_filter($this->shipCatalog->all(), fn (ShipDesign $design) => $design->faction === $player->faction)),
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
        ];
    }

    private function foundry(Player $player): array
    {
        return [
            'types' => array_map(fn (WeaponType $type): array => [
                'id' => $type->id,
                'name' => $type->name,
            ], $this->weaponCatalog->types()),
            'designs' => array_values(array_map(fn (WeaponDesign $design): array => [
                ...$this->weaponDesign($design),
                'baseDamage' => $design->baseDamage(0),
                'price' => $design->purchasePrice(),
            ], array_filter($this->weaponCatalog->all(), fn (WeaponDesign $design) => $player->hasOpenedSea($this->worldCatalog->weaponUnlockSea($design))))),
            'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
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
