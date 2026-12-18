<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['design_id', 'enhancement', 'stashed'])]
class OwnedWeapon extends Model
{
    public const INVENTORY_CAPACITY = 100;

    public const STASH_CAPACITY = 100;

    /** The ship carrying this weapon, if any. */
    public function ship(): HasOne
    {
        return $this->hasOne(OwnedShip::class);
    }

    protected function casts(): array
    {
        return [
            'enhancement' => 'integer',
            'stashed' => 'boolean',
        ];
    }
}
