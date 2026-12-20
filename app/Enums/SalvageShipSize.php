<?php

namespace App\Enums;

enum SalvageShipSize: string
{
    case Small = 'small';
    case Medium = 'medium';
    case Large = 'large';
    case ExtraLarge = 'extra-large';

    public function shipName(): string
    {
        return match ($this) {
            self::Small => 'Skiff',
            self::Medium => 'Schooner',
            self::Large => 'Merchantman',
            self::ExtraLarge => 'Indiaman',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Small => 'A light recovery vessel suited for gathering cargo from shallow wrecks.',
            self::Medium => 'A versatile sailing vessel with expanded cargo space for salvage operations.',
            self::Large => 'A sturdy cargo vessel capable of hauling large quantities of recovered treasure.',
            self::ExtraLarge => 'A massive trading vessel with exceptional cargo capacity for extensive salvage expeditions.',
        };
    }

    public function buildCost(): int
    {
        return match ($this) {
            self::Small => 50_000,
            self::Medium => 100_000,
            self::Large => 150_000,
            self::ExtraLarge => 200_000,
        };
    }

    public function buildDays(): int
    {
        return match ($this) {
            self::Small => 2,
            self::Medium => 4,
            self::Large => 6,
            self::ExtraLarge => 8,
        };
    }

    public function goldMultiplierPercent(): int
    {
        return match ($this) {
            self::Small => 100,
            self::Medium => 150,
            self::Large => 200,
            self::ExtraLarge => 250,
        };
    }
}
