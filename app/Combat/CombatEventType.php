<?php

namespace App\Combat;

enum CombatEventType: string
{
    case BattleStarted = 'battle_started';
    case RoundStarted = 'round_started';
    case TurnStarted = 'turn_started';
    case SkillActivated = 'skill_activated';
    case AttackStarted = 'attack_started';
    case AttackHit = 'attack_hit';
    case AttackMissed = 'attack_missed';
    case CriticalHit = 'critical_hit';
    case DamageApplied = 'damage_applied';
    case HealingApplied = 'healing_applied';
    case EffectApplied = 'effect_applied';
    case EffectExpired = 'effect_expired';
    case ShipDefended = 'ship_defended';
    case ShipWaited = 'ship_waited';
    case ShipDestroyed = 'ship_destroyed';
    case TurnEnded = 'turn_ended';
    case BattleEnded = 'battle_ended';
}
