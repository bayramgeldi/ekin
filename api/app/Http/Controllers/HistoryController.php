<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Services\LifecycleService;
use App\Services\PlantHistory;
use Illuminate\Http\Request;

/** Growth stage of each plant, and the archive: finished plants with their lessons, kept for learning. */
class HistoryController extends Controller
{
    /** Where the plant is in its life, with the stages ahead and the expected harvest window. */
    public function lifecycle(Request $r, $id, LifecycleService $lifecycle)
    {
        $plant = Plant::accessibleBy($r->user())->with(['space', 'milestones'])->findOrFail($id);
        $asOf = $plant->archived_at ? \Carbon\CarbonImmutable::instance($plant->archived_at)->setTimezone($plant->space->timezone)->startOfDay() : null;

        return $lifecycle->describe($plant, $asOf) + ['stage_options' => array_map(fn ($s) => ['key' => $s['key'], 'label' => $s['label']], array_slice($lifecycle->timeline($plant->species), 1))];
    }

    /** Archived plants, most recently archived first, each with the facts that matter at a glance. */
    public function archive(Request $r, PlantHistory $history)
    {
        $plants = Plant::accessibleBy($r->user())->whereNotNull('archived_at')->with(['space', 'tasks', 'journal'])->orderByDesc('archived_at')->get();

        return ['plants' => $plants->map(function (Plant $plant) use ($history) {
            $stats = $history->stats($plant);

            return [
                'id' => $plant->id, 'name' => $plant->name, 'species' => $plant->species, 'space_id' => $plant->space_id, 'space_name' => $plant->space?->name,
                'planted_at' => $stats['planted_at'], 'archived_at' => $plant->archived_at->toIso8601String(), 'archive_reason' => $plant->archive_reason,
                'days_grown' => $stats['days_grown'], 'harvests' => $stats['harvests'], 'checks_done' => $stats['checks_done'],
            ];
        })->values()];
    }

    /** The full report for one plant: facts, lifecycle, lessons. Works for active and archived plants. */
    public function show(Request $r, $id, PlantHistory $history)
    {
        return $history->report(Plant::accessibleBy($r->user())->with(['space', 'tasks', 'journal', 'milestones'])->findOrFail($id));
    }

    /** The same report with the lessons rewritten by the AI (validated; falls back to the rule lessons). Rate limited by the route. */
    public function lessons(Request $r, $id, PlantHistory $history)
    {
        $plant = Plant::accessibleBy($r->user())->with(['space', 'tasks', 'journal', 'milestones'])->findOrFail($id);

        return $history->withAiLessons($history->report($plant), $plant);
    }

    /** What archived plants have taught across seasons, per species. */
    public function insights(Request $r, PlantHistory $history)
    {
        return $history->insights($r->user());
    }
}
