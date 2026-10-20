<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Models\Space;
use App\Services\LifecycleService;
use Illuminate\Http\Request;

class GardenController extends Controller
{
    /** Species with their labels and, where we have guidance, companion-planting hints (crop ids). */
    public function catalogue()
    {
        $companions = config('companions');

        return collect(config('garden.species'))->map(fn ($species, $id) => $species + ['type' => 'annual', 'companions' => $companions[$id] ?? ['good' => [], 'avoid' => []]])->all();
    }

    /**
     * Spaces the user owns or shares, with their active plants (archived plants live in the archive), open soil checks plus the
     * last month of completed ones (older history stays in the database), and each plant's current growth stage. Each space says
     * whether the user is its owner or a member, and who owns it.
     */
    public function show(Request $r, LifecycleService $lifecycle)
    {
        $user = $r->user();
        $spaces = Space::accessibleBy($user)->with([
            'user:id,name',
            'plants' => fn ($q) => $q->active(),
            'plants.profile',
            'plants.milestones',
            'plants.tasks' => fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('completed_at')->orWhere('completed_at', '>=', now()->subDays(30)))
                ->orderBy('due_at'),
        ])->get()->each(function (Space $space) use ($user, $lifecycle) {
            $space->setAttribute('role', $space->isOwnedBy($user) ? 'owner' : 'member');
            $space->setAttribute('owner_name', $space->user?->name);
            $space->unsetRelation('user');
            foreach ($space->plants as $plant) {
                $plant->setRelation('space', $space);
                $plant->setAttribute('stage', $lifecycle->summary($plant));
                $plant->unsetRelation('space');
                $plant->unsetRelation('milestones');
            }
        });

        return ['user' => $user, 'spaces' => $spaces, 'archived_count' => Plant::accessibleBy($user)->whereNotNull('archived_at')->count()];
    }
}
