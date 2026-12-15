<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** One of the player's skill loadout presets. */
#[Fillable(['position', 'name', 'skill_ids'])]
class SkillLoadout extends Model
{
    /** Number of presets every player has. */
    public const COUNT = 3;

    /** Skills one preset holds at most. */
    public const MAX_SKILLS = 3;

    protected function casts(): array
    {
        return ['position' => 'integer', 'skill_ids' => 'array'];
    }
}
