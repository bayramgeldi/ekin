<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plant extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'space_id'];

    /** Plants in spaces the given user owns or shares; every plant lookup for a signed-in user goes through this. */
    public function scopeAccessibleBy($query, $user)
    {
        return $query->whereHas('space', fn ($q) => $q->accessibleBy($user));
    }

    public function space()
    {
        return $this->belongsTo(Space::class);
    }

    public function tasks()
    {
        return $this->hasMany(CareTask::class);
    }

    public function journal()
    {
        return $this->hasMany(JournalEntry::class);
    }
}
