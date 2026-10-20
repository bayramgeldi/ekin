<?php

namespace App\Http\Controllers;

use App\Models\Space;
use App\Services\CarePlanner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class SpaceController extends Controller
{
    /** Fields a user can change on an existing space. */
    private const EDITABLE = ['name', 'kind', 'exposure', 'latitude', 'longitude', 'timezone', 'indoors', 'drainage', 'volume_litres', 'polygon'];

    /** Fields that change how care is planned; editing any of them replans open soil checks. */
    private const CARE_FIELDS = ['kind', 'exposure', 'latitude', 'longitude', 'timezone', 'indoors', 'drainage', 'volume_litres'];

    /** Validation for a complete space. Outdoor spaces and plots need coordinates; indoor pots only a timezone. */
    public static function rules(array $input): array
    {
        $needsCoordinates = ! filter_var($input['indoors'] ?? false, FILTER_VALIDATE_BOOLEAN) || ($input['kind'] ?? null) === 'plot';

        return [
            'name' => 'required|string|max:100', 'kind' => ['required', Rule::in(['pot', 'plot'])],
            'exposure' => ['required', Rule::in(['sun', 'partial', 'shade'])],
            'latitude' => [Rule::requiredIf($needsCoordinates), 'required_with:longitude', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => [Rule::requiredIf($needsCoordinates), 'required_with:latitude', 'nullable', 'numeric', 'between:-180,180'],
            'timezone' => 'required|timezone', 'indoors' => 'required|boolean', 'drainage' => 'required|boolean',
            'volume_litres' => 'nullable|numeric|min:0.1|max:10000',
            'polygon' => 'required_if:kind,plot|nullable|array|min:3|max:100',
            'polygon.*' => 'array|size:2', 'polygon.*.0' => 'required|numeric|between:-90,90', 'polygon.*.1' => 'required|numeric|between:-180,180',
        ];
    }

    public function store(Request $r)
    {
        $v = Validator::make($r->all(), self::rules($r->all()))->validate();
        $space = new Space($v);
        $space->user_id = $r->user()->id;
        $space->save();

        // Return the stored row so optional columns (such as coordinates) are present as null rather than missing.
        return response()->json($space->fresh(), 201);
    }

    public function update(Request $r, $id, CarePlanner $planner)
    {
        $space = Space::where('user_id', $r->user()->id)->findOrFail($id);
        $input = array_merge($space->only(self::EDITABLE), $r->only(self::EDITABLE));
        $v = Validator::make($input, self::rules($input))->validate();
        // Pots have no outline, and plots have no container volume.
        if ($v['kind'] === 'pot') {
            $v['polygon'] = null;
        } else {
            $v['volume_litres'] = null;
        }
        DB::transaction(function () use ($space, $v, $planner) {
            $space->fill($v)->save();
            if ($space->wasChanged(self::CARE_FIELDS)) {
                $space->load('user');
                $space->plants()->active()->get()->each(fn ($plant) => $planner->reschedule($plant));
            }
        });

        return $space->fresh();
    }

    public function restore(Request $r, $id)
    {
        $space = Space::onlyTrashed()->where('user_id', $r->user()->id)->findOrFail($id);
        $space->restore();

        return $space->fresh();
    }

    public function destroy(Request $r, $id)
    {
        Space::where('user_id', $r->user()->id)->findOrFail($id)->delete();

        return response()->noContent();
    }
}
