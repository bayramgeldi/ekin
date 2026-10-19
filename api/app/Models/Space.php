<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Space extends Model
{
    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return ['polygon' => 'array', 'indoors' => 'boolean', 'drainage' => 'boolean', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function plants()
    {
        return $this->hasMany(Plant::class);
    }
}
