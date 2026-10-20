<?php

namespace Tests\Feature;

use App\Models\CareTask;
use App\Models\PushToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER_TOKEN = 'ExponentPushToken[ownerAAAAAAAAAAAA]';
    private const MEMBER_TOKEN = 'ExponentPushToken[memberBBBBBBBBBBB]';

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeExpo();
    }

    /** Accept every message Expo is given. */
    private function fakeExpo(?array $ticket = null): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => fn (Request $request) => Http::response(['data' => array_map(fn () => $ticket ?? ['status' => 'ok', 'id' => 'ticket'], $request->data())])]);
    }

    private function account(string $name, string $email): string
    {
        return $this->postJson('/api/register', ['name' => $name, 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    /** @return array{0: string, 1: int, 2: int} owner token, space id, plant id (a 30 day old basil whose harvest day is today) */
    private function garden(): array
    {
        $owner = $this->account('Olivia', 'olivia@example.com');
        $this->withToken($owner)->patchJson('/api/me', ['reminder_hour' => 0])->assertOk();
        $space = $this->withToken($owner)->postJson('/api/spaces', ['name' => 'Balcony', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->assertCreated()->json('id');
        $plant = $this->withToken($owner)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(30)->toDateString()])->assertCreated()->json('id');

        return [$owner, $space, $plant];
    }

    private function register(string $token, string $device): void
    {
        $this->withToken($token)->postJson('/api/push-tokens', ['token' => $device, 'platform' => 'ios'])->assertNoContent();
    }

    /** @return list<array> every message sent to Expo so far */
    private function pushed(): array
    {
        return collect(Http::recorded())->filter(fn ($pair) => str_contains($pair[0]->url(), 'exp.host'))->flatMap(fn ($pair) => $pair[0]->data())->values()->all();
    }

    public function test_devices_register_move_to_the_latest_user_and_unregister(): void
    {
        $first = $this->account('One', 'one@example.com');
        $second = $this->account('Two', 'two@example.com');
        $this->withToken($first)->postJson('/api/push-tokens', ['token' => 'not a token'])->assertUnprocessable();
        $this->withToken($first)->postJson('/api/push-tokens', ['token' => self::OWNER_TOKEN, 'platform' => 'plan9'])->assertUnprocessable();
        $this->register($first, self::OWNER_TOKEN);
        $this->register($first, self::OWNER_TOKEN);
        $this->assertSame(1, PushToken::count());
        $this->register($second, self::OWNER_TOKEN);
        $this->assertSame(User::where('email', 'two@example.com')->value('id'), PushToken::firstOrFail()->user_id, 'a shared phone notifies whoever signed in last');
        $this->withToken($first)->deleteJson('/api/push-tokens', ['token' => self::OWNER_TOKEN])->assertNoContent();
        $this->assertSame(1, PushToken::count(), 'one user cannot remove another user’s device');
        $this->withToken($second)->deleteJson('/api/push-tokens', ['token' => self::OWNER_TOKEN])->assertNoContent();
        $this->assertSame(0, PushToken::count());
        $this->flushHeaders();
        $this->postJson('/api/push-tokens', ['token' => self::OWNER_TOKEN])->assertUnauthorized();
    }

    public function test_a_due_check_is_pushed_once_to_everyone_sharing_the_space(): void
    {
        [$owner, $space, $plant] = $this->garden();
        $member = $this->account('Mehmet', 'mehmet@example.com');
        $code = $this->withToken($owner)->postJson('/api/spaces/'.$space.'/invites')->json('code');
        $this->withToken($member)->postJson('/api/invites/redeem', ['code' => $code])->assertOk();
        $this->register($owner, self::OWNER_TOKEN);
        $this->register($member, self::MEMBER_TOKEN);
        $task = CareTask::where('plant_id', $plant)->whereNull('completed_at')->firstOrFail();
        $task->update(['due_at' => now()->subHour()]);

        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $messages = collect($this->pushed())->where('categoryId', 'care-task');
        $this->assertEqualsCanonicalizing([self::OWNER_TOKEN, self::MEMBER_TOKEN], $messages->pluck('to')->all());
        $first = $messages->first();
        $this->assertSame('Time to check Basil', $first['title']);
        $this->assertSame($task->id, $first['data']['task_id']);
        $this->assertSame('task', $first['data']['kind']);
        $this->assertSame('default', $first['sound']);
        $this->assertNotNull($task->fresh()->notified_at);

        $before = count($this->pushed());
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($before, count($this->pushed()), 'a check is announced once');
    }

    public function test_checks_wait_for_a_device_and_stale_checks_are_not_announced(): void
    {
        [$owner, , $plant] = $this->garden();
        $task = CareTask::where('plant_id', $plant)->whereNull('completed_at')->firstOrFail();
        $task->update(['due_at' => now()->subHour()]);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame([], $this->pushed());
        $this->assertNull($task->fresh()->notified_at, 'with no device yet, the check stays pending');
        $this->register($owner, self::OWNER_TOKEN);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(1, collect($this->pushed())->where('categoryId', 'care-task'));

        $stale = CareTask::create(['plant_id' => $plant, 'kind' => 'moisture_check', 'instruction' => 'Old', 'due_at' => now()->subHours(13)]);
        $before = count($this->pushed());
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($before, count($this->pushed()));
        $this->assertNull($stale->fresh()->notified_at);
    }

    public function test_todays_events_are_pushed_at_the_reminder_hour_once(): void
    {
        [$owner, , $plant] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $events = collect($this->pushed())->where('categoryId', 'care-event');
        $this->assertNotEmpty($events, 'a 30 day old basil has harvest due today');
        $harvest = $events->firstWhere('title', 'Basil: Harvest leaves');
        $this->assertNotNull($harvest);
        $this->assertSame(['kind', 'plant_id', 'event_id', 'key_date'], array_keys($harvest['data']));
        $this->assertSame($plant, $harvest['data']['plant_id']);
        $this->assertSame(now()->toDateString(), $harvest['data']['key_date']);
        $this->assertDatabaseHas('event_notifications', ['plant_id' => $plant, 'event_key' => $harvest['data']['event_id']]);

        $before = count($this->pushed());
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($before, count($this->pushed()), 'each event is announced once per day');

        // Before the person's reminder hour nothing is sent.
        $this->withToken($owner)->patchJson('/api/me', ['reminder_hour' => 23])->assertOk();
        \App\Models\EventNotification::query()->delete();
        $this->travelTo(CarbonImmutable::now('UTC')->setTime(8, 0));
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame($before, count($this->pushed()), 'at 8am the 11pm reminder is not due yet');
    }

    public function test_completed_or_deleted_work_is_not_announced(): void
    {
        [$owner, , $plant] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        $task = CareTask::where('plant_id', $plant)->whereNull('completed_at')->firstOrFail();
        $task->update(['due_at' => now()->subHour()]);
        $this->withToken($owner)->postJson('/api/tasks/'.$task->id.'/complete')->assertOk();
        $this->withToken($owner)->deleteJson('/api/plants/'.$plant)->assertNoContent();
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame([], $this->pushed());
    }

    public function test_devices_that_no_longer_exist_are_forgotten(): void
    {
        [$owner, , $plant] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        $this->fakeExpo(['status' => 'error', 'message' => 'gone', 'details' => ['error' => 'DeviceNotRegistered']]);
        CareTask::where('plant_id', $plant)->whereNull('completed_at')->update(['due_at' => now()->subHour()]);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame(0, PushToken::count());
    }

    public function test_the_weekly_digest_goes_out_once_on_sunday_evening_and_can_be_turned_off(): void
    {
        [$owner, , ] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        $sunday = CarbonImmutable::parse('next sunday', 'UTC')->setTime(19, 0);
        $this->travelTo($sunday->setTime(17, 0));
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(0, collect($this->pushed())->where('title', 'Your garden this week'), 'too early on Sunday');
        $this->travelTo($sunday->subDay());
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(0, collect($this->pushed())->where('title', 'Your garden this week'), 'not a Sunday');

        $this->travelTo($sunday);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $digest = collect($this->pushed())->where('title', 'Your garden this week');
        $this->assertCount(1, $digest);
        $this->assertStringContainsString('soil check', $digest->first()['body']);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(1, collect($this->pushed())->where('title', 'Your garden this week'), 'once per Sunday');

        $this->travelTo($sunday->addWeek());
        $this->withToken($owner)->patchJson('/api/me/preferences', ['weekly_digest' => false])->assertOk();
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(1, collect($this->pushed())->where('title', 'Your garden this week'), 'opted out');
    }

    public function test_the_monthly_planting_note_is_opt_in_and_sent_once_a_month(): void
    {
        [$owner] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        $first = CarbonImmutable::parse('first day of next month', 'UTC')->setTime(10, 0);
        $this->travelTo($first);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(0, collect($this->pushed())->filter(fn ($m) => str_starts_with($m['title'], 'What to plant')), 'off by default');

        $this->withToken($owner)->patchJson('/api/me/preferences', ['planting_reminders' => true])->assertOk();
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $notes = collect($this->pushed())->filter(fn ($m) => str_starts_with($m['title'], 'What to plant'));
        $this->assertCount(1, $notes);
        $this->assertSame('What to plant in '.$first->format('F'), $notes->first()['title']);
        $this->assertStringContainsString('Balcony', $notes->first()['body']);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertCount(1, collect($this->pushed())->filter(fn ($m) => str_starts_with($m['title'], 'What to plant')), 'once per month');
    }

    public function test_expo_outages_do_not_break_the_run(): void
    {
        [$owner, , $plant] = $this->garden();
        $this->register($owner, self::OWNER_TOKEN);
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['exp.host/*' => Http::response([], 503)]);
        CareTask::where('plant_id', $plant)->whereNull('completed_at')->update(['due_at' => now()->subHour()]);
        $this->artisan('ekin:send-reminders')->assertSuccessful();
        $this->assertSame(1, PushToken::count(), 'a failed send does not delete the device');
    }
}
