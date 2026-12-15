<?php

namespace App\Enums;

/** A ship's place in a fixed boss fleet. */
enum BossRole: string
{
    /** The boss itself: carries the stat multipliers and the boss skills. */
    case Flagship = 'flagship';
    /** A supporting ship at normal enemy stats, without skills. */
    case Escort = 'escort';
}
