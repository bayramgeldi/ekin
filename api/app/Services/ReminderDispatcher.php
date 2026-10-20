<?php

namespace App\Services;

use App\Models\CareTask;
use App\Models\EventNotification;
use App\Models\Plant;
use App\Models\PushToken;
use App\Models\Space;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Sends the server-side push notifications: soil checks that have fallen due, maintenance and weather events on their day (at
 * each person's reminder hour), a weekly digest on Sunday evening, and a "what to plant" note on the first of the month.
 * Designed to run every few minutes; every kind remembers what it already sent so repeated runs never double-notify.
 */
class ReminderDispatcher
{
    /** A due check is only pushed within this many hours of its due time, so a long outage does not flood phones afterwards. */
    private const TASK_WINDOW_HOURS = 12;
    private const DIGEST_HOUR = 18;

    public function __construct(private ExpoPush $push, private PlantEvents $events, private DigestService $digest, private PlantingCalendar $calendar) {}

    /** @return array{tasks: int, events: int, digests: int, planting: int} messages accepted per kind */
    public function run(): array
    {
        return [
            'tasks' => $this->dueTasks(),
            'events' => $this->todaysEvents(),
            'digests' => $this->weeklyDigests(),
            'planting' => $this->monthlyPlanting(),
        ];
    }

    private function dueTasks(): int
    {
        $now = CarbonImmutable::now();
        $messages = [];
        $handled = [];
        $tasks = CareTask::whereNull('completed_at')->whereNull('notified_at')->where('due_at', '<=', $now)->where('due_at', '>=', $now->subHours(self::TASK_WINDOW_HOURS))
            ->with('plant.space.members')->get();
        foreach ($tasks as $task) {
            $plant = $task->plant;
            $space = $plant?->space;
            if (! $plant || $plant->trashed() || $plant->archived_at || ! $space) {
                continue;
            }
            $tokens = PushToken::whereIn('user_id', $space->members->pluck('id')->push($space->user_id))->pluck('token');
            if ($tokens->isEmpty()) {
                continue; // nobody to tell yet: leave it unmarked so a device that registers soon still hears about it
            }
            foreach ($tokens as $token) {
                $messages[] = ['to' => $token, 'title' => 'Time to check '.$plant->name, 'body' => $task->instruction, 'categoryId' => 'care-task',
                    'data' => ['kind' => 'task', 'task_id' => $task->id, 'plant_id' => $plant->id]];
            }
            $handled[] = $task->id;
        }
        CareTask::whereIn('id', $handled)->update(['notified_at' => $now]);

        return $this->push->send($messages);
    }

    private function todaysEvents(): int
    {
        $now = CarbonImmutable::now();
        $messages = [];
        foreach (User::whereHas('pushTokens')->with('pushTokens')->get() as $user) {
            foreach (Plant::accessibleBy($user)->active()->with('space')->get() as $plant) {
                $local = $now->setTimezone($plant->space->timezone);
                if ($local->hour < $user->reminder_hour) {
                    continue;
                }
                foreach ($this->events->upcoming($plant)['events'] as $event) {
                    // A yearly task stays on the list all month with a moving date; it is pushed once, on its first day.
                    $day = ! empty($event['monthly']) ? $event['key_date'] : $event['date'];
                    if ($event['type'] === 'watering' || $day !== $local->toDateString()) {
                        continue;
                    }
                    $key = ['user_id' => $user->id, 'plant_id' => $plant->id, 'event_key' => $event['id'], 'event_date' => $day];
                    if (EventNotification::where($key)->exists()) {
                        continue;
                    }
                    EventNotification::create($key + ['sent_at' => $now]);
                    foreach ($user->pushTokens as $token) {
                        $messages[] = ['to' => $token->token, 'title' => $plant->name.': '.$event['title'], 'body' => $event['advice'], 'categoryId' => 'care-event',
                            'data' => ['kind' => 'event', 'plant_id' => $plant->id, 'event_id' => $event['id'], 'key_date' => $event['key_date']]];
                    }
                }
            }
        }

        return $this->push->send($messages);
    }

    private function weeklyDigests(): int
    {
        $now = CarbonImmutable::now();
        $messages = [];
        foreach (User::where('weekly_digest', true)->whereHas('pushTokens')->with('pushTokens')->get() as $user) {
            $local = $now->setTimezone($this->timezoneFor($user));
            $alreadySent = $user->digest_sent_at && $user->digest_sent_at->gte($local->startOfDay());
            if ($local->dayOfWeek !== CarbonImmutable::SUNDAY || $local->hour < self::DIGEST_HOUR || $alreadySent) {
                continue;
            }
            $digest = $this->digest->build($user);
            $user->forceFill(['digest_sent_at' => $now])->save();
            if ($digest['plants'] === 0) {
                continue;
            }
            foreach ($user->pushTokens as $token) {
                $messages[] = ['to' => $token->token, 'title' => 'Your garden this week', 'body' => $digest['summary'], 'data' => ['kind' => 'digest']];
            }
        }

        return $this->push->send($messages);
    }

    private function monthlyPlanting(): int
    {
        $now = CarbonImmutable::now();
        $messages = [];
        foreach (User::where('planting_reminders', true)->whereHas('pushTokens')->with('pushTokens')->get() as $user) {
            $space = Space::accessibleBy($user)->orderBy('id')->first();
            $local = $now->setTimezone($space?->timezone ?? 'UTC');
            $month = $local->format('Y-m');
            if (! $space || $local->day !== 1 || $local->hour < $user->reminder_hour || $user->planting_sent_month === $month) {
                continue;
            }
            $user->forceFill(['planting_sent_month' => $month])->save();
            $crops = $this->calendar->forSpace($space)['months'][0]['crops'] ?? [];
            if ($crops === []) {
                continue;
            }
            $names = implode(', ', array_slice(array_column($crops, 'label'), 0, 4));
            foreach ($user->pushTokens as $token) {
                $messages[] = ['to' => $token->token, 'title' => 'What to plant in '.$local->format('F'),
                    'body' => count($crops).' crops suit '.$space->name.' this month, including '.$names.'.', 'data' => ['kind' => 'planting', 'space_id' => $space->id]];
            }
        }

        return $this->push->send($messages);
    }

    private function timezoneFor(User $user): string
    {
        return Space::accessibleBy($user)->orderBy('id')->value('timezone') ?? 'UTC';
    }
}
