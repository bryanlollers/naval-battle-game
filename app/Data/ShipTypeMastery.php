<?php

namespace App\Data;

use App\Catalogs\PlayerProgressionCatalog;
use App\Enums\ShipType;
use InvalidArgumentException;

final readonly class ShipTypeMastery
{
    public const POINTS_PER_LEVEL = 5;

    public const MAX_POINTS_PER_STAT = 20;

    public const RESET_COST_PER_POINT = 200;

    public array $types;

    public function __construct(array $allocations = [])
    {
        $types = [];

        foreach ($allocations as $type => $points) {
            if (ShipType::tryFrom($type) === null) {
                throw new InvalidArgumentException("Unknown mastery ship type: {$type}.");
            }

            if (! is_array($points)) {
                throw new InvalidArgumentException("Invalid mastery allocations for {$type}.");
            }

            foreach ($points as $stat => $value) {
                if (is_int($value) && $value > self::MAX_POINTS_PER_STAT) {
                    throw new InvalidArgumentException("Mastery allocation for {$type} {$stat} exceeds the limit.");
                }
            }

            $types[$type] = new MasteryAllocations($points);
        }

        foreach (ShipType::cases() as $type) {
            $types[$type->value] ??= new MasteryAllocations;
        }

        $this->types = $types;
    }

    public static function earnedAt(int $level): int
    {
        return max(0, $level - PlayerProgressionCatalog::MIN_LEVEL) * self::POINTS_PER_LEVEL;
    }

    public function for(ShipType $type): MasteryAllocations
    {
        return $this->types[$type->value];
    }

    public function total(): int
    {
        return array_sum(array_map(fn (MasteryAllocations $allocations) => $allocations->total(), $this->types));
    }

    public function resetCost(?ShipType $type = null): int
    {
        return ($type === null ? $this->total() : $this->for($type)->total()) * self::RESET_COST_PER_POINT;
    }

    public function without(?ShipType $type = null): self
    {
        if ($type === null) {
            return new self;
        }

        return new self([...$this->toArray(), $type->value => []]);
    }

    public function toArray(): array
    {
        return array_filter(array_map(fn (MasteryAllocations $allocations) => array_filter($allocations->all()), $this->types));
    }
}
