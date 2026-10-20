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
            'planted_at' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:2000']);
        $space = Space::accessibleBy($r->user())->findOrFail($v['space_id']);
        $this->assertNotFuture($v['planted_at'], $space);
        unset($v['space_id']);
        $plant = DB::transaction(function () use ($space, $v, $planner) {
            $plant = $space->plants()->create($v);
            $planner->schedule($plant);

            return $plant;
        });

        return response()->json($plant->load('tasks'), 201);
    }

    public function update(Request $r, $id, CarePlanner $planner)
    {
        $plant = $this->owned($r, $id);
        $v = $r->validate(['space_id' => 'sometimes|integer', 'name' => 'sometimes|required|string|max:100',
            'species' => ['sometimes', Rule::in(array_keys(config('garden.species')))],
            'planted_at' => 'sometimes|date_format:Y-m-d', 'notes' => 'sometimes|nullable|string|max:2000']);
        $space = isset($v['space_id']) ? Space::accessibleBy($r->user())->findOrFail($v['space_id']) : $plant->space;
        $this->assertNotFuture($v['planted_at'] ?? substr((string) $plant->planted_at, 0, 10), $space);
        unset($v['space_id']);
        DB::transaction(function () use ($plant, $space, $v, $planner) {
            $plant->space_id = $space->id;
            $plant->fill($v)->save();
            // A different species or growing space changes how it should be cared for.
            if ($plant->wasChanged(['species', 'space_id'])) {
                $plant->load('space.user');
                $planner->reschedule($plant);
            }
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
