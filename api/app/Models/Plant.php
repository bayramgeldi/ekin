<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Plant extends Model
{
    use SoftDeletes;

    /** Why a plant was archived. */
    public const ARCHIVE_REASONS = ['finished', 'died', 'removed', 'other'];

    protected $guarded = ['id', 'space_id'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** Plants in spaces the given user owns or shares; every plant lookup for a signed-in user goes through this. */
    public function scopeAccessibleBy($query, $user)
    {
        return $query->whereHas('space', fn ($q) => $q->accessibleBy($user));
    }

    /** Plants still in the garden: not archived. Archived plants keep their history but have no care, reminders or events. */
    public function scopeActive($query)
    {
        return $query->whereNull('archived_at');
    }

    public function space()
    {
        return $this->belongsTo(Space::class);
    }

    /** AI-estimated care details, for a plant outside the built-in catalogue. */
    public function profile()
    {
        return $this->belongsTo(PlantProfile::class, 'profile_id');
    }

    public function tasks()
    {
        return $this->hasMany(CareTask::class);
    }

    public function journal()
    {
        return $this->hasMany(JournalEntry::class);
    }

    /** Stages the user reported seeing, newest first; the latest one re-anchors the lifecycle timeline. */
    public function milestones()
    {
        return $this->hasMany(JournalEntry::class)->where('kind', 'milestone')->orderByDesc('entry_date')->orderByDesc('id');
    }
}
