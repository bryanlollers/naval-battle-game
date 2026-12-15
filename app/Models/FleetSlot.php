<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['owned_ship_id', 'position'])]
class FleetSlot extends Model
{
    public $timestamps = false;
}
