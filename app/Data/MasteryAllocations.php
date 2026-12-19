<?php

namespace App\Data;

use InvalidArgumentException;

final readonly class MasteryAllocations
{
    public const BONUS_PER_POINT = [
        'hullPoints' => 5,
        'attack' => 1,
        'defense' => 1,
        'accuracy' => 1,
        'evasion' => 1,
        'speed' => 1,
        'criticalChance' => 1,
        'criticalDamage' => 1,
        'criticalResistance' => 1,
    ];

    public function __construct(public array $points = [])
    {
        foreach ($points as $stat => $value) {
            if (! array_key_exists($stat, self::BONUS_PER_POINT)) {
                throw new InvalidArgumentException("Unknown mastery stat: {$stat}.");
            }

            if (! is_int($value) || $value < 0) {
                throw new InvalidArgumentException("Invalid mastery allocation for {$stat}.");
            }
        }
    }

    public function points(string $stat): int
    {
        return $this->points[$stat] ?? 0;
    }

    public function all(): array
    {
        return self::perStat(fn (string $stat) => $this->points($stat));
    }

    public function total(): int
    {
        return array_sum($this->points);
    }

    public function bonuses(): array
    {
        return self::perStat(fn (string $stat) => $this->points($stat) * self::BONUS_PER_POINT[$stat]);
    }

    public function applyTo(ShipStats $stats): ShipStats
    {
        $values = get_object_vars($stats);

        foreach ($this->bonuses() as $stat => $bonus) {
            $values[$stat] += $bonus;
        }

        return new ShipStats(...$values);
    }

    private static function perStat(callable $value): array
    {
        $stats = array_keys(self::BONUS_PER_POINT);

        return array_combine($stats, array_map($value, $stats));
    }
}
