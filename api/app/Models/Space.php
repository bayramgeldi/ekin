<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Space extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return ['polygon' => 'array', 'indoors' => 'boolean', 'drainage' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }

    /** The owner. Members share the space but only the owner can change its settings, invite people or delete it. */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function members()
    {
        return $this->belongsToMany(User::class, 'space_members')->withTimestamps();
    }

    public function plants()
    {
        return $this->hasMany(Plant::class);
    }

    public function scopeOwnedBy($query, $user)
    {
        return $query->where('user_id', $user->id);
    }

    /** Spaces the user owns or has been invited into. */
    public function scopeAccessibleBy($query, $user)
    {
        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereExists(fn ($m) => $m->selectRaw('1')->from('space_members')->whereColumn('space_members.space_id', 'spaces.id')->where('space_members.user_id', $user->id)));
    }

    public function isOwnedBy($user): bool
    {
        return (int) $this->user_id === (int) $user->id;
    }
}
