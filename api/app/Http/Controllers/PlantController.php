<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Models\Space;
use App\Services\CarePlanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PlantController extends Controller
{
    private function owned(Request $r, $id): Plant
    {
        return Plant::accessibleBy($r->user())->with('space.user')->findOrFail($id);
    }

    private function assertNotFuture(string $date, Space $space): void
    {
        if ($date > CarbonImmutable::today($space->timezone)->toDateString()) {
            throw ValidationException::withMessages(['planted_at' => 'Confirm an actual planting date, not a future plan.']);
        }
    }

    public function store(Request $r, CarePlanner $planner)
    {
        $v = $r->validate(['space_id' => 'required|integer', 'name' => 'required|string|max:100',
            'species' => ['required', Rule::in(array_keys(config('garden.species')))],
            'planted_at' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:2000', 'age_at_planting' => 'nullable|integer|between:0,80']);
        $space = Space::accessibleBy($r->user())->findOrFail($v['space_id']);
        $this->assertNotFuture($v['planted_at'], $space);
        unset($v['space_id']);
        // A new plant of the same kind in the same space starts with what the last archived one taught about its watering.
        $learned = (int) Plant::whereNotNull('archived_at')->where('space_id', $space->id)->where('species', $v['species'])->orderByDesc('archived_at')->value('interval_adjust');
        $plant = DB::transaction(function () use ($space, $v, $planner, $learned) {
            $plant = $space->plants()->create($v + ['interval_adjust' => max(-3, min(7, $learned))]);
            $planner->schedule($plant);

            return $plant;
        });

        return response()->json($plant->load('tasks'), 201);
    }

    public function update(Request $r, $id, CarePlanner $planner)
    {
        $plant = $this->owned($r, $id);
        abort_if($plant->archived_at, 422, 'Restore this plant to the garden before editing it.');
        $v = $r->validate(['space_id' => 'sometimes|integer', 'name' => 'sometimes|required|string|max:100',
            'species' => ['sometimes', Rule::in(array_keys(config('garden.species')))],
            'planted_at' => 'sometimes|date_format:Y-m-d', 'notes' => 'sometimes|nullable|string|max:2000', 'age_at_planting' => 'sometimes|nullable|integer|between:0,80']);
        $space = isset($v['space_id']) ? Space::accessibleBy($r->user())->findOrFail($v['space_id']) : $plant->space;
        $this->assertNotFuture($v['planted_at'] ?? substr((string) $plant->planted_at, 0, 10), $space);
        unset($v['space_id']);
        DB::transaction(function () use ($plant, $space, $v, $planner) {
            $plant->space_id = $space->id;
            $plant->fill($v)->save();
            // A different species or growing space changes how it should be cared for.
            if ($plant->wasChanged(['species', 'space_id', 'age_at_planting', 'planted_at'])) {
                $plant->load('space.user');
                $planner->reschedule($plant);
            }
        });

        return $plant->fresh('tasks');
    }

    /**
     * Move a plant out of the garden but keep its whole history for learning. It stops getting reminders, events and care
     * checks, and shows up in the archive with a report of what happened.
     */
    public function archive(Request $r, $id)
    {
        $v = $r->validate(['reason' => ['required', Rule::in(Plant::ARCHIVE_REASONS)], 'note' => 'nullable|string|max:1000']);
        $plant = $this->owned($r, $id);
        abort_if($plant->archived_at, 422, 'This plant is already archived.');
        DB::transaction(function () use ($plant, $v) {
            $plant->forceFill(['archived_at' => now(), 'archive_reason' => $v['reason'], 'archive_note' => isset($v['note']) && trim($v['note']) !== '' ? trim($v['note']) : null])->save();
            $plant->tasks()->whereNull('completed_at')->delete();
        });

        return $plant->fresh();
    }

    /** Bring an archived plant back into the garden with a fresh soil check. */
    public function unarchive(Request $r, $id, CarePlanner $planner)
    {
        $plant = $this->owned($r, $id);
        abort_unless($plant->archived_at, 422, 'This plant is not archived.');
        DB::transaction(function () use ($plant, $planner) {
            $plant->forceFill(['archived_at' => null, 'archive_reason' => null, 'archive_note' => null])->save();
            $planner->schedule($plant->load('space.user'));
        });

        return $plant->fresh('tasks');
    }

    /** Plants are soft deleted so the app can offer Undo; `ekin:prune-tokens` removes them for good after 30 days. */
    public function destroy(Request $r, $id)
    {
        $this->owned($r, $id)->delete();

        return response()->noContent();
    }

    public function restore(Request $r, $id)
    {
        $plant = Plant::onlyTrashed()->accessibleBy($r->user())->findOrFail($id);
        $plant->restore();

        return $plant->fresh('tasks');
    }
}
