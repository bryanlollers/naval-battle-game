<?php

namespace App\Actions\Expedition;

use App\Catalogs\ExpeditionCatalog;
use App\Enums\ExpeditionNodeState;
use App\Enums\ExpeditionNodeType;
use Random\Engine\Mt19937;
use Random\Randomizer;

final readonly class GenerateExpeditionMap
{
    public const BOSS_KEY = 'boss';

    public const BRANCH_PERCENT = 40;

    public function execute(int $seed, int $act): array
    {
        $random = new Randomizer(new Mt19937($seed ^ ($act * 7919)));
        $nodes = [];

        $types = [];
        for ($layer = 0; $layer < ExpeditionCatalog::LAYERS; $layer++) {
            for ($row = 0; $row < ExpeditionCatalog::ROWS; $row++) {
                $types[$layer][$row] = $layer === ExpeditionCatalog::SUPPLY_LAYER ? $this->supplyType($row) : $this->rollType($layer, $row, $random);
            }
        }

        for ($layer = 0; $layer < ExpeditionCatalog::LAYERS; $layer++) {
            for ($row = 0; $row < ExpeditionCatalog::ROWS; $row++) {
                $nodes[] = [
                    'key' => self::key($layer, $row),
                    'layer' => $layer,
                    'row' => $row,
                    'type' => $types[$layer][$row],
                    'next_keys' => $this->nextKeys($layer, $row, $types[$layer + 1] ?? [], $random),
                    'state' => $layer === 0 ? ExpeditionNodeState::Available : ExpeditionNodeState::Locked,
                ];
            }
        }

        $nodes[] = [
            'key' => self::BOSS_KEY,
            'layer' => ExpeditionCatalog::LAYERS,
            'row' => intdiv(ExpeditionCatalog::ROWS, 2),
            'type' => ExpeditionNodeType::Boss,
            'next_keys' => [],
            'state' => ExpeditionNodeState::Locked,
        ];

        return $nodes;
    }

    public static function key(int $layer, int $row): string
    {
        return "l{$layer}r{$row}";
    }

    private function supplyType(int $row): ExpeditionNodeType
    {
        return $row % 2 === 0 ? ExpeditionNodeType::Repair : ExpeditionNodeType::Shop;
    }

    private function rollType(int $layer, int $row, Randomizer $random): ExpeditionNodeType
    {
        if ($layer === 0) {
            return ExpeditionNodeType::Battle;
        }

        if ($layer === ExpeditionCatalog::REPAIR_LAYER) {
            return $row === ExpeditionCatalog::ELITE_FREE_ROW
                ? ExpeditionNodeType::Repair
                : $this->weighted(ExpeditionCatalog::HARBOR_STOP_WEIGHTS, $random);
        }

        $weights = ExpeditionCatalog::STOP_WEIGHTS_BY_LAYER[$layer];
        if ($row === ExpeditionCatalog::ELITE_FREE_ROW) {
            unset($weights[ExpeditionNodeType::Elite->value]);
        }

        return $this->weighted($weights, $random);
    }

    private function weighted(array $weights, Randomizer $random): ExpeditionNodeType
    {
        $roll = $random->getInt(1, array_sum($weights));
        foreach ($weights as $type => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return ExpeditionNodeType::from($type);
            }
        }

        return ExpeditionNodeType::Battle;
    }

    private function nextKeys(int $layer, int $row, array $nextTypes, Randomizer $random): array
    {
        if ($layer === ExpeditionCatalog::LAYERS - 1) {
            return [self::BOSS_KEY];
        }

        $rows = [$row];
        foreach ([$row - 1, $row + 1] as $neighbour) {
            if ($neighbour >= 0 && $neighbour < ExpeditionCatalog::ROWS && $random->getInt(1, 100) <= self::BRANCH_PERCENT) {
                $rows[] = $neighbour;
            }
        }

        foreach ($this->requiredTypes($layer + 1) as $type) {
            $reachable = array_filter($rows, fn (int $next) => $nextTypes[$next] === $type);
            if ($reachable === []) {
                $candidates = array_values(array_filter(
                    [$row - 1, $row + 1],
                    fn (int $next) => $next >= 0 && $next < ExpeditionCatalog::ROWS && $nextTypes[$next] === $type,
                ));
                $rows[] = $candidates[$random->getInt(0, count($candidates) - 1)];
            }
        }

        $rows = array_values(array_unique($rows));
        sort($rows);

        return array_map(fn (int $next) => self::key($layer + 1, $next), $rows);
    }

    private function requiredTypes(int $layer): array
    {
        return match ($layer) {
            ExpeditionCatalog::REPAIR_LAYER => [ExpeditionNodeType::Repair],
            ExpeditionCatalog::SUPPLY_LAYER => [ExpeditionNodeType::Repair, ExpeditionNodeType::Shop],
            default => [],
        };
    }
}
