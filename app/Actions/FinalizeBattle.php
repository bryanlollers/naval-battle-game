<?php

namespace App\Actions;

use App\Actions\Expedition\FinalizeExpeditionBattle;
use App\Catalogs\BossCatalog;
use App\Catalogs\ChallengeCatalog;
use App\Catalogs\MissionCatalog;
use App\Catalogs\PlayerProgressionCatalog;
use App\Catalogs\ShipCatalog;
use App\Combat\BattleOutcome;
use App\Combat\Side;
use App\Enums\MissionType;
use App\Enums\ShipFaction;
use App\Enums\ShipType;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\Player;
use LogicException;

/**
 * Closes a battle whose engine state has an outcome: pays victory rewards (XP and gold), charges for restoring the
 * player's sunk ships up to the gold on hand, and advances the day unless the fleet escaped. A boss's first defeat pays its fixed reward and records the victory, which opens the next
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
        private AdvanceDay $advanceDay,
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

        $player = Player::query()->lockForUpdate()->findOrFail($battle->player_id);
        $rewards = ['xp_reward' => 0, 'gold_reward' => 0, 'levels_gained' => 0];

        if ($outcome->isVictory()) {
            [$xp, $gold] = $this->victoryRewards($battle, $player);
            $rewards = [
                'xp_reward' => $xp,
                'gold_reward' => $gold,
                'levels_gained' => $player->gainExperience($xp, $this->progression),
            ];
            $player->gold += $rewards['gold_reward'];
        }

        $repairCost = min($player->gold, $this->repairCost($battle));
        $player->gold -= $repairCost;
        $player->save();

        if ($outcome !== BattleOutcome::Escaped) {
            $this->advanceDay->execute($player);
        }

        $battle->update(['active_player_id' => null, 'outcome' => $outcome, 'finished_at' => now(), 'repair_cost' => $repairCost, ...$rewards]);
    }

    private function repairCost(Battle $battle): int
    {
        return (int) $battle->combatants()
            ->where('side', Side::Player->value)
            ->where('hull', 0)
            ->whereNotNull('owned_ship_id')
            ->get()
            ->sum(fn (BattleCombatant $combatant): int => ShipType::from($combatant->snapshot['shipType'])->repairCost());
    }

    /**
     * XP and gold for a victory. A challenge pays gold only, reduced on replays. A boss pays its fixed reward on its first defeat only, recording that defeat; regular
     * battles pay by tier and enemy bonus, multiplied against the Dreadtide Legion.
     *
     * @return array{int, int}
     */
    private function victoryRewards(Battle $battle, Player $player): array
    {
        $challenge = $this->challenges->forMission($battle->mission_id);
        if ($challenge !== null) {
            if ($player->hasDefeatedCaptain($challenge->captainId)) {
                return [0, $challenge->replayGold()];
            }

            $player->challengeVictories()->create(['captain_id' => $challenge->captainId, 'battle_id' => $battle->id]);

            return [0, $challenge->gold];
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
