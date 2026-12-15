<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A skill the player has researched, or is researching until completes_at. Completion needs no claim. */
#[Fillable(['skill_id', 'completes_at'])]
class SkillResearch extends Model
{
    protected $table = 'skill_research';

    public function isComplete(): bool
    {
        return $this->completes_at->isPast();
    }

    protected function casts(): array
    {
        return ['completes_at' => 'datetime'];
    }
}
