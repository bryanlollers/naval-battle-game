<?php

namespace App\Enums;

/** A player's faction. Purely cosmetic: every faction shares the same ships, weapons, skills and progression. */
enum ShipFaction: string
{
    case CrimsonCorsairs = 'crimson-corsairs';
    case BlackwakeBrotherhood = 'blackwake-brotherhood';
    case VioletCovenant = 'violet-covenant';
    case SapphireMarauders = 'sapphire-marauders';
    case EmeraldReavers = 'emerald-reavers';
    case RoyalLionArmada = 'royal-lion-armada';
    /** Not selectable; a rare enemy fleet in battle missions (RollEnemyFleet::DREADTIDE_PERCENT). */
    case DreadtideLegion = 'dreadtide-legion';

    public function label(): string
    {
        return match ($this) {
            self::CrimsonCorsairs => 'Crimson Corsairs',
            self::BlackwakeBrotherhood => 'Blackwake Brotherhood',
            self::VioletCovenant => 'Violet Covenant',
            self::SapphireMarauders => 'Sapphire Marauders',
            self::EmeraldReavers => 'Emerald Reavers',
            self::RoyalLionArmada => 'Royal Lion Armada',
            self::DreadtideLegion => 'Dreadtide Legion',
        };
    }

    public function shortName(): string
    {
        return match ($this) {
            self::CrimsonCorsairs => 'Crimson',
            self::BlackwakeBrotherhood => 'Blackwake',
            self::VioletCovenant => 'Covenant',
            self::SapphireMarauders => 'Sapphire',
            self::EmeraldReavers => 'Emerald',
            self::RoyalLionArmada => 'Armada',
            self::DreadtideLegion => 'Dreadtide',
        };
    }

    public function isSelectable(): bool
    {
        return $this !== self::DreadtideLegion;
    }

    /** @return list<self> The factions a player may join, in catalog order. */
    public static function selectable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $faction) => $faction->isSelectable()));
    }

    /** @return list<self> The factions a player of this faction fights in missions: every other selectable faction. */
    public function rivals(): array
    {
        return array_values(array_filter(self::selectable(), fn (self $faction) => $faction !== $this));
    }
}
