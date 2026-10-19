<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A user's answer to one upcoming care event: marked done, or snoozed until a later date. */
class EventAction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['event_date' => 'date:Y-m-d', 'until' => 'date:Y-m-d'];
    }
}
