<?php

namespace App\Http\Controllers;

use App\Models\JournalEntry;
use App\Models\Plant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class JournalController extends Controller
{
    private const SOIL = ['dry' => 'Soil was dry', 'damp' => 'Soil was damp', 'wet' => 'Soil was still wet'];

    /** A plant's story, newest first: the planting day, every soil check (with the observation), and the user's own notes and harvests. */
    public function index(Request $r, $id)
    {
        $plant = Plant::accessibleBy($r->user())->with(['space.user', 'tasks' => fn ($q) => $q->whereNotNull('completed_at')->with('completedBy:id,name'), 'journal.author:id,name'])->findOrFail($id);
        $tz = $plant->space->timezone;
        $isOwner = $plant->space->isOwnedBy($r->user());
        $items = [['id' => 'planted', 'type' => 'planted', 'date' => substr((string) $plant->planted_at, 0, 10), 'body' => 'Planted', 'by' => null, 'deletable' => false]];
        foreach ($plant->tasks as $task) {
            $items[] = ['id' => 'c-'.$task->id, 'type' => 'check', 'date' => $task->completed_at->setTimezone($tz)->toDateString(),
                'body' => self::SOIL[$task->observation] ?? 'Soil check completed', 'by' => $task->completedBy?->name, 'deletable' => false];
        }
        foreach ($plant->journal as $entry) {
            $items[] = ['id' => 'j-'.$entry->id, 'type' => $entry->kind, 'date' => $entry->entry_date->toDateString(), 'body' => $entry->body,
                'by' => $entry->author?->name, 'deletable' => $isOwner || $entry->user_id === $r->user()->id];
        }
        usort($items, fn ($a, $b) => [$b['date'], $b['id']] <=> [$a['date'], $a['id']]);

        return ['plant_id' => $plant->id, 'items' => array_slice($items, 0, 60)];
    }

    public function store(Request $r, $id)
    {
        $plant = Plant::accessibleBy($r->user())->with('space')->findOrFail($id);
        $v = $r->validate(['kind' => 'required|in:note,harvest', 'body' => 'required|string|max:1000', 'entry_date' => 'nullable|date_format:Y-m-d']);
        $today = CarbonImmutable::today($plant->space->timezone)->toDateString();
        $date = $v['entry_date'] ?? $today;
        if ($date > $today) {
            throw ValidationException::withMessages(['entry_date' => 'A journal entry cannot be dated in the future.']);
        }
        $entry = JournalEntry::create(['plant_id' => $plant->id, 'user_id' => $r->user()->id, 'kind' => $v['kind'], 'body' => trim($v['body']), 'entry_date' => $date]);

        return response()->json(['id' => 'j-'.$entry->id, 'type' => $entry->kind, 'date' => $entry->entry_date->toDateString(), 'body' => $entry->body, 'by' => $r->user()->name, 'deletable' => true], 201);
    }

    public function destroy(Request $r, $id)
    {
        $entry = JournalEntry::with('plant.space')->whereHas('plant', fn ($p) => $p->accessibleBy($r->user()))->findOrFail($id);
        abort_unless($entry->user_id === $r->user()->id || $entry->plant->space->isOwnedBy($r->user()), 403, 'Only the author or the space owner can delete this entry.');
        $entry->delete();

        return response()->noContent();
    }
}
