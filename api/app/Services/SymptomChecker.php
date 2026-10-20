<?php

namespace App\Services;

use App\Models\Plant;
use Carbon\CarbonImmutable;

/**
 * Ranks likely causes of a plant problem from structured answers. Purely rule based and explainable: every cause lists the
 * clues that raised it. A screening aid, never a diagnosis.
 */
class SymptomChecker
{
    private const MIN_SCORE = 3;
    private const MAX_CAUSES = 3;

    public const DISCLAIMER = 'These are possible causes based on your answers, not a diagnosis. Start with the simple checks and change one thing at a time.';

    /** Validation rules built from the answer options so the API and the app can never disagree. */
    public function rules(): array
    {
        $options = config('symptoms.options');
        $rules = ['symptom' => ['required', 'in:'.implode(',', array_keys($options['symptom']))]];
        foreach (['soil', 'watering', 'light', 'recent_change', 'onset', 'pests_seen'] as $field) {
            $rules[$field] = ['nullable', 'in:'.implode(',', array_keys($options[$field]))];
        }

        return $rules;
    }

    public function assess(Plant $plant, array $answers): array
    {
        $facts = $answers + $this->plantFacts($plant);
        $scored = [];
        foreach (config('symptoms.causes') as $id => $cause) {
            $score = 0;
            $because = [];
            foreach ($cause['rules'] as [$field, $values, $points, $clue]) {
                if (in_array($facts[$field] ?? null, $values, true)) {
                    $score += $points;
                    $because[] = $clue;
                }
            }
            if ($score >= self::MIN_SCORE) {
                $scored[] = ['id' => $id, 'label' => $cause['label'], 'score' => $score,
                    'likelihood' => $score >= 8 ? 'high' : ($score >= 5 ? 'medium' : 'low'),
                    'because' => array_values(array_unique($because)), 'checks' => $cause['checks'], 'actions' => $cause['actions']];
            }
        }
        usort($scored, fn ($a, $b) => [$b['score'], $a['label']] <=> [$a['score'], $b['label']]);

        return [
            'plant_id' => $plant->id,
            'symptom' => config('symptoms.options.symptom.'.$answers['symptom'].'.label'),
            'causes' => array_slice($scored, 0, self::MAX_CAUSES),
            'enough_information' => $scored !== [],
            'disclaimer' => self::DISCLAIMER,
        ];
    }

    /** Facts about the plant and its space that the clues can use, as yes/no strings like the answers. */
    private function plantFacts(Plant $plant): array
    {
        $space = $plant->space;
        $planted = CarbonImmutable::createFromFormat('!Y-m-d', substr((string) $plant->planted_at, 0, 10), $space->timezone);
        $age = $planted->diffInDays(CarbonImmutable::today($space->timezone));
        $yes = fn (bool $value) => $value ? 'yes' : 'no';

        return [
            'drainage_missing' => $yes(! $space->drainage),
            'shade' => $yes($space->exposure === 'shade'),
            'small_pot' => $yes($space->kind === 'pot' && $space->volume_litres !== null && $space->volume_litres < 5),
            'indoors' => $yes((bool) $space->indoors),
            'young_plant' => $yes($age < 40),
            'mature_plant' => $yes($age > 90),
        ];
    }

    /** A plain sentence built from the ranked causes, used when the AI is unavailable. */
    public function templateSummary(array $result): string
    {
        if (! $result['enough_information']) {
            return 'Your answers do not point clearly to one cause yet. Check the soil moisture, light and recent changes, note what you see in the journal, and try again in a few days.';
        }
        $top = $result['causes'][0];
        $summary = sprintf('The most likely cause is %s (%s match).', mb_strtolower($top['label']), $top['likelihood']);
        if (isset($result['causes'][1])) {
            $summary .= ' Also possible: '.mb_strtolower($result['causes'][1]['label']).'.';
        }

        return $summary.' Start with the checks listed below.';
    }
}
