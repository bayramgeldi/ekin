<?php

namespace App\Services;

/**
 * Turns what the AI says about a plant outside the catalogue into a profile we can trust: every field is checked and clamped,
 * and the plant is tied to its closest catalogue species (the template), which keeps lifecycle, seasons and events working.
 */
class PlantProfiles
{
    public const LIGHT = ['sun', 'partial', 'shade'];

    public const CONFIDENCE = ['high', 'medium', 'low'];

    /** Catalogue species as [id => label (type)] lines the AI may pick as a template or an exact match. */
    public function catalogue(): array
    {
        return collect(config('garden.species'))->map(fn ($s, $id) => ['id' => $id, 'label' => $s['label'], 'type' => $s['type'] ?? 'annual'])->values()->all();
    }

    public function templateIds(): array
    {
        return array_keys(config('garden.species'));
    }

    /** The fields every AI-described plant carries, as a JSON-schema properties map. */
    public function schemaProperties(): array
    {
        return [
            'common_name' => ['type' => 'string'],
            'scientific_name' => ['type' => 'string'],
            'template' => ['type' => 'string', 'enum' => $this->templateIds()],
            'watering_days' => ['type' => 'integer'],
            'light' => ['type' => 'string', 'enum' => self::LIGHT],
            'tip' => ['type' => 'string'],
        ];
    }

    /** Check one AI-described plant; returns the clean profile fields or null if anything is off. */
    public function clean(mixed $row): ?array
    {
        if (! is_array($row)) {
            return null;
        }
        $name = $this->text($row['common_name'] ?? null, 80);
        $tip = $this->text($row['tip'] ?? null, 240);
        $template = $row['template'] ?? null;
        $watering = $row['watering_days'] ?? null;
        if ($name === null || $tip === null || ! is_string($template) || ! in_array($template, $this->templateIds(), true)
            || ! is_int($watering) || ! in_array($row['light'] ?? null, self::LIGHT, true)) {
            return null;
        }
        $scientific = $this->text($row['scientific_name'] ?? '', 100, true);

        return ['label' => $name, 'scientific_name' => $scientific === '' ? null : $scientific, 'template' => $template,
            'watering_days' => max(1, min(30, $watering)), 'light' => $row['light'], 'tip' => $tip];
    }

    private function text(mixed $value, int $max, bool $allowEmpty = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\s+/', ' ', $value));
        if ($value === '') {
            return $allowEmpty ? '' : null;
        }
        if (mb_strlen($value) > $max || preg_match('/<\/?[a-z]|[{}]|https?:/i', $value)) {
            return null;
        }

        return $value;
    }
}
