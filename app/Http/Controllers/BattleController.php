<?php

namespace App\Http\Controllers;

use App\Actions\StartBattle;
use App\Actions\SubmitBattleAction;
use App\Catalogs\BossCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\ActionType;
use App\Combat\BattleState;
use App\Combat\BattleView;
use App\Combat\CombatAction;
use App\Combat\Side;
use App\Data\ShipTypeMastery;
use App\Enums\ExpeditionNodeType;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\BattleEvent;
use App\Models\BossVictory;
use App\Models\ChallengeVictory;
use App\Models\OwnedShip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Server-authoritative battles. Every response carries the current state and the events after the client's
 * `afterSequence`, so a client can animate new results or rebuild after a refresh.
 */
class BattleController extends Controller
{
    public function __construct(
        private BattleView $view,
        private BossCatalog $bosses,
        private WorldCatalog $world,
        private MissionCatalog $missions,
        private ChallengeCatalog $challenges,
    ) {}

    public function store(Request $request, StartBattle $start): JsonResponse
    {
        $data = $request->validate([
            'fleetId' => ['required', 'integer', 'min:1'],
            'missionId' => ['required', 'string', 'max:60'],
        ]);

        $battle = $start->execute($request->user()->player, (int) $data['fleetId'], $data['missionId']);

        return response()->json($this->battle($battle, 0), 201);
    }

    /** The unfinished battle to resume, or null. */
    public function active(Request $request): JsonResponse
    {
        $afterSequence = $this->afterSequence($request);
        $battle = $request->user()->player->activeBattle()->first();

        return response()->json(['battle' => $battle ? $this->battle($battle, $afterSequence) : null]);
    }

    public function show(Request $request, int $battle): JsonResponse
    {
        $afterSequence = $this->afterSequence($request);
        $model = $request->user()->player->battles()->findOrFail($battle);

        return response()->json($this->battle($model, $afterSequence));
    }

    public function act(Request $request, int $battle, SubmitBattleAction $submit): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:0'],
            'clientActionId' => ['required', 'string', 'min:1', 'max:64'],
            'type' => ['required', Rule::enum(ActionType::class)],
            'targets' => ['present', 'array', 'max:3'],
            'targets.*' => ['string', 'max:24', 'distinct'],
            'skillId' => ['nullable', 'string', 'max:40', 'required_if:type,skill', 'prohibited_unless:type,skill'],
            'afterSequence' => ['required', 'integer', 'min:0'],
        ]);

        $action = new CombatAction(ActionType::from($data['type']), array_values($data['targets']), $data['skillId'] ?? null);
        $model = $submit->execute($request->user()->player, $battle, (int) $data['version'], $data['clientActionId'], $action);

        return response()->json($this->battle($model, (int) $data['afterSequence']));
    }

    private function afterSequence(Request $request): int
    {
        return (int) ($request->validate(['afterSequence' => ['sometimes', 'integer', 'min:0']])['afterSequence'] ?? 0);
    }

    /** @return array<string, mixed> */
    private function battle(Battle $battle, int $afterSequence): array
    {
        $state = $battle->battleState();

        return [
            'id' => $battle->id,
            'missionId' => $battle->mission_id,
            // The sea the mission sails, so the client can return to it.
            'seaId' => $this->missions->find($battle->mission_id)?->seaId,
            'fleetId' => $battle->fleet_id,
            'version' => $battle->version,
            'outcome' => $battle->outcome?->value,
            'finishedAt' => $battle->finished_at?->toIso8601String(),
            ...$this->view->present($state),
            // Paid when the battle was won; zero otherwise.
            'rewards' => ['xp' => $battle->xp_reward, 'gold' => $battle->gold_reward, 'levelsGained' => $battle->levels_gained, 'masteryPoints' => $battle->levels_gained * ShipTypeMastery::POINTS_PER_LEVEL],
            // Boss encounters only: the boss's skills, and what its defeat in this battle opened.
            'boss' => $this->boss($battle, $state),
            // Faction Challenge only: the captain fought, so the client can show them and return to their faction.
            'challenge' => $this->challenge($battle),
            'expedition' => $this->expedition($battle),
            'repairs' => $battle->isActive() ? [] : $this->repairs($battle),
            'lastSequence' => (int) $battle->events()->max('sequence'),
            'events' => $battle->events()->where('sequence', '>', $afterSequence)->get()
                ->map(fn (BattleEvent $event): array => $event->toPresentation())->all(),
        ];
    }

    /** @return ?array<string, mixed> */
    private function boss(Battle $battle, BattleState $state): ?array
    {
        $expeditionBossId = $battle->expedition_id === null ? null : ($battle->expeditionNode?->contents['bossId'] ?? null);
        $boss = $expeditionBossId === null ? $this->bosses->forMission($battle->mission_id) : $this->bosses->find($expeditionBossId);

        if ($boss === null) {
            return null;
        }

        $defeated = $expeditionBossId === null && ! $battle->isActive() && BossVictory::query()->where('battle_id', $battle->id)->exists();
        $next = $this->world->successorOf($boss->seaId);

        return [
            'name' => $boss->name,
            'background' => $boss->background,
            'skills' => $this->view->bossSkills($state),
            // This battle defeated the boss for the first time.
            'defeated' => $defeated,
            'unlockedSea' => $defeated && $next !== null ? ['id' => $next->id, 'name' => $next->name] : null,
            'gameCompleted' => $defeated && $next === null,
        ];
    }

    private function expedition(Battle $battle): ?array
    {
        if ($battle->expedition_id === null) {
            return null;
        }

        $expedition = $battle->expedition;
        $node = $battle->expeditionNode;
        $players = $battle->combatants()->where('side', Side::Player->value)->get();

        return [
            'expeditionId' => $expedition->id,
            'nodeType' => $node?->type->value,
            'currencyGained' => $battle->isActive() ? 0 : (int) $node?->currency_reward,
            'sunkShips' => $battle->isActive() ? [] : $players->where('hull', 0)->map(fn (BattleCombatant $combatant) => $combatant->snapshot['name'])->values()->all(),
            'runStatus' => $expedition->status->value,
            'actCleared' => ! $battle->isActive() && $node?->type === ExpeditionNodeType::Boss && $expedition->isActive() ? $node->act : null,
        ];
    }

    /** @return ?array<string, mixed> */
    private function challenge(Battle $battle): ?array
    {
        $challenge = $this->challenges->forMission($battle->mission_id);

        if ($challenge === null) {
            return null;
        }

        return [
            'captainId' => $challenge->captainId,
            'name' => $challenge->name,
            'faction' => $challenge->faction->value,
            'position' => $challenge->position,
            'boss' => $challenge->boss,
            // This battle beat the captain for the first time.
            'firstVictory' => ! $battle->isActive() && ChallengeVictory::query()->where('battle_id', $battle->id)->exists(),
        ];
    }

    /**
     * The player's ships destroyed in a finished battle, with their repair completion.
     *
     * @return list<array{shipId: int, repairCompletesAt: ?string}>
     */
    private function repairs(Battle $battle): array
    {
        $destroyed = $battle->combatants()->where('side', Side::Player->value)->where('hull', 0)->whereNotNull('owned_ship_id')->get();
        $ships = OwnedShip::query()->whereKey($destroyed->pluck('owned_ship_id'))->get()->keyBy('id');

        return $destroyed->map(fn (BattleCombatant $combatant): array => [
            'shipId' => $combatant->owned_ship_id,
            'repairCompletesAt' => $ships->get($combatant->owned_ship_id)?->repair_completes_at?->toIso8601String(),
        ])->values()->all();
    }
}
