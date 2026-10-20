<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private function account(string $email = 'cal@example.com'): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function space(string $token, array $extra): int
    {
        return $this->withToken($token)->postJson('/api/spaces', array_merge(['name' => 'Space', 'kind' => 'pot', 'exposure' => 'sun', 'drainage' => true, 'timezone' => 'Europe/Istanbul', 'volume_litres' => 40], $extra))->assertCreated()->json('id');
    }

    /** Pre-load ten years of climate history for the test location so no network request is needed. */
    private function seedClimate(): void
    {
        $today = CarbonImmutable::today('Europe/Istanbul');
        $months = [];
        foreach (range(1, 12) as $m) {
            $months[$m] = match (true) {
                in_array($m, [12, 1, 2]) => ['mean_c' => -4, 'low_p10_c' => -10, 'high_p90_c' => 2, 'frost_frequency' => 0.9, 'mean_monthly_rain_mm' => 40],
                in_array($m, [6, 7, 8]) => ['mean_c' => 22, 'low_p10_c' => 17, 'high_p90_c' => 28, 'frost_frequency' => 0, 'mean_monthly_rain_mm' => 20],
                default => ['mean_c' => 14, 'low_p10_c' => 9, 'high_p90_c' => 19, 'frost_frequency' => 0.05, 'mean_monthly_rain_mm' => 50],
            };
        }
        $last = $today->year - 1;
        Cache::put('seasonal:v1:41:29:Europe/Istanbul:'.($last - 9).':'.$last, ['status' => 'historical', 'note' => 'Historical patterns', 'months' => $months], 3600);
        $day = $today->toDateString();
        Http::fake(['api.open-meteo.com/*' => Http::response(['daily' => ['time' => [$day, $today->addDay()->toDateString(), $today->addDays(2)->toDateString()],
            'temperature_2m_max' => [20, 20, 20], 'temperature_2m_min' => [10, 10, 10], 'precipitation_sum' => [0, 0, 0]]])]);
    }

    public function test_outdoor_calendar_follows_the_seasons(): void
    {
        $this->seedClimate();
        $token = $this->account();
        $space = $this->space($token, ['indoors' => false, 'latitude' => 41, 'longitude' => 29]);
        $r = $this->withToken($token)->getJson('/api/spaces/'.$space.'/calendar')->assertOk()->assertJsonPath('climate.status', 'historical');
        $months = collect($r->json('months'));
        $this->assertCount(12, $months);
        $this->assertSame(1, $months->where('current', true)->count());
        $this->assertSame($months->first()['month'], CarbonImmutable::today('Europe/Istanbul')->month);
        $summer = $months->first(fn ($m) => $m['month'] === 7);
        $winter = $months->first(fn ($m) => $m['month'] === 1);
        $this->assertContains('tomato', array_column($summer['crops'], 'species'));
        $this->assertNotContains('tomato', array_column($winter['crops'], 'species'), 'frost-sensitive crops are not offered in a freezing month');
        $difficulty = array_map(fn ($c) => ['easy' => 0, 'moderate' => 1, 'hard' => 2][$c['difficulty']], $summer['crops']);
        $sorted = $difficulty;
        sort($sorted);
        $this->assertSame($sorted, $difficulty, 'easy crops come first');
        foreach ($summer['crops'] as $crop) {
            $this->assertContains($crop['suitability'], ['good_fit', 'conditional_fit']);
            $this->assertArrayHasKey('label', $crop);
        }
    }

    public function test_indoor_calendar_only_offers_indoor_crops_every_month(): void
    {
        $token = $this->account();
        $space = $this->space($token, ['indoors' => true, 'volume_litres' => 20]);
        $months = $this->withToken($token)->getJson('/api/spaces/'.$space.'/calendar')->assertOk()->assertJsonPath('climate.status', 'indoors')->json('months');
        $this->assertCount(12, $months);
        $first = array_column($months[0]['crops'], 'species');
        $this->assertContains('basil', $first);
        $this->assertNotContains('tomato', $first);
        foreach ($months as $month) {
            $this->assertSame($first, array_column($month['crops'], 'species'));
        }
        Http::assertNothingSent();
    }

    public function test_calendar_is_private_to_people_with_access_to_the_space(): void
    {
        $token = $this->account();
        $space = $this->space($token, ['indoors' => true]);
        $other = $this->account('other@example.com');
        $this->withToken($other)->getJson('/api/spaces/'.$space.'/calendar')->assertNotFound();
        $this->flushHeaders();
        $this->getJson('/api/spaces/'.$space.'/calendar')->assertUnauthorized();
    }
}
