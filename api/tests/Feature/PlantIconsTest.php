<?php

namespace Tests\Feature;

use App\Models\AiUsage;
use App\Models\PlantIcon;
use App\Services\PlantIcons;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlantIconsTest extends TestCase
{
    use RefreshDatabase;

    private const GOOD = '<svg viewBox="0 0 64 64" xmlns="http://www.w3.org/2000/svg" width="64"><g transform="translate(2 2)"><circle cx="32" cy="32" r="20" fill="#d9473b"/><path d="M32 12 C 30 4, 38 4, 36 12 Z" fill="#4f8a4b" stroke="#2f5d3a" stroke-width="2" stroke-linecap="round"/></g><rect x="4" y="50" width="20" height="8" rx="2" fill="#8a5a3b"/><ellipse cx="10" cy="10" rx="4" ry="2" fill="#9ccf7a"/><polygon points="1,1 5,1 3,4" fill="#f2c230"/></svg>';

    protected function setUp(): void
    {
        parent::setUp();
        config(['garden.ai_base_url' => 'https://gemini.test/v1beta/openai', 'garden.ai_model' => 'lite', 'garden.ai_icon_model' => 'icon-model', 'garden.ai_key' => 'k', 'garden.ai_monthly_allowance' => 200]);
        Http::preventStrayRequests();
    }

    private function icons(): PlantIcons
    {
        return app(PlantIcons::class);
    }

    private function reply(string ...$svgs): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::sequence(array_map(fn ($svg) => Http::response(['choices' => [['message' => ['content' => json_encode(['svg' => $svg])]]], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 600]]), $svgs))]);
    }

    public function test_a_good_icon_is_rebuilt_from_only_the_allowed_parts(): void
    {
        $out = $this->icons()->sanitize(self::GOOD);
        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64">', $out);
        $this->assertStringNotContainsString('width="64"><g', $out);
        foreach (['<circle', '<path', '<rect', '<ellipse', '<polygon', 'transform="translate(2 2)"', 'stroke-linecap="round"'] as $part) {
            $this->assertStringContainsString($part, $out);
        }
    }

    public function test_hostile_or_unusable_icons_are_rejected(): void
    {
        $bad = [
            'script element' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle cx="1" cy="1" r="1"/></svg>',
            'external image' => '<svg xmlns="http://www.w3.org/2000/svg"><image href="https://evil.test/x.png"/><circle cx="1" cy="1" r="1"/></svg>',
            'foreignObject' => '<svg xmlns="http://www.w3.org/2000/svg"><foreignObject><div/></foreignObject><circle cx="1" cy="1" r="1"/></svg>',
            'nested svg' => '<svg xmlns="http://www.w3.org/2000/svg"><svg><circle cx="1" cy="1" r="1"/></svg></svg>',
            'text node' => '<svg xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1"/>hello</svg>',
            'doctype and entity' => '<!DOCTYPE svg [<!ENTITY x "y">]><svg xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1"/></svg>',
            'processing instruction' => '<?xml-stylesheet href="x.css"?><svg xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1"/></svg>',
            'not svg' => '<html><body><circle cx="1" cy="1" r="1"/></body></html>',
            'empty' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
            'only groups' => '<svg xmlns="http://www.w3.org/2000/svg"><g/></svg>',
            'not xml' => 'a circle, please',
            'too many nodes' => '<svg xmlns="http://www.w3.org/2000/svg">'.str_repeat('<circle cx="1" cy="1" r="1"/>', 90).'</svg>',
            'foreign namespace' => '<svg xmlns="http://www.w3.org/2000/svg"><circle xmlns="http://evil.test" cx="1" cy="1" r="1"/></svg>',
        ];
        foreach ($bad as $why => $svg) {
            $this->assertNull($this->icons()->sanitize($svg), $why);
        }
    }

    public function test_unsafe_or_unneeded_attributes_are_dropped_but_the_drawing_is_kept(): void
    {
        $cases = [
            'onload="alert(1)"' => 'onload', 'style="fill:red"' => 'style', 'href="javascript:alert(1)"' => 'javascript', 'class="x"' => 'class',
            'fill="url(https://evil.test/#a)"' => 'evil', 'fill="red"' => 'red', 'opacity="7"' => 'opacity', 'stroke-width="9999"' => '9999', 'points="1,1"' => 'points',
        ];
        foreach ($cases as $attribute => $absent) {
            $out = $this->icons()->sanitize('<svg xmlns="http://www.w3.org/2000/svg"><circle cx="1" cy="1" r="1" '.$attribute.'/></svg>');
            $this->assertNotNull($out, $attribute);
            $this->assertStringNotContainsString($absent, str_replace('<circle', '', $out), $attribute);
        }
        $out = $this->icons()->sanitize('<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0 javascript:alert(1)" fill="#4CAF50" opacity="0.5" fill-rule="evenodd"/><circle cx="1" cy="1" rx="3" r="2" fill="#E53935"/></svg>');
        $this->assertStringContainsString('opacity="0.5"', $out);
        $this->assertStringContainsString('fill-rule="evenodd"', $out);
        $this->assertStringContainsString('fill="#4CAF50"', $out);
        $this->assertStringNotContainsString('javascript', $out);
        $this->assertStringNotContainsString('rx=', $out);
    }

    public function test_ensure_draws_with_the_icon_model_stores_once_and_is_not_counted_against_anyone(): void
    {
        $this->reply(self::GOOD);
        $this->assertTrue($this->icons()->ensure('tomato', 'Tomato'));
        $icon = PlantIcon::where('key', 'tomato')->first();
        $this->assertSame(['Tomato', 'icon-model'], [$icon->label, $icon->model]);
        Http::assertSent(fn ($r) => $r['model'] === 'icon-model' && $r['reasoning_effort'] === 'low' && $r['max_tokens'] === 4000 && str_contains($r['messages'][1]['content'], 'Tomato'));
        // Already drawn: no second request.
        $this->assertTrue($this->icons()->ensure('tomato', 'Tomato'));
        Http::assertSentCount(1);
        $this->assertSame(0, AiUsage::count());
    }

    public function test_ensure_retries_once_after_an_unusable_answer_then_gives_up(): void
    {
        $this->reply('<svg><script/></svg>', self::GOOD);
        $this->assertTrue($this->icons()->ensure('basil', 'Basil'));
        Http::assertSentCount(2);
        $this->reply('nope', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
        $this->assertFalse($this->icons()->ensure('kale', 'Kale'));
        $this->assertFalse(PlantIcon::where('key', 'kale')->exists());
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response('', 500)]);
        $this->assertFalse($this->icons()->ensure('peas', 'Peas'));
    }

    public function test_keys_for_ai_estimated_plants_are_slugs_of_the_name(): void
    {
        $this->assertSame('tomato', PlantIcons::keyFor('tomato'));
        $this->assertSame('custom:peace-lily', PlantIcons::keyFor('monstera', 'Peace Lily'));
        $this->assertSame('custom:cicek', PlantIcons::keyFor('monstera', 'Çiçek'));
        $this->assertSame('custom:plant', PlantIcons::keyFor('monstera', '***'));
    }

    public function test_the_icon_list_is_public_and_returns_every_icon(): void
    {
        PlantIcon::create(['key' => 'tomato', 'label' => 'Tomato', 'svg' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><circle cx="1" cy="1" r="1"/></svg>']);
        // Public on purpose: the onboarding screens show the drawings before anyone signs up.
        $this->getJson('/api/plant-icons')->assertOk()->assertJsonPath('icons.tomato', fn ($svg) => str_contains($svg, '<circle'));
    }

    private function person(string $email = 'icons2@example.com'): array
    {
        $token = $this->postJson('/api/register', ['name' => 'G', 'email' => $email, 'password' => 'a-long-password'])->assertCreated()->json('token');
        $space = $this->withToken($token)->postJson('/api/spaces', ['name' => 'Pot', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 12])->json('id');

        return [$token, $space];
    }

    private function lily(string $token, int $space, string $label = 'Peace lily')
    {
        return $this->withToken($token)->postJson('/api/plants', ['space_id' => $space, 'name' => 'Lily', 'species' => 'monstera', 'planted_at' => now()->toDateString(),
            'profile' => ['label' => $label, 'watering_days' => 5, 'light' => 'partial', 'tip' => 'Keep moist.']])->assertCreated();
    }

    public function test_adding_an_ai_estimated_plant_exposes_its_icon_key_but_draws_nothing_by_itself(): void
    {
        [$token, $space] = $this->person();
        $this->reply(self::GOOD);
        $this->assertSame('custom:peace-lily', $this->lily($token, $space)->json('profile.icon_key'));
        Http::assertNothingSent();
        $this->assertSame(0, PlantIcon::count());
    }

    public function test_a_catalogue_icon_is_drawn_the_first_time_it_is_asked_for_then_reused(): void
    {
        $this->reply(self::GOOD);
        $first = $this->postJson('/api/plant-icons', ['key' => 'tomato'])->assertOk();
        $this->assertSame('tomato', $first->json('key'));
        $this->assertStringContainsString('<circle', $first->json('svg'));
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'Tomato'));
        $this->postJson('/api/plant-icons', ['key' => 'tomato'])->assertOk()->assertJsonPath('svg', $first->json('svg'));
        Http::assertSentCount(1);
        $this->assertSame(0, AiUsage::count());
    }

    public function test_only_real_plants_can_be_drawn_and_custom_ones_need_their_owner(): void
    {
        $this->reply(self::GOOD);
        $this->postJson('/api/plant-icons', ['key' => 'dragon'])->assertNotFound();
        $this->postJson('/api/plant-icons', ['key' => 'custom:peace-lily'])->assertNotFound();
        $this->postJson('/api/plant-icons', [])->assertUnprocessable();
        $this->postJson('/api/plant-icons/custom', ['key' => 'custom:peace-lily'])->assertUnauthorized();
        [$token, $space] = $this->person('owner-icons@example.com');
        $this->lily($token, $space);
        $this->withToken($token)->postJson('/api/plant-icons/custom', ['key' => 'custom:peace-lily'])->assertOk()->assertJsonPath('key', 'custom:peace-lily');
        Http::assertSent(fn ($r) => str_contains($r['messages'][1]['content'], 'Peace lily'));
        $this->withToken($token)->postJson('/api/plant-icons/custom', ['key' => 'custom:something-else'])->assertNotFound();
        // Another person cannot draw (or learn about) a name they do not grow, but sees the finished drawing in the shared list.
        $this->flushHeaders();
        $other = $this->postJson('/api/register', ['name' => 'O', 'email' => 'other-icons@example.com', 'password' => 'a-long-password'])->assertCreated()->json('token');
        $this->withToken($other)->postJson('/api/plant-icons/custom', ['key' => 'custom:peace-lily'])->assertNotFound();
        $this->withToken($other)->getJson('/api/plant-icons')->assertOk()->assertJsonStructure(['icons' => ['custom:peace-lily']]);
        // A second person growing the same plant reuses the drawing without another request.
        $this->reply(self::GOOD);
        $this->lily($other, $this->withToken($other)->postJson('/api/spaces', ['name' => 'P', 'kind' => 'pot', 'exposure' => 'sun', 'indoors' => true, 'drainage' => true, 'timezone' => 'UTC', 'volume_litres' => 12])->json('id'), 'Peace Lily');
        $this->withToken($other)->postJson('/api/plant-icons/custom', ['key' => 'custom:peace-lily'])->assertOk();
        Http::assertNothingSent();
    }

    public function test_a_failed_drawing_says_so_and_a_drawing_in_progress_is_not_started_twice(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::preventStrayRequests();
        Http::fake(['gemini.test/*' => Http::response('', 500)]);
        $this->postJson('/api/plant-icons', ['key' => 'basil'])->assertStatus(503);
        $this->assertSame(0, PlantIcon::count());
        $lock = \Illuminate\Support\Facades\Cache::lock('plant-icon:kale', 120);
        $this->assertTrue($lock->get());
        $this->reply(self::GOOD);
        $this->postJson('/api/plant-icons', ['key' => 'kale'])->assertStatus(202)->assertJsonPath('pending', true);
        Http::assertNothingSent();
        $lock->release();
    }
}
