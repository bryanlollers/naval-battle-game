<?php

namespace App\Data;

use App\Enums\ShipPart;
use App\Enums\ShipType;
use InvalidArgumentException;

final readonly class ShipUpgrades
{
    public const MAX_LEVEL = 10;

    /** Each part level costs this percent of the ship type's build cost, times the level being reached. */
    public const COST_PERCENT_PER_LEVEL = 5;

    /** Gold to raise a part of a ship of this type from $currentLevel to the next level, or null at the maximum. */
    public static function cost(ShipType $type, int $currentLevel): ?int
    {
        if ($currentLevel < 0 || $currentLevel > self::MAX_LEVEL) {
            throw new InvalidArgumentException('Upgrade level must be between 0 and '.self::MAX_LEVEL.'.');
        }

        if ($currentLevel === self::MAX_LEVEL) {
            return null;
        }

        return intdiv($type->buildCost() * self::COST_PERCENT_PER_LEVEL * ($currentLevel + 1), 100);
    }

    public function __construct(
        public int $hull = 0,
        public int $armorPlating = 0,
        public int $rudder = 0,
        public int $sails = 0,
        public int $bulkheads = 0,
    ) {
        foreach (ShipPart::cases() as $part) {
            $level = $this->level($part);

            if ($level < 0 || $level > self::MAX_LEVEL) {
                throw new InvalidArgumentException("Invalid {$part->value} upgrade level: {$level}. Expected 0 through ".self::MAX_LEVEL.'.');
            }
        }
    }

    public function level(ShipPart $part): int
    {
        return match ($part) {
            ShipPart::Hull => $this->hull,
            ShipPart::ArmorPlating => $this->armorPlating,
            ShipPart::Rudder => $this->rudder,
            ShipPart::Sails => $this->sails,
            ShipPart::Bulkheads => $this->bulkheads,
        };
    }

    public function applyTo(ShipStats $baseStats): ShipStats
    {
        $stats = get_object_vars($baseStats);

        foreach (ShipPart::cases() as $part) {
            $stats[$part->stat()] = $this->scale($stats[$part->stat()], $part);
        }

        return new ShipStats(...$stats);
    }

    private function scale(int $baseValue, ShipPart $part): int
    {
        $multiplierPercent = 100 + $this->level($part) * $part->bonusPercentPerLevel();

        return (int) round($baseValue * $multiplierPercent / 100, 0, PHP_ROUND_HALF_UP);
    }
}
