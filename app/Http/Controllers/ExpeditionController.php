<?php

namespace App\Http\Controllers;

use App\Actions\Expedition\AbandonExpedition;
use App\Actions\Expedition\AllocateExpeditionUpgrades;
use App\Actions\Expedition\BuyExpeditionShopItem;
use App\Actions\Expedition\DiscardExpeditionWeapon;
use App\Actions\Expedition\LeaveExpeditionShop;
use App\Actions\Expedition\ResolveExpeditionOffer;
use App\Actions\Expedition\SelectExpeditionNode;
use App\Actions\Expedition\StartExpedition;
use App\Actions\Expedition\StartExpeditionBattle;
use App\Actions\Expedition\SwapExpeditionWeapon;
use App\Actions\Expedition\UpdateExpeditionLoadout;
use App\Actions\Expedition\UseRepairHarbor;
use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\ExpeditionCatalog;
use App\Catalogs\ShipCatalog;
use App\Catalogs\WeaponCatalog;
use App\Combat\Combatant;
use App\Data\CaptainSkill;
use App\Data\ExpeditionStartingShip;
use App\Data\MasteryAllocations;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use App\Enums\ShipPart;
use App\Enums\ShipType;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\ExpeditionShip;
use App\Models\ExpeditionWeapon;
use App\Models\Player;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExpeditionController extends Controller
{
    public function __construct(
        private ExpeditionCatalog $catalog,
        private BossCatalog $bosses,
        private ChallengeCatalog $challenges,
        private WeaponCatalog $weapons,
        private CaptainSkillCatalog $skills,
        private ShipCatalog $shipCatalog,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->state($request->user()->player));
    }

    public function store(Request $request, StartExpedition $start): JsonResponse
    {
        $upgradeRules = collect($this->catalog->upgradeKeys())->mapWithKeys(fn (string $key) => ["ships.*.upgrades.{$key}" => ['required', 'integer', 'min:0']])->all();
        $data = $request->validate([
            'ships' => ['required', 'array', 'list', 'min:'.ExpeditionCatalog::MIN_STARTING_SHIPS, 'max:'.ExpeditionCatalog::MAX_SHIPS],
            'ships.*.shipType' => ['required', Rule::enum(ShipType::class)],
            'ships.*.weaponDesignId' => ['required', 'string', 'max:40'],
            'ships.*.upgrades' => ['required', 'array:'.implode(',', $this->catalog->upgradeKeys())],
            ...$upgradeRules,
            'skillId' => ['required', 'string', 'max:40'],
        ]);
        $fleet = array_map(fn (array $ship) => new ExpeditionStartingShip(
            ShipType::from($ship['shipType']),
            $ship['weaponDesignId'],
            array_map('intval', $ship['upgrades']),
        ), $data['ships']);
        $start->execute($request->user()->player, $fleet, $data['skillId']);

        return response()->json($this->state($request->user()->player), 201);
    }

    public function upgrades(Request $request, AllocateExpeditionUpgrades $allocate): JsonResponse
    {
        $data = $request->validate([
            'allocations' => ['present', 'array', 'list', 'max:60'],
            'statAllocations' => ['sometimes', 'array:'.implode(',', array_keys(MasteryAllocations::BONUS_PER_POINT))],
            'statAllocations.*' => ['required', 'integer', 'min:1', 'max:1000'],
            'allocations.*.shipId' => ['nullable', 'integer', 'min:1', 'required_without:allocations.*.weaponId', 'prohibits:allocations.*.weaponId'],
            'allocations.*.weaponId' => ['nullable', 'integer', 'min:1'],
            'allocations.*.upgrade' => ['required', 'string', Rule::in($this->catalog->upgradeKeys())],
            'allocations.*.amount' => ['required', 'integer', 'min:1', 'max:'.max(ShipUpgrades::MAX_LEVEL, WeaponDesign::MAX_ENHANCEMENT)],
        ]);
        if ($data['allocations'] === [] && ($data['statAllocations'] ?? []) === []) {
            throw ValidationException::withMessages(['allocations' => 'Choose at least one upgrade.']);
        }
        $allocate->execute($request->user()->player, array_map(fn (array $allocation) => [
            'shipId' => isset($allocation['shipId']) ? (int) $allocation['shipId'] : null,
            'weaponId' => isset($allocation['weaponId']) ? (int) $allocation['weaponId'] : null,
            'upgrade' => $allocation['upgrade'],
            'amount' => (int) $allocation['amount'],
        ], $data['allocations']), array_map('intval', $data['statAllocations'] ?? []));

        return response()->json($this->state($request->user()->player));
    }

    public function destroy(Request $request, AbandonExpedition $abandon): JsonResponse
    {
        $abandon->execute($request->user()->player);

        return response()->json($this->state($request->user()->player));
    }

    public function selectNode(Request $request, string $key, SelectExpeditionNode $select): JsonResponse
    {
        $select->execute($request->user()->player, $key);

        return response()->json($this->state($request->user()->player));
    }

    public function startBattle(Request $request, StartExpeditionBattle $start): JsonResponse
    {
        $battle = $start->execute($request->user()->player);

        return response()->json(['battleId' => $battle->id], 201);
    }

    public function resolveOffer(Request $request, ResolveExpeditionOffer $resolve): JsonResponse
    {
        $data = $request->validate([
            'choiceId' => ['present', 'nullable', 'string', 'max:8'],
            'shipId' => ['nullable', 'integer', 'min:1'],
            'replaceShipId' => ['nullable', 'integer', 'min:1'],
        ]);
        $resolve->execute($request->user()->player, $data['choiceId'], $data['shipId'] ?? null, $data['replaceShipId'] ?? null);

        return response()->json($this->state($request->user()->player));
    }

    public function buy(Request $request, BuyExpeditionShopItem $buy): JsonResponse
    {
        $data = $request->validate([
            'itemId' => ['required', 'string', 'max:8'],
            'shipId' => ['nullable', 'integer', 'min:1'],
            'replaceShipId' => ['nullable', 'integer', 'min:1'],
        ]);
        $buy->execute($request->user()->player, $data['itemId'], $data['shipId'] ?? null, $data['replaceShipId'] ?? null);

        return response()->json($this->state($request->user()->player));
    }

    public function leaveShop(Request $request, LeaveExpeditionShop $leave): JsonResponse
    {
        $leave->execute($request->user()->player);

        return response()->json($this->state($request->user()->player));
    }

    public function harbor(Request $request, UseRepairHarbor $harbor): JsonResponse
    {
        $data = $request->validate([
            'shipId' => ['nullable', 'integer', 'min:1'],
            'part' => ['nullable', Rule::enum(ShipPart::class)],
        ]);
        $harbor->execute($request->user()->player, isset($data['shipId']) ? (int) $data['shipId'] : null, isset($data['part']) ? ShipPart::from($data['part']) : null);

        return response()->json($this->state($request->user()->player));
    }

    public function loadout(Request $request, UpdateExpeditionLoadout $update): JsonResponse
    {
        $data = $request->validate([
            'formation' => ['required', 'array', 'min:1', 'max:'.ExpeditionCatalog::MAX_SHIPS],
            'formation.*' => ['integer', 'distinct'],
            'skillIds' => ['present', 'array'],
            'skillIds.*' => ['string', 'max:40', 'distinct'],
        ]);
        $update->execute($request->user()->player, array_map('intval', $data['formation']), array_values($data['skillIds']));

        return response()->json($this->state($request->user()->player));
    }

    public function swapWeapon(Request $request, int $ship, SwapExpeditionWeapon $swap): JsonResponse
    {
        $data = $request->validate(['weaponId' => ['required', 'integer', 'min:1']]);
        $swap->execute($request->user()->player, $ship, (int) $data['weaponId']);

        return response()->json($this->state($request->user()->player));
    }

    public function discardWeapon(Request $request, int $weapon, DiscardExpeditionWeapon $discard): JsonResponse
    {
        $discard->execute($request->user()->player, $weapon);

        return response()->json($this->state($request->user()->player));
    }

    private function state(Player $player): array
    {
        $expedition = $player->expeditions()->reorder()->latest('id')->first();

        return [
            'construction' => [
                'shipPointBudget' => ExpeditionCatalog::SHIP_POINT_BUDGET,
                'minShips' => ExpeditionCatalog::MIN_STARTING_SHIPS,
                'upgradePoints' => ExpeditionCatalog::STARTING_UPGRADE_POINTS,
                'upgradeCap' => ExpeditionCatalog::STARTING_UPGRADE_CAP,
                'unusedShipPointCurrency' => ExpeditionCatalog::UNUSED_SHIP_POINT_CURRENCY,
                'currency' => ExpeditionCatalog::STARTING_CURRENCY,
                'fullFleetCurrency' => ExpeditionCatalog::FULL_FLEET_STARTING_CURRENCY,
                'ships' => array_map(function (ShipType $type) use ($player) {
                    $stats = $this->shipCatalog->find("{$player->faction->value}-{$type->value}")?->baseStats;

                    return [
                        'shipType' => $type->value,
                        'role' => $type->role(),
                        'cost' => $this->catalog->shipPointCost($type),
                        'stats' => $stats === null ? null : array_combine(
                            array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()),
                            array_map(fn (ShipPart $part) => $stats->{$part->stat()}, ShipPart::cases()),
                        ),
                    ];
                }, ShipType::cases()),
                'weapons' => array_map(fn (WeaponDesign $design) => $design->id, $this->catalog->starterWeapons()),
                'skills' => array_map(fn (CaptainSkill $skill) => $skill->id, $this->catalog->starterSkills()),
            ],
            'maxUpgradeLevel' => ShipUpgrades::MAX_LEVEL,
            'maxEnhancement' => WeaponDesign::MAX_ENHANCEMENT,
            'enhancementDamagePercent' => WeaponDesign::ENHANCEMENT_DAMAGE_PERCENT_PER_LEVEL,
            'partBonusPercent' => collect(ShipPart::cases())->mapWithKeys(fn (ShipPart $part) => [$part->value => $part->bonusPercentPerLevel()])->all(),
            'faction' => $player->faction->value,
            'maxShips' => ExpeditionCatalog::MAX_SHIPS,
            'inventoryLimit' => ExpeditionCatalog::INVENTORY_LIMIT,
            'repairPercent' => ExpeditionCatalog::REPAIR_PERCENT,
            'fleetRepairPercent' => ExpeditionCatalog::FLEET_REPAIR_PERCENT,
            'weapons' => collect($this->weapons->all())->mapWithKeys(fn (WeaponDesign $design) => [$design->id => [
                'name' => $design->name,
                'rarity' => $design->rarity->value,
                'type' => $design->type->name,
                'icon' => $design->icon(),
                'targeting' => $design->type->targeting->value,
                'baseDamage' => $design->baseDamage(0),
            ]])->all(),
            'skills' => collect($this->skills->availableTo($player->faction))->mapWithKeys(fn (CaptainSkill $skill) => [$skill->id => [
                'name' => $skill->name,
                'description' => $skill->description,
                'requiredTargeting' => $skill->requiredTargeting?->value,
            ]])->all(),
            'factionSkillId' => $this->skills->forFaction($player->faction)?->id,
            'expedition' => $expedition === null ? null : $this->expedition($expedition),
        ];
    }

    private function expedition(Expedition $expedition): array
    {
        $activeBattle = $expedition->battles()->whereNotNull('active_player_id')->value('id');

        return [
            'id' => $expedition->id,
            'status' => $expedition->status->value,
            'faction' => $expedition->faction->value,
            'level' => $expedition->level,
            'upgradePoints' => $expedition->upgrade_points,
            'currency' => $expedition->currency,
            'act' => $expedition->act,
            'phase' => $this->catalog->phase($expedition->act),
            'battlesWon' => $expedition->battles_won,
            'currentNodeKey' => $expedition->current_node_key,
            'learnedSkills' => $expedition->learned_skills,
            'equippedSkills' => $expedition->equipped_skills,
            'mastery' => [
                'allocations' => $expedition->mastery()->all(),
                'bonuses' => $expedition->mastery()->bonuses(),
                'perPoint' => MasteryAllocations::BONUS_PER_POINT,
                'caps' => Combatant::STAT_CAPS,
                'maxPointsPerStat' => $this->catalog->maxStatPoints($expedition->act),
                'nextPointsPerStat' => $this->catalog->maxStatPoints($this->catalog->nextStatPointsAct($expedition->act)),
                'nextPointsAct' => $this->catalog->nextStatPointsAct($expedition->act),
            ],
            'activeBattleId' => $activeBattle,
            'finishedAt' => $expedition->finished_at?->toIso8601String(),
            'ships' => $expedition->ships()->reorder()->orderByRaw('position is null')->orderBy('position')->get()->map(fn (ExpeditionShip $ship) => [
                'id' => $ship->id,
                'designId' => $ship->design_id,
                'shipType' => $ship->design()->type->value,
                'name' => $ship->name,
                'position' => $ship->position,
                'hull' => $ship->hull,
                'maxHull' => $ship->maxHull(),
                'stats' => get_object_vars(Combatant::effectiveStats($ship->design()->baseStats, $ship->upgrades())),
                'sunk' => $ship->sunk,
                'upgrades' => array_combine(
                    array_map(fn (ShipPart $part) => $part->value, ShipPart::cases()),
                    array_map(fn (ShipPart $part) => $ship->upgrades()->level($part), ShipPart::cases()),
                ),
                'weaponDesignId' => $ship->weapon_design_id,
                'weaponEnhancement' => $ship->weapon_enhancement,
            ])->values()->all(),
            'weapons' => $expedition->weapons->map(fn (ExpeditionWeapon $weapon) => [
                'id' => $weapon->id,
                'designId' => $weapon->design_id,
                'enhancement' => $weapon->enhancement,
            ])->values()->all(),
            'nodes' => $expedition->nodes()->where('act', $expedition->act)->get()->map(fn (ExpeditionNode $node) => [
                'key' => $node->key,
                'layer' => $node->layer,
                'row' => $node->row,
                'type' => $node->type->value,
                'nextKeys' => $node->next_keys,
                'state' => $node->state->value,
                'encounter' => $node->state === ExpeditionNodeState::Locked || ! $node->type->isBattle() ? null : $this->encounter($node),
                'event' => $node->type === ExpeditionNodeType::Event ? $node->contents : null,
                'offer' => $node->offer,
                'currencyReward' => $node->currency_reward,
            ])->values()->all(),
        ];
    }

    private function encounter(ExpeditionNode $node): ?array
    {
        $contents = $node->contents;

        if ($contents === null) {
            return null;
        }

        $specialization = $contents['specialization'] ?? null;
        $modifiers = $contents['modifiers'] ?? [];

        return [
            ...$this->encounterFleet($node, $contents),
            'specialization' => $specialization,
            'modifiers' => $modifiers,
            'bonusEffects' => [
                ...($specialization === null ? [] : [['id' => $specialization, 'kind' => 'specialization', 'effects' => ExpeditionCatalog::SPECIALIZATIONS[$specialization]]]),
                ...array_map(fn (string $id) => ['id' => $id, 'kind' => 'modifier', 'effects' => ExpeditionCatalog::FLEET_MODIFIERS[$id]], $modifiers),
            ],
        ];
    }

    private function encounterFleet(ExpeditionNode $node, array $contents): array
    {
        if (isset($contents['bossId'])) {
            return ['name' => $this->bosses->find($contents['bossId'])?->name, 'ships' => null];
        }

        if (isset($contents['captainId'])) {
            $challenge = $this->challenges->find($contents['captainId']);

            return ['name' => $challenge?->name, 'ships' => $challenge === null ? null : count($challenge->ships) - $this->catalog->eliteEscortsRemoved($node->act, $node->layer)];
        }

        return ['name' => null, 'ships' => count($contents['ships'])];
    }
}
