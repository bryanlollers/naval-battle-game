<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['design_id', 'enhancement'])]
class OwnedWeapon extends Model
{
    /** The ship carrying this weapon, if any. */
    public function ship(): HasOne
    {
        return $this->hasOne(OwnedShip::class);
    }

    protected function casts(): array
    {
        return [
            'enhancement' => 'integer',
        ];
    }
}
