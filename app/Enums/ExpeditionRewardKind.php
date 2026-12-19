<?php

namespace App\Enums;

enum ExpeditionRewardKind: string
{
    case Recruit = 'recruit';
    case Weapon = 'weapon';
    case Enhancement = 'enhancement';
    case PartUpgrade = 'part-upgrade';
    case Skill = 'skill';
    case HullRecovery = 'hull-recovery';

    public function needsShip(): bool
    {
        return in_array($this, [self::Enhancement, self::PartUpgrade], true);
    }
}
