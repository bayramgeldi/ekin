<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plant extends Model
{
    protected $guarded = ['id', 'space_id'];

    /** Plants in spaces owned by the given user; every plant lookup for a signed-in user goes through this. */
    public function scopeOwnedBy($query, $user)
    {
        return $query->whereHas('space', fn ($q) => $q->where('user_id', $user->id));
    }

    public function space()
    {
        return $this->belongsTo(Space::class);
    }

    public function tasks()
    {
        return $this->hasMany(CareTask::class);
    }
}
