<?php

namespace App\Actions;

use App\Actions\Expedition\FinalizeExpeditionBattle;
use App\Catalogs\BossCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Combat\Side;
use App\Enums\MissionType;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\OwnedShip;
use App\Models\Player;
use LogicException;

/**
 * Closes a battle whose engine state has an outcome: pays victory rewards (XP and gold) and sends the player's
 * destroyed ships to repair. A boss's first defeat pays its fixed reward and records the victory, which opens the next
 * sea. A Faction Challenge pays in full on the first win, recording it to unlock the next captain, and a reduced
 * reward on replays. Idempotent: a finalized battle is left unchanged, so rewards are paid once. Callers run it inside the
 * transaction that recorded the final action.
 */
final readonly class FinalizeBattle
{
    /** A victory over the rare Dreadtide Legion fleet (RollEnemyFleet::DREADTIDE_PERCENT) pays this many times the usual reward. */
    public const DREADTIDE_REWARD_MULTIPLIER = 2;

    public function __construct(
        private MissionCatalog $missions,
        private PlayerProgressionCatalog $progression,
        private BossCatalog $bosses,
        private ShipCatalog $ships,
        private ChallengeCatalog $challenges,
        private FinalizeExpeditionBattle $finalizeExpedition,
    ) {}

    public function execute(Battle $battle): void
    {
        if (! $battle->isActive()) {
            return;
        }

        $outcome = $battle->battleState()->outcome ?? throw new LogicException('An unfinished battle cannot be finalized.');

        if ($battle->expedition_id !== null) {
            $this->finalizeExpedition->execute($battle, $outcome);

            return;
        }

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
            $player = Player::query()->lockForUpdate()->findOrFail($battle->player_id);
            [$xp, $gold] = $this->victoryRewards($battle, $player);
            $rewards = [
                'xp_reward' => $xp,
                'gold_reward' => $gold,
                'levels_gained' => $player->gainExperience($xp, $this->progression),
            ];
            $player->gold += $rewards['gold_reward'];
            $player->save();
        }

        $battle->update(['active_player_id' => null, 'outcome' => $outcome, 'finished_at' => now(), ...$rewards]);
    }

    /**
     * XP and gold for a victory. A challenge pays in full on its first win and reduced on replays. A boss pays its fixed reward on its first defeat only, recording that defeat; regular
     * battles pay by tier and enemy bonus, multiplied against the Dreadtide Legion.
     *
     * @return array{int, int}
     */
    private function victoryRewards(Battle $battle, Player $player): array
    {
        $challenge = $this->challenges->forMission($battle->mission_id);
        if ($challenge !== null) {
            if ($player->hasDefeatedCaptain($challenge->captainId)) {
                return [$challenge->replayXp(), $challenge->replayGold()];
            }

            $player->challengeVictories()->create(['captain_id' => $challenge->captainId, 'battle_id' => $battle->id]);

            return [$challenge->xp, $challenge->gold];
        }

        $mission = $this->missions->find($battle->mission_id) ?? throw new LogicException('Unknown battle mission.');

        if ($mission->type !== MissionType::Boss) {
            $enemyLevels = $battle->enemyLevels();
            $multiplier = $this->enemyFaction($battle) === ShipFaction::DreadtideLegion ? self::DREADTIDE_REWARD_MULTIPLIER : 1;

            return [$mission->victoryXp($enemyLevels) * $multiplier, $mission->victoryGold($enemyLevels) * $multiplier];
        }

        $boss = $this->bosses->forMission($mission->id) ?? throw new LogicException('Unknown mission boss.');

        if ($player->hasDefeatedBoss($boss)) {
            return [0, 0];
        }

        $player->bossVictories()->create(['boss_id' => $boss->id, 'battle_id' => $battle->id]);

        return [$boss->xp, $boss->gold];
    }

    /** The faction of the enemy fleet. A rolled fleet sails under one faction, so the first enemy ship tells. */
    private function enemyFaction(Battle $battle): ?ShipFaction
    {
        $enemy = $battle->combatants()->where('side', Side::Enemy->value)->first();

        return $enemy === null ? null : $this->ships->find($enemy->snapshot['designId'])?->faction;
    }
}
