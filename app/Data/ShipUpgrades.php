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

    public function invested(ShipType $type): int
    {
        $total = 0;

        foreach (ShipPart::cases() as $part) {
            for ($level = 0; $level < $this->level($part); $level++) {
                $total += self::cost($type, $level);
            }
        }

        return $total;
    }

    public static function max(): self
    {
        return new self(self::MAX_LEVEL, self::MAX_LEVEL, self::MAX_LEVEL, self::MAX_LEVEL, self::MAX_LEVEL);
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

    /** Sum of every part's upgrade level. */
    public function totalLevel(): int
    {
        return array_sum(array_map($this->level(...), ShipPart::cases()));
    }

    public static function gainsByType(): array
    {
        $gains = [];

        foreach (ShipType::cases() as $type) {
            foreach (ShipPart::cases() as $part) {
                $gains[$type->value][$part->value] = $part->gainPerLevel($type);
            }
        }

        return $gains;
    }

    public function applyTo(ShipType $type): ShipStats
    {
        $stats = get_object_vars($type->baseStats());

        foreach (ShipPart::cases() as $part) {
            $stats[$part->stat()] += $this->level($part) * $part->gainPerLevel($type);
        }

        return new ShipStats(...$stats);
    }
}
