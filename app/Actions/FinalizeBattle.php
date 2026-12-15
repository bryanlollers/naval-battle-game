<?php

namespace App\Actions;

use App\Catalogs\MissionCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Combat\Side;
use App\Enums\ShipType;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\OwnedShip;
use App\Models\Player;
use LogicException;

/**
 * Closes a battle whose engine state has an outcome: pays victory rewards (XP and gold) and sends the player's
 * destroyed ships to repair. Idempotent: a finalized battle is left unchanged, so rewards are paid once. Callers run
 * it inside the transaction that recorded the final action.
 */
final readonly class FinalizeBattle
{
    public function __construct(
        private MissionCatalog $missions,
        private PlayerProgressionCatalog $progression,
    ) {}

    public function execute(Battle $battle): void
    {
        if (! $battle->isActive()) {
            return;
        }

        $outcome = $battle->battleState()->outcome ?? throw new LogicException('An unfinished battle cannot be finalized.');

        $destroyed = $battle->combatants()
            ->where('side', Side::Player->value)
            ->where('hull', 0)
            ->whereNotNull('owned_ship_id')
            ->get();
        $ships = OwnedShip::query()->whereKey($destroyed->pluck('owned_ship_id'))->get()->keyBy('id');

        $destroyed->each(function (BattleCombatant $combatant) use ($ships): void {
            $ship = $ships->get($combatant->owned_ship_id);

            if ($ship === null) {
                return;
            }

            $seconds = $ship->upgrades()->repairSeconds(ShipType::from($combatant->snapshot['shipType']));
            $ship->update(['repair_started_at' => now(), 'repair_completes_at' => now()->addSeconds($seconds)]);
        });

        $rewards = ['xp_reward' => 0, 'gold_reward' => 0, 'levels_gained' => 0];

        if ($outcome->isVictory()) {
            $mission = $this->missions->find($battle->mission_id) ?? throw new LogicException('Unknown battle mission.');
            $player = Player::query()->lockForUpdate()->findOrFail($battle->player_id);
            $enemyLevels = $battle->enemyLevels();
            $xp = $mission->victoryXp($enemyLevels);
            $rewards = [
                'xp_reward' => $xp,
                'gold_reward' => $mission->victoryGold($enemyLevels),
                'levels_gained' => $player->gainExperience($xp, $this->progression),
            ];
            $player->gold += $rewards['gold_reward'];
            $player->save();
        }

        $battle->update(['active_player_id' => null, 'outcome' => $outcome, 'finished_at' => now(), ...$rewards]);
    }
}
