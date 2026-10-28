<?php

namespace Tests\Feature;

use App\Services\PlantLookup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlantLookupTest extends TestCase
{
    use RefreshDatabase;

    private const FILE = 'Tomato_je.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function token(): string
    {
        return $this->postJson('/api/register', ['name' => 'G', 'email' => 'lookup@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
    }

    private function tomato(string $license = 'CC BY-SA 3.0'): void
    {
        $upload = 'https://upload.wikimedia.org/wikipedia/commons/a/ab/'.self::FILE.'?utm_source=en.wikipedia.org&utm_campaign=api';
        Http::fake([
            // "tomato" is no scientific name; Wikipedia's page for it names the taxon, which GBIF then confirms.
            'api.gbif.org/v1/species/match*' => fn ($request) => Http::response(str_contains($request->url(), 'lycopersicum')
                ? ['matchType' => 'EXACT', 'kingdom' => 'Plantae', 'usageKey' => 2930137, 'canonicalName' => 'Solanum lycopersicum', 'family' => 'Solanaceae', 'rank' => 'SPECIES']
                : ['matchType' => 'NONE']),
            'en.wikipedia.org/w/rest.php/v1/search/page*' => Http::response(['pages' => [['key' => 'Tomato', 'title' => 'Tomato']]]),
            'www.wikidata.org/*' => Http::response(['claims' => ['P225' => [['mainsnak' => ['datavalue' => ['value' => 'Solanum lycopersicum']]]]]]),
            'en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
                'type' => 'standard', 'title' => 'Tomato', 'wikibase_item' => 'Q23501', 'description' => 'Edible berry', 'extract' => 'The tomato is the edible berry of the plant Solanum lycopersicum.',
                'content_urls' => ['desktop' => ['page' => 'https://en.wikipedia.org/wiki/Tomato']],
                'thumbnail' => ['source' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ab/'.self::FILE.'/330px-'.self::FILE.'?utm_source=en.wikipedia.org'],
                'originalimage' => ['source' => $upload],
            ]),
            'commons.wikimedia.org/*' => Http::response(['query' => ['pages' => ['123' => ['imageinfo' => [[
                'thumburl' => 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/'.self::FILE.'/640px-'.self::FILE, 'thumbwidth' => 640, 'thumbheight' => 480,
                'descriptionurl' => 'https://commons.wikimedia.org/wiki/File:'.self::FILE,
                'extmetadata' => ['LicenseShortName' => ['value' => $license], 'LicenseUrl' => ['value' => 'https://creativecommons.org/licenses/by-sa/3.0'], 'Artist' => ['value' => '<a href="x">Jane &amp; Co</a>']],
            ]]]]]]),
        ]);
    }

    public function test_a_common_name_returns_details_a_summary_and_a_credited_photo(): void
    {
        $this->tomato();
        $r = $this->withToken($this->token())->getJson('/api/plant-lookup?q=Tomato')->assertOk()->assertJsonPath('status', 'found');
        $r->assertJsonPath('plant.scientific_name', 'Solanum lycopersicum')
            ->assertJsonPath('plant.common_name', 'Tomato')
            ->assertJsonPath('plant.family', 'Solanaceae')
            ->assertJsonPath('summary.license', 'CC BY-SA 4.0')
            ->assertJsonPath('image.license', 'CC BY-SA 3.0')
            ->assertJsonPath('image.large_url', 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/'.self::FILE.'/1280px-'.self::FILE)
            ->assertJsonPath('image.author', 'Jane & Co')
            ->assertJsonPath('image.url', 'https://upload.wikimedia.org/wikipedia/commons/thumb/a/ab/'.self::FILE.'/640px-'.self::FILE);
        $this->assertCount(2, $r->json('sources'));
    }

    public function test_a_scientific_name_is_matched_exactly_without_the_search(): void
    {
        Http::fake([
            'api.gbif.org/v1/species/match*' => Http::response(['matchType' => 'EXACT', 'kingdom' => 'Plantae', 'usageKey' => 2874190, 'canonicalName' => 'Ocimum basilicum', 'family' => 'Lamiaceae', 'rank' => 'SPECIES']),
            'en.wikipedia.org/*' => Http::response([], 404),
        ]);
        $r = $this->withToken($this->token())->getJson('/api/plant-lookup?q=Ocimum%20basilicum')->assertOk();
        $r->assertJsonPath('plant.scientific_name', 'Ocimum basilicum')->assertJsonPath('plant.common_name', null)->assertJsonPath('summary', null)->assertJsonPath('image', null);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'rest.php/v1/search'));
    }

    public function test_a_photo_without_a_reusable_licence_is_left_out(): void
    {
        $this->tomato('All rights reserved');
        $r = $this->withToken($this->token())->getJson('/api/plant-lookup?q=tomato')->assertOk();
        $r->assertJsonPath('status', 'found')->assertJsonPath('image', null);
        $this->assertNotNull($r->json('summary.text'));
    }

    public function test_something_that_is_not_a_plant_is_not_found_and_remembered_for_a_day(): void
    {
        Http::fake([
            'api.gbif.org/v1/species/match*' => Http::response(['matchType' => 'NONE']),
            'en.wikipedia.org/w/rest.php/v1/search/page*' => Http::response(['pages' => [['key' => 'Toaster']]]),
            'en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response(['type' => 'standard', 'title' => 'Toaster', 'wikibase_item' => 'Q15145', 'extract' => 'A toaster is a small appliance.']),
            'www.wikidata.org/*' => Http::response(['claims' => []]),
        ]);
        $token = $this->token();
        $this->withToken($token)->getJson('/api/plant-lookup?q=toaster')->assertOk()->assertJsonPath('status', 'not_found');
        $sent = count(Http::recorded());
        $this->withToken($token)->getJson('/api/plant-lookup?q=Toaster')->assertOk()->assertJsonPath('status', 'not_found');
        $this->assertCount($sent, Http::recorded());
    }

    public function test_an_answer_is_cached_whatever_the_spelling_of_the_query(): void
    {
        $this->tomato();
        $token = $this->token();
        $this->withToken($token)->getJson('/api/plant-lookup?q=tomato')->assertJsonPath('status', 'found');
        $sent = count(Http::recorded());
        $this->withToken($token)->getJson('/api/plant-lookup?q=%20%20TOMATO!!')->assertJsonPath('status', 'found');
        $this->assertCount($sent, Http::recorded());
    }

    public function test_an_upstream_failure_is_reported_but_never_cached(): void
    {
        Http::fake(['api.gbif.org/*' => Http::response('down', 503)]);
        $token = $this->token();
        $this->withToken($token)->getJson('/api/plant-lookup?q=tomato')->assertOk()->assertJsonPath('status', 'unavailable')->assertHeader('Cache-Control', 'no-store, private');
        // The service recovers: stubs registered first win, so start from a fresh HTTP fake.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        $this->tomato();
        $this->withToken($token)->getJson('/api/plant-lookup?q=tomato')->assertJsonPath('status', 'found');
    }

    public function test_it_needs_a_sign_in_and_a_sensible_query(): void
    {
        $this->getJson('/api/plant-lookup?q=tomato')->assertUnauthorized();
        $token = $this->token();
        $this->withToken($token)->getJson('/api/plant-lookup')->assertUnprocessable();
        $this->withToken($token)->getJson('/api/plant-lookup?q=a')->assertUnprocessable();
        $this->assertNull(app(PlantLookup::class)->normalize('!!'));
        $this->assertSame("o'neil-rose 2 b", app(PlantLookup::class)->normalize("  O'Neil-Rose   2<b> "));
    }

    public function test_the_request_identifies_itself_to_the_open_data_services(): void
    {
        config(['garden.lookup_user_agent' => 'Ekin-test/1.0 (a@b.c)']);
        $this->tomato();
        $this->withToken($this->token())->getJson('/api/plant-lookup?q=tomato')->assertOk();
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'Ekin-test/1.0 (a@b.c)'));
    }

    public function test_a_catalogue_plant_is_looked_up_by_its_scientific_name_without_signing_in(): void
    {
        Http::fake([
            'api.gbif.org/v1/species/match*' => Http::response(['matchType' => 'EXACT', 'kingdom' => 'Plantae', 'usageKey' => 2930137, 'canonicalName' => 'Solanum lycopersicum', 'family' => 'Solanaceae', 'rank' => 'SPECIES']),
            'en.wikipedia.org/*' => Http::response([], 404),
        ]);
        $this->getJson('/api/plant-lookup/species/tomato')->assertOk()
            ->assertJsonPath('species', 'tomato')->assertJsonPath('plant.scientific_name', 'Solanum lycopersicum')->assertJsonPath('plant.common_name', 'Tomato');
        Http::assertSent(fn ($request) => str_contains(strtolower(urldecode($request->url())), 'name=solanum lycopersicum'));
        $this->getJson('/api/plant-lookup/species/not_a_plant')->assertNotFound();
        $this->getJson('/api/plant-lookup/species/TOMATO!')->assertNotFound();
    }

    public function test_every_catalogue_plant_has_a_scientific_name(): void
    {
        foreach (array_keys(config('garden.species')) as $species) {
            $this->assertNotEmpty(config("scientific_names.$species"), "$species has no scientific name");
        }
    }

    public function test_warming_fetches_only_what_is_not_cached_yet(): void
    {
        Http::fake([
            'api.gbif.org/v1/species/match*' => Http::response(['matchType' => 'EXACT', 'kingdom' => 'Plantae', 'usageKey' => 1, 'canonicalName' => 'Any plant', 'family' => 'F', 'rank' => 'SPECIES']),
            'en.wikipedia.org/*' => Http::response([], 404),
        ]);
        $this->artisan('plants:warm-lookups', ['--pause' => 0])->assertSuccessful();
        $first = count(Http::recorded());
        $this->assertGreaterThan(30, $first);
        $this->artisan('plants:warm-lookups', ['--pause' => 0])->assertSuccessful();
        $this->assertCount($first, Http::recorded());
    }
}
