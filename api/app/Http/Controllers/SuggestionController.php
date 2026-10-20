<?php

namespace App\Http\Controllers;

use App\Models\Space;
use App\Services\PlantSuggestions;
use App\Services\PlantingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SuggestionController extends Controller
{
    public function store(Request $r, PlantSuggestions $suggestions)
    {
        $v = $r->validate(['space_id' => 'required|integer', 'planting_date' => 'required|date_format:Y-m-d']);
        $space = Space::accessibleBy($r->user())->findOrFail($v['space_id']);
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $v['planting_date'], $space->timezone);
        $today = CarbonImmutable::today($space->timezone);
        if ($date->lt($today) || $date->gt($today->addYearNoOverflow())) {
            throw ValidationException::withMessages(['planting_date' => 'Choose a date from today through the next 12 months in this space’s timezone.']);
        }

        return $suggestions->suggest($space, $date, (bool) $r->user()->ai_explanations);
    }

    /** What could be planted in each of the next twelve months in one of the user's spaces. */
    public function calendar(Request $r, $id, PlantingCalendar $calendar)
    {
        return $calendar->forSpace(Space::accessibleBy($r->user())->findOrFail($id));
    }

    /** Anonymous onboarding preview: the space is evaluated in memory and never stored. Rules only (no AI), planting date is today. */
    public function preview(Request $r, PlantSuggestions $suggestions)
    {
        $rules = collect(SpaceController::rules($r->all()))->except(['name', 'polygon', 'polygon.*', 'polygon.*.0', 'polygon.*.1'])->all();
        $space = new Space(Validator::make($r->all(), $rules)->validate() + ['name' => 'Preview']);

        return $suggestions->suggest($space, CarbonImmutable::today($space->timezone), false);
    }
}
