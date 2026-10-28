<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Looks a plant up by common or scientific name in open data: GBIF confirms it is a plant and gives its accepted scientific name and
 * family, Wikipedia gives a short summary, and Wikimedia Commons gives one photo, but only when its licence allows reuse (CC or public
 * domain), with the author and licence so the app can credit it. Answers are kept for 30 days, "not found" for a day, and a failure
 * (an upstream down or slow) is never kept, so the next request tries again.
 */
class PlantLookup
{
    private const GBIF = 'https://api.gbif.org/v1';
    private const WIKIPEDIA = 'https://en.wikipedia.org/api/rest_v1/page/summary/';
    private const COMMONS = 'https://commons.wikimedia.org/w/api.php';
    private const PLANTAE = 6;

    /** Lower-case, letters, digits, spaces, hyphens and apostrophes only, so one plant is one cache entry. Null if nothing usable is left. */
    public function normalize(string $query): ?string
    {
        $q = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N}\s\'-]+/u', ' ', $query)));
        $q = trim(preg_replace('/\s+/u', ' ', $q));

        return mb_strlen($q) >= 2 ? mb_substr($q, 0, 60) : null;
    }

    public function lookup(string $query): array
    {
        $q = $this->normalize($query);
        if ($q === null) {
            return ['query' => $query, 'status' => 'not_found'];
        }
        $key = 'plantlookup:v1:'.sha1($q);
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
        $taxon = $this->taxon($q);
        if ($taxon === null) {
            return ['query' => $q, 'status' => 'not_found'];
        }
        $page = $this->summary($taxon['scientific_name']);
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
        return Http::withUserAgent(config('garden.lookup_user_agent'))->acceptJson()->connectTimeout(3)->timeout(6)->retry(1, 200, throw: false);
    }

    /** The accepted plant taxon for a scientific or common name, or null if GBIF does not know it as a plant. */
    private function taxon(string $q): ?array
    {
        // Scientific names match exactly; anything else (a common name) goes through the vernacular-aware search.
        $match = $this->http()->get(self::GBIF.'/species/match', ['name' => $q, 'kingdom' => 'Plantae', 'strict' => 'true'])->throw()->json();
        if (($match['matchType'] ?? '') === 'EXACT' && ($match['kingdom'] ?? '') === 'Plantae' && isset($match['usageKey'], $match['canonicalName'])) {
            return $this->taxonFrom($match, $match['usageKey'], $q);
        }
        $search = $this->http()->get(self::GBIF.'/species/search', ['q' => $q, 'highertaxonKey' => self::PLANTAE, 'rank' => 'SPECIES', 'status' => 'ACCEPTED', 'datasetKey' => 'd7dddbf4-2cf0-4f39-9b2a-bb099caae36c', 'limit' => 1])->throw()->json('results.0');

        return $search && isset($search['key'], $search['canonicalName']) ? $this->taxonFrom($search, $search['key'], $q) : null;
    }

    private function taxonFrom(array $hit, int $key, string $q): array
    {
        $english = collect($hit['vernacularNames'] ?? [])->first(fn ($n) => ($n['language'] ?? '') === 'eng')['vernacularName'] ?? null;
        $scientific = $hit['canonicalName'];

        return [
            'scientific_name' => $scientific,
            // The words the person typed, if they were not the Latin name, are the best common name we have.
            'common_name' => $english ? mb_convert_case($english, MB_CASE_TITLE) : (mb_strtolower($scientific) === $q ? null : mb_convert_case($q, MB_CASE_TITLE)),
            'family' => $hit['family'] ?? null,
            'rank' => strtolower($hit['rank'] ?? 'species'),
            'gbif_key' => $key,
        ];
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
            'text' => $page['extract'],
            'description' => $page['description'] ?? null,
            'url' => $page['content_urls']['desktop']['page'] ?? 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $page['title'] ?? $title)),
            'file' => $this->commonsFile($page['originalimage']['source'] ?? $page['thumbnail']['source'] ?? ''),
        ];
    }

    /** The Commons file name inside an upload.wikimedia.org image address (original or thumbnail), or null for anything else. */
    private function commonsFile(string $url): ?string
    {
        if (! preg_match('#^https://upload\.wikimedia\.org/wikipedia/commons/(?:thumb/)?[0-9a-f]/[0-9a-f]{2}/([^/]+)#', $url, $m)) {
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
            'width' => $info['thumbwidth'] ?? null,
            'height' => $info['thumbheight'] ?? null,
            'license' => $license,
            'license_url' => $meta['LicenseUrl']['value'] ?? null,
            'author' => $plain($meta['Artist']['value'] ?? '') ?: null,
            'source_url' => $info['descriptionurl'] ?? 'https://commons.wikimedia.org/wiki/File:'.rawurlencode(str_replace(' ', '_', $page['file'])),
        ];
    }
}
