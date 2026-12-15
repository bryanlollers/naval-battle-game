<?php

namespace App\Enums;

/** Who a captain skill affects, and so which targets the player selects on activation. */
enum SkillTarget: string
{
    /** The activating ship. */
    case Self = 'self';
    /** One selected surviving enemy. */
    case Enemy = 'enemy';
    /** Every surviving allied ship, the activating ship included. */
    case Allies = 'allies';
    /** Whatever the equipped weapon targets. */
    case Weapon = 'weapon';
}
