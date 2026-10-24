<?php

namespace App\Console\Commands;

use App\Services\PlantIcons;
use Illuminate\Console\Command;

class RedrawPlantIcon extends Command
{
    protected $signature = 'plants:redraw {key : catalogue species id, for example tomato}';

    protected $description = 'Draw the shared icon of a catalogue plant again (for example after an unflattering drawing)';

    public function handle(PlantIcons $icons): int
    {
        $what = $icons->resolve($this->argument('key'));
        if ($what === null || str_starts_with($this->argument('key'), 'custom:')) {
            $this->error('Unknown catalogue plant.');

            return self::FAILURE;
        }
        $svg = $icons->redraw($this->argument('key'), $what[0], $what[1]);
        if (! is_string($svg) || $svg === 'pending') {
            $this->error('The icon could not be redrawn right now.');

            return self::FAILURE;
        }
        $this->info('Redrawn.');

        return self::SUCCESS;
    }
}
