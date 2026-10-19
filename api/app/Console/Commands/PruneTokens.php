<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneTokens extends Command
{
    protected $signature = 'ekin:prune-tokens';

    protected $description = 'Delete expired session tokens, old password reset codes and event actions that can no longer matter';

    public function handle(): int
    {
        $tokens = DB::table('api_tokens')->where('expires_at', '<', now())->delete();
        $resets = DB::table('password_reset_tokens')->where('created_at', '<', now()->subDay())->delete();
        // Upcoming events only look 14 days ahead, so actions on dates more than 60 days past can never apply again.
        $actions = DB::table('event_actions')->where('event_date', '<', now()->subDays(60)->toDateString())->delete();
        $this->info("Removed $tokens expired tokens, $resets old reset codes and $actions old event actions.");

        return self::SUCCESS;
    }
}
