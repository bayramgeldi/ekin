<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\Plant;
use App\Services\LifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class JournalController extends Controller
{
    private const SOIL = ['dry' => 'Soil was dry', 'damp' => 'Soil was damp', 'wet' => 'Soil was still wet'];

    private function item(JournalEntry $entry, bool $deletable, ?string $by): array
    {
        return ['id' => 'j-'.$entry->id, 'type' => $entry->kind, 'date' => $entry->entry_date->toDateString(), 'body' => $entry->body, 'by' => $by,
            'deletable' => $deletable, 'milestone' => $entry->milestone, 'value' => $entry->value];
    }

    /** A plant's story, newest first: the planting day, every soil check (with the observation), milestones, measurements, notes and harvests. */
    public function index(Request $r, $id)
    {
        $plant = Plant::accessibleBy($r->user())->with(['space.user', 'tasks' => fn ($q) => $q->whereNotNull('completed_at')->with('completedBy:id,name'), 'journal.author:id,name'])->findOrFail($id);
        $tz = $plant->space->timezone;
        $isOwner = $plant->space->isOwnedBy($r->user());
        $items = [['id' => 'planted', 'type' => 'planted', 'date' => substr((string) $plant->planted_at, 0, 10), 'body' => 'Planted', 'by' => null, 'deletable' => false, 'milestone' => null, 'value' => null]];
        foreach ($plant->tasks as $task) {
            $items[] = ['id' => 'c-'.$task->id, 'type' => 'check', 'date' => $task->completed_at->setTimezone($tz)->toDateString(),
                'body' => self::SOIL[$task->observation] ?? 'Soil check completed', 'by' => $task->completedBy?->name, 'deletable' => false, 'milestone' => null, 'value' => null];
        }
        foreach ($plant->journal as $entry) {
            $items[] = $this->item($entry, $isOwner || $entry->user_id === $r->user()->id, $entry->author?->name);
        }
        if ($plant->archived_at) {
            $items[] = ['id' => 'archived', 'type' => 'archived', 'date' => $plant->archived_at->setTimezone($tz)->toDateString(), 'body' => 'Archived'.($plant->archive_reason ? ' ('.$plant->archive_reason.')' : ''),
                'by' => null, 'deletable' => false, 'milestone' => null, 'value' => null];
        }
        usort($items, fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return ['plant_id' => $plant->id, 'items' => array_slice($items, 0, 80)];
    }

    /**
     * Add a note, a harvest, a stage the user saw the plant reach (which re-anchors its lifecycle timeline) or a measurement
     * such as height in centimetres (which feeds the growth chart).
     */
    public function store(Request $r, $id, LifecycleService $lifecycle)
    {
        $plant = Plant::accessibleBy($r->user())->with('space')->findOrFail($id);
        abort_if($plant->archived_at, 422, 'This plant is archived. Restore it to add new entries.');
        $v = $r->validate([
            'kind' => 'required|in:note,harvest,milestone,measurement',
            'body' => 'nullable|string|max:1000',
            'entry_date' => 'nullable|date_format:Y-m-d',
            'milestone' => ['required_if:kind,milestone', 'nullable', Rule::in($lifecycle->reportableStages($plant->species))],
            'value' => 'required_if:kind,measurement|nullable|numeric|min:0.1|max:1000',
        ]);
        $kind = $v['kind'];
        $body = trim((string) ($v['body'] ?? ''));
        if (in_array($kind, ['note', 'harvest'], true) && $body === '') {
            throw ValidationException::withMessages(['body' => 'Write something to save.']);
        }
        if ($kind === 'milestone') {
            $label = collect($lifecycle->timeline($plant->species))->firstWhere('key', $v['milestone'])['label'];
            $body = 'Reached: '.$label.($body !== '' ? ' — '.$body : '');
        } elseif ($kind === 'measurement') {
            $body = $body !== '' ? $body : 'Height '.rtrim(rtrim(number_format((float) $v['value'], 1, '.', ''), '0'), '.').' cm';
        }
        $today = CarbonImmutable::today($plant->space->timezone)->toDateString();
        $date = $v['entry_date'] ?? $today;
        if ($date > $today) {
            throw ValidationException::withMessages(['entry_date' => 'A journal entry cannot be dated in the future.']);
        }
        $entry = JournalEntry::create([
            'plant_id' => $plant->id, 'user_id' => $r->user()->id, 'kind' => $kind, 'body' => $body, 'entry_date' => $date,
            'milestone' => $kind === 'milestone' ? $v['milestone'] : null, 'value' => $kind === 'measurement' ? (float) $v['value'] : null,
        ]);

        return response()->json($this->item($entry, true, $r->user()->name), 201);
    }

    public function destroy(Request $r, $id)
    {
        $entry = JournalEntry::with('plant.space')->whereHas('plant', fn ($p) => $p->accessibleBy($r->user()))->findOrFail($id);
        abort_unless($entry->user_id === $r->user()->id || $entry->plant->space->isOwnedBy($r->user()), 403, 'Only the author or the space owner can delete this entry.');
        $entry->delete();

        return response()->noContent();
    }
}
