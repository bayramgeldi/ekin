<?php

namespace App\Services;

use App\Models\CareTask;
use App\Models\EventAction;
use App\Models\JournalEntry;
use App\Models\Plant;
use App\Models\Space;
use App\Models\User;

/**
 * A short code that changes whenever anything that affects a person's upcoming events or weekly digest changes (plants, spaces,
 * soil checks, done and snoozed events, journal entries) and when the date changes. Used as part of a cache key, so a cached answer
 * is reused only while nothing it was built from has changed.
 */
class GardenFingerprint
{
    public static function for(User $user): string
    {
        $plants = Plant::accessibleBy($user)->active();
        $ids = (clone $plants)->pluck('id');

        return md5(json_encode([
            $ids->count(), (clone $plants)->max('updated_at'),
            Space::accessibleBy($user)->max('updated_at'),
            CareTask::whereIn('plant_id', $ids)->max('updated_at'), CareTask::whereIn('plant_id', $ids)->count(),
            EventAction::whereIn('plant_id', $ids)->max('updated_at'), EventAction::whereIn('plant_id', $ids)->count(),
            JournalEntry::whereIn('plant_id', $ids)->max('updated_at'), JournalEntry::whereIn('plant_id', $ids)->count(),
            now()->toDateString(),
        ]));
    }
}
