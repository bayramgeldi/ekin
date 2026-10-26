<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One AI call made for a person, kept for the monthly allowance and cost review. Photo calls have more units. */
class AiUsage extends Model
{
    public $timestamps = false;

    protected $table = 'ai_usage';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
