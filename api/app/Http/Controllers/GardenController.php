<?php

namespace App\Http\Controllers;

use App\Models\Space;
use Illuminate\Http\Request;

class GardenController extends Controller
{
    /** Species with their labels and, where we have guidance, companion-planting hints (crop ids). */
    public function catalogue()
    {
        $companions = config('companions');

        return collect(config('garden.species'))->map(fn ($species, $id) => $species + ['companions' => $companions[$id] ?? ['good' => [], 'avoid' => []]])->all();
    }

    /**
     * Spaces the user owns or shares, with open soil checks plus the last month of completed ones (older history stays in the
     * database). Each space says whether the user is its owner or a member, and who owns it.
     */
    public function show(Request $r)
    {
        $user = $r->user();
        $spaces = Space::accessibleBy($user)->with(['user:id,name', 'plants.tasks' => fn ($q) => $q
            ->where(fn ($w) => $w->whereNull('completed_at')->orWhere('completed_at', '>=', now()->subDays(30)))
            ->orderBy('due_at')])->get()->each(function (Space $space) use ($user) {
                $space->setAttribute('role', $space->isOwnedBy($user) ? 'owner' : 'member');
                $space->setAttribute('owner_name', $space->user?->name);
                $space->unsetRelation('user');
            });

        return ['user' => $user, 'spaces' => $spaces];
    }
}
