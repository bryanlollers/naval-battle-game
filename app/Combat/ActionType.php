<?php

namespace App\Combat;

enum ActionType: string
{
    case Attack = 'attack';
    case Defend = 'defend';
    case Wait = 'wait';
    case Skill = 'skill';
    case Surrender = 'surrender';
}
