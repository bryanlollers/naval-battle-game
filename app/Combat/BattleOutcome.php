<?php

namespace App\Combat;

/** How a battle ended. Every outcome but Victory is a player loss. */
enum BattleOutcome: string
{
    case Victory = 'victory';
    case Defeat = 'defeat';
    case Escaped = 'escaped';
    /** No victor at the end of the final round. */
    case RoundLimit = 'round-limit';

    public function isVictory(): bool
    {
        return $this === self::Victory;
    }
}
