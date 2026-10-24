<?php

namespace App\Http\Controllers;

use App\Models\EventAction;
use App\Models\Plant;
use App\Services\GardenFingerprint;
use App\Services\PlantEvents;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class EventController extends Controller
{
    /**
     * Rules-only upcoming events for every plant the user owns; the app turns these into in-app and phone reminders. Working them out
     * touches every plant, so the answer is kept for two minutes per person, keyed by a fingerprint of everything that can change it
     * (plants, spaces, checks, done and snoozed events, journal entries): any change gives a new key and so a fresh answer at once.
     */
    public function index(Request $r, PlantEvents $events)
    {
        $user = $r->user();
        $plants = Plant::accessibleBy($user)->active();
        $fingerprint = GardenFingerprint::for($user);

        return Cache::remember("events:{$user->id}:{$fingerprint}", now()->addMinutes(2), function () use ($plants, $events) {
            $all = $plants->with('space')->get()->flatMap(fn ($p) => array_map(
                fn ($e) => $e + ['plant_id' => $p->id, 'plant_name' => $p->name, 'species' => $p->species, 'space_name' => $p->space->name],
                $events->upcoming($p)['events']
            ))->sortBy(fn ($e) => $e['date'].$e['plant_id'].$e['id'])->values();

            return ['events' => $all];
        });
    }

    public function show(Request $r, $id, PlantEvents $events)
    {
        return $events->upcoming(Plant::accessibleBy($r->user())->active()->findOrFail($id));
    }

    /** Same events with advice rewritten by the local AI (validated, cached, and rate limited by the route). */
    public function advice(Request $r, $id, PlantEvents $events)
    {
        return $events->upcoming(Plant::accessibleBy($r->user())->active()->findOrFail($id), true);
    }

    public function done(Request $r, $id, string $eventId)
    {
        return $this->record($r, $id, $eventId, 'done');
    }

    public function snooze(Request $r, $id, string $eventId)
    {
        return $this->record($r, $id, $eventId, 'snoozed');
    }

    /** Soil checks are completed through /tasks/{id}/complete, so only maintenance and weather events accept actions. */
    private function record(Request $r, $id, string $eventId, string $action)
    {
        $plant = Plant::accessibleBy($r->user())->active()->with('space')->findOrFail($id);
        abort_if($eventId === 'moisture' || ! preg_match('/^[a-z0-9-]{1,64}$/', $eventId), 404);
        $v = $r->validate(['date' => 'required|date_format:Y-m-d'] + ($action === 'snoozed' ? ['days' => 'required|integer|between:1,7'] : []));
        $until = $action === 'snoozed' ? CarbonImmutable::today($plant->space->timezone)->addDays($v['days'])->toDateString() : null;
        EventAction::updateOrCreate(['plant_id' => $plant->id, 'event_key' => $eventId, 'event_date' => $v['date']], ['action' => $action, 'until' => $until]);

        return response()->noContent();
    }
}
