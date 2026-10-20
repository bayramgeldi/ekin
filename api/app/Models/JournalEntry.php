<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A note or harvest the user recorded about a plant. */
class JournalEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date:Y-m-d'];
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class);
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
