<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CareTask extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'completed_at' => 'datetime', 'notified_at' => 'datetime'];
    }

    public function plant()
    {
        return $this->belongsTo(Plant::class)->withTrashed();
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
