<?php

namespace Tests\Feature;

use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    public function test_the_privacy_policy_is_public_and_names_the_contact_and_the_services(): void
    {
        config(['garden.support_email' => 'help@example.com']);
        $this->get('/privacy')->assertOk()->assertHeaderMissing('Set-Cookie')
            ->assertSee('Ekin privacy policy', false)->assertSee('mailto:help@example.com', false)
            ->assertSee('Sign in with Apple', false)->assertSee('Wikimedia Commons', false)->assertSee('<table>', false);
    }

    public function test_the_support_page_is_public_and_links_to_the_policy(): void
    {
        $this->get('/support')->assertOk()->assertSee('Ekin support', false)->assertSee('href="/privacy"', false);
    }

    public function test_the_website_host_shows_the_landing_page_and_the_api_host_keeps_its_json_note(): void
    {
        $this->get('http://myekin.com/')->assertOk()->assertSee('A little care. A lot of growth.', false)->assertSee('href="/privacy"', false);
        $this->get('http://www.myekin.com/')->assertOk()->assertSee('Ekin', false);
        $this->getJson('http://api.myekin.com/')->assertOk()->assertJsonPath('application', 'Ekin')->assertJsonPath('health', '/up');
        $this->get('http://myekin.com/privacy')->assertOk()->assertSee('Ekin privacy policy', false);
    }
}
