<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A skill the player has researched, or is researching until completes_on_day. Completion needs no claim. */
#[Fillable(['skill_id', 'completes_on_day'])]
class SkillResearch extends Model
{
    protected $table = 'skill_research';

    public function isComplete(int $currentDay): bool
    {
        return $currentDay >= $this->completes_on_day;
    }

    protected function casts(): array
    {
        return ['completes_on_day' => 'integer'];
    }
}
