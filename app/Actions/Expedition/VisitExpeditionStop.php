<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Enums\ExpeditionEventOutcome;
use App\Enums\ExpeditionNodeType;
use App\Models\Expedition;
use App\Models\ExpeditionNode;
use App\Models\ExpeditionShip;
use Random\Randomizer;

final readonly class VisitExpeditionStop
{
    public function __construct(
        private RollExpeditionEncounter $rollEncounter,
        private GenerateExpeditionOffer $generateOffer,
    ) {}

    public function execute(Expedition $expedition, ExpeditionNode $node): void
    {
        match ($node->type) {
            ExpeditionNodeType::Treasure => $this->treasure($expedition, $node),
            ExpeditionNodeType::Event => $this->event($expedition, $node),
            ExpeditionNodeType::Repair => null,
            ExpeditionNodeType::Shop => $node->offer === null ? $this->offer($expedition, $node) : null,
            default => $node->update(['contents' => $this->rollEncounter->execute($expedition, $node)]),
        };
    }

    private function treasure(Expedition $expedition, ExpeditionNode $node): void
    {
        $this->award($expedition, $node, ExpeditionCatalog::TREASURE_CURRENCY);
        $this->offer($expedition, $node);
    }

    private function event(Expedition $expedition, ExpeditionNode $node): void
    {
        $random = RollExpeditionEncounter::randomFor($expedition, $node, 'event');
        $outcome = $this->rollOutcome($random);

        match ($outcome) {
            ExpeditionEventOutcome::Windfall => $this->award($expedition, $node, $random->getInt(...ExpeditionCatalog::WINDFALL_CURRENCY)),
            ExpeditionEventOutcome::Storm => $expedition->afloat()->each(fn (ExpeditionShip $ship) => $ship->damage(ExpeditionCatalog::STORM_DAMAGE_PERCENT)),
            ExpeditionEventOutcome::Salvage => null,
        };

        $node->update(['contents' => [
            'outcome' => $outcome->value,
            ...($outcome === ExpeditionEventOutcome::Storm ? ['percent' => ExpeditionCatalog::STORM_DAMAGE_PERCENT] : []),
        ]]);

        if ($outcome === ExpeditionEventOutcome::Salvage) {
            $this->offer($expedition, $node);

            return;
        }

        $expedition->completeNode($node);
    }

    private function award(Expedition $expedition, ExpeditionNode $node, int $currency): void
    {
        $expedition->update(['currency' => $expedition->currency + $currency]);
        $node->update(['currency_reward' => $currency]);
    }

    private function offer(Expedition $expedition, ExpeditionNode $node): void
    {
        $node->update(['offer' => ['choices' => $this->generateOffer->execute($expedition->refresh(), $node), 'resolved' => false]]);
    }

    private function rollOutcome(Randomizer $random): ExpeditionEventOutcome
    {
        $roll = $random->getInt(1, array_sum(ExpeditionCatalog::EVENT_OUTCOME_WEIGHTS));
        foreach (ExpeditionCatalog::EVENT_OUTCOME_WEIGHTS as $value => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return ExpeditionEventOutcome::from($value);
            }
        }

        return ExpeditionEventOutcome::Windfall;
    }
}
