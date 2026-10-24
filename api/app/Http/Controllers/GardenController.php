<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Models\Space;
use App\Services\LifecycleService;
use App\Services\PlantIcons;
use Illuminate\Http\Request;

class GardenController extends Controller
{
    /** Species with their labels and, where we have guidance, companion-planting hints (crop ids). */
    public function catalogue()
    {
        $companions = config('companions');

        return collect(config('garden.species'))->map(fn ($species, $id) => $species + ['type' => 'annual', 'companions' => $companions[$id] ?? ['good' => [], 'avoid' => []]])->all();
    }

    /** Every shared plant icon (sanitised SVG), keyed by catalogue species or AI-estimated plant name. The app caches them. */
    public function icons(PlantIcons $icons)
    {
        return response()->json(['icons' => $icons->all()])->header('Cache-Control', 'private, max-age=300');
    }

    /**
     * Draw the icon for a catalogue plant the first time anyone needs it (no sign-in needed, so onboarding can show it; only the
     * 35 catalogue plants can ever be asked for, so this is bounded). 200 with the SVG, 202 while it is being drawn, 503 if it could not be.
     */
    public function drawIcon(Request $r, PlantIcons $icons)
    {
        $v = $r->validate(['key' => 'required|string|max:70']);
        $what = $icons->resolve($v['key']);
        abort_if($what === null || str_starts_with($v['key'], 'custom:'), 404);

        return $this->iconResponse($v['key'], $icons->drawWhenNeeded($v['key'], $what[0], $what[1]));
    }

    /** The same for one of the signed-in person's own AI-estimated plants. */
    public function drawCustomIcon(Request $r, PlantIcons $icons)
    {
        $v = $r->validate(['key' => 'required|string|max:70']);
        $what = $icons->resolve($v['key'], $r->user());
        abort_if($what === null, 404);

        return $this->iconResponse($v['key'], $icons->drawWhenNeeded($v['key'], $what[0], $what[1]));
    }

    /**
     * Draw one of the person's own AI-estimated plant icons again. Limited to a few a day, and only for their own plant names:
     * the shared catalogue icons cannot be replaced from the app (an operator can with `php artisan plants:redraw`).
     */
    public function redrawCustomIcon(Request $r, PlantIcons $icons)
    {
        $v = $r->validate(['key' => 'required|string|max:70']);
        $what = str_starts_with($v['key'], 'custom:') ? $icons->resolve($v['key'], $r->user()) : null;
        abort_if($what === null, 404);

        return $this->iconResponse($v['key'], $icons->redraw($v['key'], $what[0], $what[1]));
    }

    private function iconResponse(string $key, ?string $svg)
    {
        return match (true) {
            $svg === null => response()->json(['message' => 'The icon could not be drawn right now.'], 503),
            $svg === 'pending' => response()->json(['pending' => true], 202),
            default => response()->json(['key' => $key, 'svg' => $svg]),
        };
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
