<?php

namespace App\Http\Controllers;

use App\Models\Plant;
use App\Models\PlantProfile;
use App\Services\PlantProfiles;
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

    /** Rules for the optional AI-estimated care profile of a plant outside the catalogue (`species` is then its closest catalogue match). */
    private function profileRules(): array
    {
        return ['profile' => 'sometimes|nullable|array', 'profile.label' => 'required_with:profile|string|max:80',
            'profile.scientific_name' => 'nullable|string|max:100', 'profile.watering_days' => 'required_with:profile|integer|between:1,30',
            'profile.light' => ['required_with:profile', Rule::in(PlantProfiles::LIGHT)], 'profile.tip' => 'required_with:profile|string|max:240',
            'profile.confidence' => ['nullable', Rule::in(PlantProfiles::CONFIDENCE)]];
    }

    private function makeProfile(Request $r, array $profile, string $species): PlantProfile
    {
        $record = (new PlantProfile)->forceFill(['user_id' => $r->user()->id, 'template' => $species, 'source' => 'ai'] + array_intersect_key($profile, array_flip(['label', 'scientific_name', 'watering_days', 'light', 'tip', 'confidence'])));
        $record->save();

        return $record;
    }

    public function store(Request $r, CarePlanner $planner)
    {
        $v = $r->validate(['space_id' => 'required|integer', 'name' => 'required|string|max:100',
            'species' => ['required', Rule::in(array_keys(config('garden.species')))],
            'planted_at' => 'required|date_format:Y-m-d', 'notes' => 'nullable|string|max:2000', 'age_at_planting' => 'nullable|integer|between:0,80'] + $this->profileRules());
        $space = Space::accessibleBy($r->user())->findOrFail($v['space_id']);
        $this->assertNotFuture($v['planted_at'], $space);
        unset($v['space_id']);
        // A new plant of the same kind in the same space starts with what the last archived one taught about its watering.
        $learned = (int) Plant::whereNotNull('archived_at')->where('space_id', $space->id)->where('species', $v['species'])->orderByDesc('archived_at')->value('interval_adjust');
        $profile = $v['profile'] ?? null;
        unset($v['profile']);
        $plant = DB::transaction(function () use ($r, $space, $v, $planner, $learned, $profile) {
            $plant = $space->plants()->create($v + ['interval_adjust' => max(-3, min(7, $learned)), 'profile_id' => $profile ? $this->makeProfile($r, $profile, $v['species'])->id : null]);
            $planner->schedule($plant);

            return $plant;
        });

        return response()->json($plant->load('tasks', 'profile'), 201);
    }

    /**
     * Correct the AI's estimate for a plant outside the catalogue (its name, how often to check the soil, light, the tip). The care
     * schedule is rebuilt from the corrected values. Plants from the catalogue have hand-written rules and nothing to correct.
     */
    public function updateProfile(Request $r, $id, CarePlanner $planner)
    {
        $plant = $this->owned($r, $id);
        abort_if($plant->archived_at, 422, 'Restore this plant to the garden before editing it.');
        $profile = $plant->profile;
        abort_if($profile === null, 422, 'This plant uses the built-in care rules, so there is no estimate to correct.');
        $v = $r->validate(['label' => 'sometimes|required|string|max:80', 'scientific_name' => 'sometimes|nullable|string|max:100',
            'watering_days' => 'sometimes|required|integer|between:1,30', 'light' => ['sometimes', 'required', Rule::in(PlantProfiles::LIGHT)],
            'tip' => 'sometimes|required|string|max:240']);
        DB::transaction(function () use ($plant, $profile, $v, $planner) {
            // A person's own correction is no longer "the AI's guess": its confidence label goes.
            $profile->fill($v + ['confidence' => null])->save();
            $plant->load('space.user');
            $planner->reschedule($plant);
        });

        return $plant->fresh('tasks', 'profile');
    }

    public function update(Request $r, $id, CarePlanner $planner)
    {
        $plant = $this->owned($r, $id);
        abort_if($plant->archived_at, 422, 'Restore this plant to the garden before editing it.');
        $v = $r->validate(['space_id' => 'sometimes|integer', 'name' => 'sometimes|required|string|max:100',
            'species' => ['sometimes', Rule::in(array_keys(config('garden.species')))],
            'planted_at' => 'sometimes|date_format:Y-m-d', 'notes' => 'sometimes|nullable|string|max:2000', 'age_at_planting' => 'sometimes|nullable|integer|between:0,80'] + $this->profileRules());
        $profile = $v['profile'] ?? null;
        unset($v['profile']);
        $space = isset($v['space_id']) ? Space::accessibleBy($r->user())->findOrFail($v['space_id']) : $plant->space;
        $this->assertNotFuture($v['planted_at'] ?? substr((string) $plant->planted_at, 0, 10), $space);
        unset($v['space_id']);
        DB::transaction(function () use ($r, $plant, $space, $v, $planner, $profile) {
            $plant->space_id = $space->id;
            $plant->fill($v);
            if ($profile) {
                $plant->profile_id = $this->makeProfile($r, $profile, $plant->species)->id;
            } elseif ($plant->isDirty('species')) {
                // A different species no longer matches the old AI-estimated details.
                $plant->profile_id = null;
            }
            $plant->save();
            // A different species or growing space changes how it should be cared for.
            if ($plant->wasChanged(['species', 'space_id', 'age_at_planting', 'planted_at', 'profile_id'])) {
                $plant->load('space.user');
                $planner->reschedule($plant);
            }
        });

        return $plant->fresh('tasks', 'profile');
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
