<?php

namespace App\Http\Controllers;

use Illuminate\Support\Str;

/** The public privacy policy and support pages the app stores link to. Written in Markdown under resources/legal. */
class LegalController extends Controller
{
    public function privacy()
    {
        return $this->page('privacy', 'Privacy policy');
    }

    /** The landing page shown at myekin.com. The API's own address keeps answering with its JSON (see RootController). */
    public function home()
    {
        return $this->page('home', 'Plant care that listens to your garden');
    }

    public function support()
    {
        return $this->page('support', 'Support');
    }

    private function page(string $name, string $title)
    {
        $email = (string) config('garden.support_email');
        $markdown = str_replace('{{ support_email }}', "[$email](mailto:$email)", file_get_contents(resource_path("legal/$name.md")));
        // Tables get a scrolling wrapper so they stay readable on a phone.
        $html = preg_replace('#<table>#', '<div class="wrap"><table>', Str::markdown($markdown));
        $html = str_replace('</table>', '</table></div>', $html);

        return response(view('legal', ['title' => $title, 'html' => $html]))->header('Cache-Control', 'public, max-age=3600');
    }
}
