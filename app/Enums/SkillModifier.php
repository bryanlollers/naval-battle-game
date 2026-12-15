<?php

namespace App\Enums;

/** Combat values a temporary skill effect changes on the affected ship. */
enum SkillModifier: string
{
    /** Outgoing weapon damage, in percent. */
    case DamageDealt = 'damage-dealt';
    /** Incoming damage, in percent. */
    case DamageTaken = 'damage-taken';
    /** Accuracy, in percentage points. */
    case Accuracy = 'accuracy';
    /** Evasion, in percentage points. */
    case Evasion = 'evasion';
    /** Share of the target's armor (defense) ignored by outgoing hits, in percent. */
    case ArmorIgnored = 'armor-ignored';
}
