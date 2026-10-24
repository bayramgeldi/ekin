<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EventsCacheTest extends TestCase
{
    use RefreshDatabase;

    private function setUpPlant(): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => 'cache@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 10])->json('id');
        $plant = $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Basil', 'species' => 'basil', 'planted_at' => now()->subDays(30)->toDateString()])->json('id');

        return [$token, $plant];
    }

    public function test_the_events_list_is_kept_briefly_but_any_change_gives_a_fresh_answer(): void
    {
        [$token, $plant] = $this->setUpPlant();
        $first = $this->withToken($token)->getJson('/api/events')->assertOk()->json('events');
        $this->assertNotEmpty($first);
        // A change made behind the application's back (no updated_at) is not seen: the answer comes from the cache.
        DB::table('plants')->where('id', $plant)->update(['name' => 'Renamed in the database']);
        $this->assertSame($first, $this->withToken($token)->getJson('/api/events')->json('events'));
        // Anything done through the app changes the fingerprint, so the answer is rebuilt straight away.
        $this->travel(2)->seconds();
        $this->withToken($token)->patchJson("/api/plants/$plant", ['notes' => 'moved'])->assertOk();
        $this->assertSame('Renamed in the database', $this->withToken($token)->getJson('/api/events')->json('events.0.plant_name'));
    }

    public function test_marking_an_event_done_or_snoozed_shows_up_immediately(): void
    {
        [$token, $plant] = $this->setUpPlant();
        $find = fn () => collect($this->withToken($token)->getJson('/api/events')->json('events'))->firstWhere('title', 'Pinch or trim growing tips');
        $pinch = $find();
        $this->assertNotNull($pinch);
        $this->withToken($token)->postJson("/api/plants/$plant/events/{$pinch['id']}/snooze", ['date' => $pinch['key_date'], 'days' => 3])->assertNoContent();
        $this->assertSame(now()->addDays(3)->toDateString(), $find()['date']);
    }

    public function test_the_digest_is_kept_briefly_and_refreshed_by_any_change(): void
    {
        [$token, $plant] = $this->setUpPlant();
        $first = $this->withToken($token)->getJson('/api/digest')->assertOk()->json();
        DB::table('plants')->where('id', $plant)->update(['name' => 'Hidden rename']);
        $this->assertSame($first, $this->withToken($token)->getJson('/api/digest')->json());
        $this->travel(2)->seconds();
        $this->withToken($token)->patchJson("/api/plants/$plant", ['notes' => 'moved'])->assertOk();
        $this->assertStringContainsString('Hidden rename', json_encode($this->withToken($token)->getJson('/api/digest')->json()));
    }

    public function test_each_person_has_their_own_cached_list(): void
    {
        [$token] = $this->setUpPlant();
        $this->withToken($token)->getJson('/api/events')->assertOk();
        $this->flushHeaders();
        $other = $this->postJson('/api/register', ['name' => 'O', 'email' => 'cache-other@example.com', 'password' => 'a-long-password'])->json('token');
        $this->assertSame([], $this->withToken($other)->getJson('/api/events')->assertOk()->json('events'));
    }
}
