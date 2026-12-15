<?php

namespace App\Enums;

enum SeaDanger: string
{
    case Low = 'low';
    case Moderate = 'moderate';
    case High = 'high';
    case VeryHigh = 'very-high';
    case Extreme = 'extreme';
}
