<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Combat\BattleOutcome;
use App\Combat\Side;
use App\Enums\ExpeditionNodeType;
use App\Enums\ExpeditionStatus;
use App\Models\Battle;
use App\Models\BattleCombatant;
use App\Models\Expedition;
use App\Models\ExpeditionShip;
use LogicException;

final readonly class FinalizeExpeditionBattle
{
    public function __construct(
        private GenerateExpeditionOffer $generateOffer,
    ) {}

    public function execute(Battle $battle, BattleOutcome $outcome): void
    {
        $expedition = Expedition::query()->lockForUpdate()->findOrFail($battle->expedition_id);
        $node = $battle->expeditionNode ?? throw new LogicException('Expedition battle has no node.');

        $battle->combatants()->where('side', Side::Player->value)->whereNotNull('expedition_ship_id')->get()
            ->each(function (BattleCombatant $combatant): void {
                ExpeditionShip::query()->whereKey($combatant->expedition_ship_id)->update([
                    'hull' => $combatant->hull,
                    'sunk' => $combatant->hull === 0,
                    ...($combatant->hull === 0 ? ['position' => null] : []),
                ]);
            });

        $battle->update(['active_player_id' => null, 'outcome' => $outcome, 'finished_at' => now()]);

        if (! $outcome->isVictory()) {
            $expedition->end(ExpeditionStatus::Lost);

            return;
        }

        $currency = match ($node->type) {
            ExpeditionNodeType::Boss => ExpeditionCatalog::BOSS_CURRENCY,
            ExpeditionNodeType::Elite => ExpeditionCatalog::ELITE_CURRENCY,
            default => ExpeditionCatalog::BATTLE_CURRENCY,
        };
        $levels = $node->type === ExpeditionNodeType::Battle ? ExpeditionCatalog::LEVELS_PER_BATTLE : ExpeditionCatalog::LEVELS_PER_ELITE;

        $expedition->update([
            'currency' => $expedition->currency + $currency,
            'battles_won' => $expedition->battles_won + 1,
        ]);
        $expedition->gainLevels($levels);
        $node->update(['currency_reward' => $currency]);

        $node->update(['offer' => ['choices' => $this->generateOffer->execute($expedition->refresh(), $node), 'resolved' => false]]);
    }
}
