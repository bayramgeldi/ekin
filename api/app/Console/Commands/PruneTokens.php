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
        // Deleted plants and spaces stay recoverable (Undo) for 30 days, then are removed for good; foreign keys remove their tasks.
        $plants = \App\Models\Plant::onlyTrashed()->where('deleted_at', '<', now()->subDays(30))->forceDelete();
        $spaces = \App\Models\Space::onlyTrashed()->where('deleted_at', '<', now()->subDays(30))->forceDelete();
        $verifications = DB::table('email_verifications')->where('created_at', '<', now()->subDay())->delete();
        $this->info("Removed $tokens expired tokens, $resets old reset codes, $verifications old verification codes, $actions old event actions, $plants deleted plants and $spaces deleted spaces.");

        return self::SUCCESS;
    }
}
