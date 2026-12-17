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
    /** Speed, in percent: changes initiative from the next round. */
    case Speed = 'speed';
    /** Share of the target's armor (defense) ignored by outgoing hits, in percent. */
    case ArmorIgnored = 'armor-ignored';
    /** An attack fires the weapon's full sequence again at this percent of normal damage. */
    case FollowUpVolley = 'follow-up-volley';
    /** Share of a random-target weapon's hits sent to one enemy the attacker selects, in percent. */
    case FocusedFire = 'focused-fire';
    /** Share of the hull damage the ship's hits actually deal that it restores to itself, in percent. */
    case LifeSteal = 'life-steal';
}
