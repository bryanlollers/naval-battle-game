<?php

namespace App\Combat;

enum Side: string
{
    case Player = 'player';
    case Enemy = 'enemy';

    public function opponent(): self
    {
        return $this === self::Player ? self::Enemy : self::Player;
    }
}
