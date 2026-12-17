<?php

namespace App\Enums;

enum SkillCategory: string
{
    case OffensiveBuff = 'offensive-buff';
    case AccuracyBuff = 'accuracy-buff';
    case DefensiveBuff = 'defensive-buff';
    case Recovery = 'recovery';
    case OffensiveDebuff = 'offensive-debuff';
    case AccuracyDebuff = 'accuracy-debuff';
    case TargetingAction = 'targeting-action';
    case FleetOffensiveBuff = 'fleet-offensive-buff';
    case FleetDefensiveBuff = 'fleet-defensive-buff';
    case ConditionalHybridBuff = 'conditional-hybrid-buff';
    case OffensiveRecovery = 'offensive-recovery';
}
