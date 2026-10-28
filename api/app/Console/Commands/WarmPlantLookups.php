<?php

namespace App\Console\Commands;

use App\Services\PlantLookup;
use Illuminate\Console\Command;

class WarmPlantLookups extends Command
{
    protected $signature = 'plants:warm-lookups {--pause=2 : seconds to wait between plants that have to be fetched}';

    protected $description = 'Fetch and cache the open-data details (GBIF, Wikipedia, Wikimedia Commons) of every catalogue plant that is not cached yet';

    public function handle(PlantLookup $lookup): int
    {
        $names = array_values(array_unique(config('scientific_names')));
        $fetched = $cached = $failed = 0;
        foreach ($names as $name) {
            if ($lookup->isCached($name)) {
                $cached++;

                continue;
            }
            $status = $lookup->lookup($name)['status'];
            $status === 'unavailable' ? $failed++ : $fetched++;
            $this->line(sprintf('%-28s %s', $name, $status));
            // Be gentle with the free services: Wikidata in particular answers bursts with 429.
            sleep((int) $this->option('pause'));
        }
        $this->info("Fetched $fetched, already cached $cached, unavailable $failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
