<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SpaceInvite extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function space()
    {
        return $this->belongsTo(Space::class);
    }
}
