<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing an admin did in the admin panel. Rows are only ever added. */
class AdminAction extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
