<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['design_id', 'enhancement'])]
class ExpeditionWeapon extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['enhancement' => 'integer'];
    }
}
