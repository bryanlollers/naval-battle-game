<?php

namespace App\Http\Controllers;

use App\Actions\BuildSimulatedCombatant;
use App\Actions\StartSimulatedBattle;
use App\Catalogs\BossCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Combat\ActionType;
use App\Combat\BattleState;
use App\Combat\BattleView;
use App\Combat\CombatAction;
use App\Combat\CombatEngine;
use App\Combat\CombatEvent;
use App\Combat\InvalidCombatAction;
use App\Combat\Side;
use App\Data\ShipUpgrades;
use App\Data\WeaponDesign;
use App\Enums\ShipPart;
use App\Models\SkillLoadout;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The combat simulator's battle, resolved by the real CombatEngine. One battle per session, never persisted, and in the
 * same shape as BattleController's so the game's battle screen plays it.
 */
class CombatSimulatorController extends Controller implements HasMiddleware
{
    private const SESSION_KEY = 'combat-simulator';

    private const MAX_FLEET = 3;

    /** A development tool: off unless COMBAT_SIMULATOR=true. */
    public static function middleware(): array
    {
        return [new Middleware(function (Request $request, Closure $next) {
            abort_unless(config('app.combat_simulator'), 404);

            return $next($request);
        })];
    }

    public function __construct(
        private CombatEngine $engine,
        private BattleView $view,
        private BossCatalog $bosses,
    ) {}

    public function store(Request $request, StartSimulatedBattle $start): JsonResponse
    {
        $data = $request->validate([
            'bossId' => ['nullable', 'string', 'max:40'],
            'skillIds' => ['present', 'array', 'list', 'max:'.SkillLoadout::MAX_SKILLS],
            'skillIds.*' => ['string', 'max:40', 'distinct'],
            'factionSkillId' => ['nullable', 'string', 'max:40'],
            ...$this->fleetRules('player', 1),
            ...$this->fleetRules('enemy', $request->input('bossId') === null ? 1 : 0),
        ]);

        try {
            [$state, $events] = $start->execute($data['player'], $data['enemy'] ?? [], $data['bossId'] ?? null, $data['skillIds'], $data['factionSkillId'] ?? null);
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['skillIds' => $exception->getMessage()]);
        }

        $battle = ['bossId' => $data['bossId'] ?? null, 'version' => 0, 'clientActionId' => null, 'events' => []];
        $this->save($request, $battle, $state, $events);

        return response()->json($this->battle($request, 0), 201);
    }

    /** Each configured ship's battle stats and weapon damage, as the engine will use them. */
    public function preview(Request $request, BuildSimulatedCombatant $buildCombatant): JsonResponse
    {
        $data = $request->validate([...$this->fleetRules('player', 0), ...$this->fleetRules('enemy', 0)]);

        return response()->json(array_map(fn (Side $side) => array_map(function (array $ship, int $index) use ($buildCombatant, $side): array {
            $combatant = $buildCombatant->execute($ship, $side, $index + 1);

            return ['stats' => $combatant->stats, 'weaponDamage' => round($combatant->weapon->damage, 1)];
        }, $data[$side->value] ?? [], array_keys($data[$side->value] ?? [])), ['player' => Side::Player, 'enemy' => Side::Enemy]));
    }

    public function show(Request $request): JsonResponse
    {
        $afterSequence = (int) ($request->validate(['afterSequence' => ['sometimes', 'integer', 'min:0']])['afterSequence'] ?? 0);

        return response()->json($this->battle($request, $afterSequence));
    }

    public function act(Request $request): JsonResponse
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
        $battle = $this->stored($request);

        // A retried submission returns the battle unchanged.
        if ($battle['clientActionId'] !== $data['clientActionId']) {
            $state = BattleState::fromArray($battle['state']);
            if ($state->isOver()) {
                throw new ConflictHttpException('The battle is over.');
            }
            if ($battle['version'] !== (int) $data['version']) {
                throw new ConflictHttpException('The battle has moved on; reload it.');
            }

            try {
                $resolved = $this->engine->submit($state, new CombatAction(ActionType::from($data['type']), array_values($data['targets']), $data['skillId'] ?? null));
            } catch (InvalidCombatAction $exception) {
                throw ValidationException::withMessages(['action' => $exception->getMessage()]);
            }

            $battle['version']++;
            $battle['clientActionId'] = $data['clientActionId'];
            $this->save($request, $battle, $state, array_merge(...array_map(fn ($entry) => $entry->events, $resolved)));
        }

        return response()->json($this->battle($request, (int) $data['afterSequence']));
    }

    /** @return array<string, list<mixed>> Rules for one configured fleet of `$min` to three ships. */
    private function fleetRules(string $side, int $min): array
    {
        return [
            $side => [$min > 0 ? 'required' : 'nullable', 'array', 'list', "min:{$min}", 'max:'.self::MAX_FLEET],
            "{$side}.*.name" => ['required', 'string', 'max:40'],
            "{$side}.*.designId" => ['required', 'string', 'max:60'],
            "{$side}.*.weaponId" => ['required', 'string', 'max:60'],
            "{$side}.*.enhancement" => ['required', 'integer', 'min:0', 'max:'.WeaponDesign::MAX_ENHANCEMENT],
            "{$side}.*.level" => ['required', 'integer', 'min:1', 'max:'.PlayerProgressionCatalog::MAX_LEVEL],
            "{$side}.*.upgrades" => ['present', 'array'],
            ...array_combine(
                array_map(fn (ShipPart $part) => "{$side}.*.upgrades.{$part->value}", ShipPart::cases()),
                array_fill(0, count(ShipPart::cases()), ['sometimes', 'integer', 'min:0', 'max:'.ShipUpgrades::MAX_LEVEL]),
            ),
        ];
    }

    /** @return array{bossId: ?string, version: int, clientActionId: ?string, state: array<string, mixed>, events: list<array<string, mixed>>} */
    private function stored(Request $request): array
    {
        return $request->session()->get(self::SESSION_KEY) ?? abort(404, 'No simulated battle. Start one first.');
    }

    /**
     * @param  array<string, mixed>  $battle
     * @param  list<CombatEvent>  $newEvents
     */
    private function save(Request $request, array $battle, BattleState $state, array $newEvents): void
    {
        $sequence = count($battle['events']);
        foreach ($newEvents as $event) {
            $battle['events'][] = ['sequence' => ++$sequence, ...$event->toArray()];
        }
        $battle['state'] = $state->toArray();
        $request->session()->put(self::SESSION_KEY, $battle);
    }

    /** @return array<string, mixed> The battle in BattleController's shape; rewards, repairs and progression never apply. */
    private function battle(Request $request, int $afterSequence): array
    {
        $battle = $this->stored($request);
        $state = BattleState::fromArray($battle['state']);
        $boss = $battle['bossId'] === null ? null : $this->bosses->find($battle['bossId']);

        return [
            'id' => 0,
            'missionId' => 'simulator',
            'seaId' => $boss?->seaId ?? '',
            'fleetId' => null,
            'version' => $battle['version'],
            'outcome' => $state->outcome?->value,
            'finishedAt' => null,
            ...$this->view->present($state),
            'rewards' => ['xp' => 0, 'gold' => 0, 'levelsGained' => 0, 'masteryPoints' => 0],
            'boss' => $boss === null ? null : [
                'name' => $boss->name,
                'background' => $boss->background,
                'skills' => $this->view->bossSkills($state),
                'defeated' => false,
                'unlockedSea' => null,
                'gameCompleted' => false,
            ],
            'challenge' => null,
            'repairCost' => 0,
            'lastSequence' => count($battle['events']),
            'events' => array_values(array_filter($battle['events'], fn (array $event) => $event['sequence'] > $afterSequence)),
        ];
    }
}
