<?php

namespace App\Http\Controllers;

use App\Actions\StartBattle;
use App\Actions\SubmitBattleAction;
use App\Catalogs\BossCatalog;
use App\Catalogs\CaptainSkillCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\WorldCatalog;
use App\Combat\ActionType;
use App\Combat\BattleState;
use App\Combat\CombatAction;
use App\Combat\Combatant;
use App\Combat\CombatEngine;
use App\Combat\Effect;
use App\Combat\LevelGap;
use App\Combat\Side;
use App\Data\BossSkill;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\BattleEvent;
use App\Models\BossVictory;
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
        private CombatEngine $engine,
        private CaptainSkillCatalog $skills,
        private BossCatalog $bosses,
        private WorldCatalog $world,
        private MissionCatalog $missions,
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
        $active = $state->active();
        $playerTurn = $active?->side === Side::Player;

        return [
            'id' => $battle->id,
            'missionId' => $battle->mission_id,
            // The sea the mission sails, so the client can return to it.
            'seaId' => $this->missions->find($battle->mission_id)?->seaId,
            'fleetId' => $battle->fleet_id,
            'version' => $battle->version,
            'round' => $state->round,
            'maxRounds' => CombatEngine::MAX_ROUNDS,
            'outcome' => $battle->outcome?->value,
            'finishedAt' => $battle->finished_at?->toIso8601String(),
            'activeCombatantId' => $active?->id,
            'queue' => $state->queue,
            'combatants' => array_values(array_map(fn (Combatant $combatant): array => $this->combatant($state, $combatant), $state->combatants)),
            'skills' => array_map(fn (string $id): array => [
                'id' => $id,
                'used' => in_array($id, $state->usedSkills['player'], true),
                // Why the active player ship cannot activate it now; null when it can.
                'blocker' => $playerTurn ? $this->engine->skillBlocker($state, $active, $this->skills->find($id)) : null,
            ], $state->loadouts['player']),
            // What the active player ship may do; null while no player ship is active.
            'controls' => $playerTurn ? [
                'attackTargets' => $this->engine->attackTargetsToSelect($state, $active),
                'canWait' => $this->engine->canWait($state),
                'skillUsedThisTurn' => $state->skillThisTurn,
            ] : null,
            // Paid when the battle was won; zero otherwise.
            'rewards' => ['xp' => $battle->xp_reward, 'gold' => $battle->gold_reward, 'levelsGained' => $battle->levels_gained],
            // Boss encounters only: the boss's skills, and what its defeat in this battle opened.
            'boss' => $this->boss($battle, $state),
            'repairs' => $battle->isActive() ? [] : $this->repairs($battle),
            'lastSequence' => (int) $battle->events()->max('sequence'),
            'events' => $battle->events()->where('sequence', '>', $afterSequence)->get()
                ->map(fn (BattleEvent $event): array => $event->toPresentation())->all(),
        ];
    }

    /** @return ?array<string, mixed> */
    private function boss(Battle $battle, BattleState $state): ?array
    {
        $boss = $this->bosses->forMission($battle->mission_id);

        if ($boss === null) {
            return null;
        }

        $defeated = ! $battle->isActive() && BossVictory::query()->where('battle_id', $battle->id)->exists();
        $next = $this->world->successorOf($boss->seaId);

        return [
            'name' => $boss->name,
            'background' => $boss->background,
            'skills' => array_values(array_map(fn (BossSkill $skill): array => [
                'id' => $skill->id,
                'name' => $skill->name,
                'description' => $skill->description,
                'hullThreshold' => $skill->hullThreshold,
                'used' => in_array($skill->id, $state->usedSkills['enemy'], true),
            ], array_merge(...array_values($state->bossSkills)))),
            // This battle defeated the boss for the first time.
            'defeated' => $defeated,
            'unlockedSea' => $defeated && $next !== null ? ['id' => $next->id, 'name' => $next->name] : null,
            'gameCompleted' => $defeated && $next === null,
        ];
    }

    /** @return array<string, mixed> */
    private function combatant(BattleState $state, Combatant $combatant): array
    {
        return [
            ...$combatant->toArray(),
            'hull' => $state->hull[$combatant->id],
            'maxHull' => $combatant->stats->hullPoints,
            'defending' => in_array($combatant->id, $state->defending, true),
            'waited' => in_array($combatant->id, $state->waited, true),
            'effects' => array_map(fn (Effect $effect): array => [
                'skillId' => $effect->skillId,
                'modifiers' => $effect->modifiers,
                'turnsLeft' => $effect->turnsLeft,
            ], $state->effectsOn($combatant->id)),
            // Level-gap penalties on this ship's attacks against each opponent it trails; opponents without one are left out.
            'levelPenalties' => $this->levelPenalties($state, $combatant),
        ];
    }

    /** @return array<string, array{accuracy: int, damage: int}> */
    private function levelPenalties(BattleState $state, Combatant $attacker): array
    {
        $penalties = [];
        foreach ($state->combatants as $target) {
            if ($target->side === $attacker->side || LevelGap::excess($attacker->level, $target->level) === 0) {
                continue;
            }
            $penalties[$target->id] = [
                'accuracy' => LevelGap::accuracyPenalty($attacker->level, $target->level),
                'damage' => LevelGap::damagePenalty($attacker->level, $target->level),
            ];
        }

        return $penalties;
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
