<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Looks a plant up by common or scientific name in open data. A scientific name is matched in GBIF directly; a common name goes through
 * Wikipedia's search, whose page names the taxon (via Wikidata) that GBIF then confirms is a plant and gives its family. Wikipedia gives
 * a short summary, and Wikimedia Commons gives one photo, but only when its licence allows reuse (CC or public
 * domain), with the author and licence so the app can credit it. Answers are kept for 30 days, "not found" for a day, and a failure
 * (an upstream down or slow) is never kept, so the next request tries again.
 */
class PlantLookup
{
    private const GBIF = 'https://api.gbif.org/v1';
    private const WIKIPEDIA = 'https://en.wikipedia.org/api/rest_v1/page/summary/';
    private const WIKIPEDIA_SEARCH = 'https://en.wikipedia.org/w/rest.php/v1/search/page';
    private const WIKIDATA = 'https://www.wikidata.org/w/api.php';
    private const COMMONS = 'https://commons.wikimedia.org/w/api.php';

    /** Lower-case, letters, digits, spaces, hyphens and apostrophes only, so one plant is one cache entry. Null if nothing usable is left. */
    public function normalize(string $query): ?string
    {
        $q = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}\s\'-]+/u', ' ', $query)));
        $q = trim(preg_replace('/\s+/u', ' ', $q));

        return mb_strlen($q) >= 2 ? mb_substr($q, 0, 60) : null;
    }

    private function key(string $normalized): string
    {
        return 'plantlookup:v2:'.sha1($normalized);
    }

    public function isCached(string $query): bool
    {
        $q = $this->normalize($query);

        return $q !== null && Cache::has($this->key($q));
    }

    /**
     * A catalogue plant by its key ("tomato"): looked up by its scientific name, so the match is exact, and labelled with the
     * catalogue's own name. Null for a key that is not in the catalogue.
     */
    public function forSpecies(string $species): ?array
    {
        $label = config("garden.species.$species.label");
        $scientific = config("scientific_names.$species");
        if (! $label || ! $scientific) {
            return null;
        }
        $result = $this->lookup($scientific);
        if (($result['plant'] ?? null) !== null && $result['plant']['common_name'] === null) {
            $result['plant']['common_name'] = $label;
        }

        return ['species' => $species] + $result;
    }

    public function lookup(string $query): array
    {
        $q = $this->normalize($query);
        if ($q === null) {
            return ['query' => $query, 'status' => 'not_found'];
        }
        $key = $this->key($q);
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        try {
            $result = $this->fetch($q);
        } catch (\Throwable $e) {
            report($e);

            // Not cached: a slow or failing upstream must not turn into a day-long "not found".
            return ['query' => $q, 'status' => 'unavailable'];
        }
        Cache::put($key, $result, $result['status'] === 'found' ? now()->addDays(30) : now()->addDay());

        return $result;
    }

    private function fetch(string $q): array
    {
        $page = null;
        $taxon = $this->gbifMatch($q);
        if ($taxon === null) {
            // Not a scientific name: let Wikipedia find the page, and Wikidata tell us which taxon it is about.
            $page = $this->searchPage($q);
            $name = $page ? $this->taxonName($page['item']) : null;
            $taxon = $name ? $this->gbifMatch($name, $page['title']) : null;
        }
        if ($taxon === null) {
            return ['query' => $q, 'status' => 'not_found'];
        }
        $page ??= $this->summary($taxon['scientific_name']);
        $image = $page ? $this->image($page) : null;
        $sources = [['name' => 'GBIF Backbone Taxonomy', 'url' => 'https://www.gbif.org/species/'.$taxon['gbif_key'], 'license' => 'CC0']];
        if ($page) {
            $sources[] = ['name' => 'Wikipedia', 'url' => $page['url'], 'license' => 'CC BY-SA 4.0'];
        }

        return [
            'query' => $q,
            'status' => 'found',
            'plant' => $taxon,
            'summary' => $page ? ['text' => $page['text'], 'description' => $page['description'], 'source_url' => $page['url'], 'license' => 'CC BY-SA 4.0'] : null,
            'image' => $image,
            'sources' => $sources,
        ];
    }

    private function http(): PendingRequest
    {
        return Http::withUserAgent(config('garden.lookup_user_agent'))->acceptJson()->connectTimeout(3)->timeout(6)->retry(2, 1200, fn ($e) => $e instanceof \Illuminate\Http\Client\RequestException ? in_array($e->response->status(), [429, 500, 502, 503, 504], true) : true, throw: false);
    }

    /** The plant GBIF knows under this exact scientific name (species, genus or family), or null if it is unknown or not a plant. */
    private function gbifMatch(string $name, ?string $commonName = null): ?array
    {
        $hit = $this->http()->get(self::GBIF.'/species/match', ['name' => $name, 'kingdom' => 'Plantae', 'strict' => 'true'])->throw()->json();
        if (($hit['matchType'] ?? '') !== 'EXACT' || ($hit['kingdom'] ?? '') !== 'Plantae' || ! isset($hit['usageKey'], $hit['canonicalName'])) {
            return null;
        }
        $scientific = $hit['canonicalName'];
        // The page title ("Tomato", "Basil") is the common name; a Latin title adds nothing.
        $common = $commonName && mb_strtolower($commonName) !== mb_strtolower($scientific) ? trim(preg_replace('/\s*\(.*\)$/', '', $commonName)) : null;

        return ['scientific_name' => $scientific, 'common_name' => $common, 'family' => $hit['family'] ?? null, 'rank' => strtolower($hit['rank'] ?? 'species'), 'gbif_key' => $hit['usageKey']];
    }

    /** The top Wikipedia page for a common name, with its summary and Wikidata item. */
    private function searchPage(string $q): ?array
    {
        $key = $this->http()->get(self::WIKIPEDIA_SEARCH, ['q' => $q, 'limit' => 1])->throw()->json('pages.0.key');

        return $key ? $this->summary($key) : null;
    }

    /**
     * The scientific name (Wikidata property P225) of a Wikidata item. A fruit or crop page ("Apple") is not itself a taxon, so one
     * hop along "natural product of taxon" (P1582) finds the plant that bears it. Null when the item is neither.
     */
    private function taxonName(?string $item, bool $follow = true): ?string
    {
        if (! $item || ! preg_match('/^Q\d+$/', $item)) {
            return null;
        }
        $claims = fn (string $property) => $this->http()->get(self::WIKIDATA, ['action' => 'wbgetclaims', 'format' => 'json', 'entity' => $item, 'property' => $property])->throw()->json("claims.$property.0.mainsnak.datavalue.value");
        $name = $claims('P225');
        if (is_string($name) && $name !== '') {
            return $name;
        }
        $source = $follow ? $claims('P1582') : null;

        return is_array($source) ? $this->taxonName($source['id'] ?? null, false) : null;
    }

    private function summary(string $title): ?array
    {
        $r = $this->http()->get(self::WIKIPEDIA.rawurlencode(str_replace(' ', '_', $title)), ['redirect' => 'true']);
        if ($r->status() === 404) {
            return null;
        }
        $page = $r->throw()->json();
        if (($page['type'] ?? '') !== 'standard' || empty($page['extract'])) {
            return null;
        }

        return [
            'title' => $page['title'] ?? $title,
            'item' => $page['wikibase_item'] ?? null,
            'text' => $page['extract'],
            'description' => $page['description'] ?? null,
            'url' => $page['content_urls']['desktop']['page'] ?? 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $page['title'] ?? $title)),
            'file' => $this->commonsFile($page['originalimage']['source'] ?? $page['thumbnail']['source'] ?? ''),
        ];
    }

    /** The Commons file name inside an upload.wikimedia.org image address (original or thumbnail), or null for anything else. */
    private function commonsFile(string $url): ?string
    {
        if (! preg_match('#^https://(?:upload|thumb)\.wikimedia\.org/wikipedia/commons/(?:thumb/)?[0-9a-f]/[0-9a-f]{2}/([^/?]+)#', $url, $m)) {
            return null;
        }

        return urldecode($m[1]);
    }

    /** The page's photo with its licence and author, or null when it is not on Commons or its licence does not allow reuse. */
    private function image(array $page): ?array
    {
        if (! $page['file']) {
            return null;
        }
        $info = $this->http()->get(self::COMMONS, ['action' => 'query', 'format' => 'json', 'prop' => 'imageinfo', 'iiprop' => 'url|extmetadata', 'iiurlwidth' => 640, 'titles' => 'File:'.$page['file']])->throw()->json('query.pages');
        $info = collect($info ?? [])->first()['imageinfo'][0] ?? null;
        if (! $info || empty($info['thumburl'])) {
            return null;
        }
        $meta = $info['extmetadata'] ?? [];
        $license = trim(strip_tags($meta['LicenseShortName']['value'] ?? ''));
        if (! preg_match('/^(CC0|CC[ -]BY|Public domain|PD)/i', $license)) {
            return null;
        }
        $plain = fn (?string $html) => trim(html_entity_decode(strip_tags($html ?? ''), ENT_QUOTES | ENT_HTML5));

        return [
            'url' => $info['thumburl'],
            // Wikimedia serves standard thumbnail widths on demand, so a bigger picture for the full-screen view is the same address at 1280 px.
            'large_url' => preg_replace('#/\d+px-#', '/1280px-', $info['thumburl'], 1),
            'width' => $info['thumbwidth'] ?? null,
            'height' => $info['thumbheight'] ?? null,
            'license' => $license,
            'license_url' => $meta['LicenseUrl']['value'] ?? null,
            'author' => $plain($meta['Artist']['value'] ?? '') ?: null,
            'source_url' => $info['descriptionurl'] ?? 'https://commons.wikimedia.org/wiki/File:'.rawurlencode(str_replace(' ', '_', $page['file'])),
        ];
    }
}
