<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A note, harvest, milestone (a stage the user saw) or measurement the user recorded about a plant. */
class JournalEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['entry_date' => 'date:Y-m-d', 'value' => 'float'];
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
