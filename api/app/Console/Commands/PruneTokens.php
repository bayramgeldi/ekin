<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneTokens extends Command
{
    protected $signature = 'ekin:prune-tokens';

    protected $description = 'Delete expired session tokens and old password reset codes';

    public function handle(): int
    {
        $tokens = DB::table('api_tokens')->where('expires_at', '<', now())->delete();
        $resets = DB::table('password_reset_tokens')->where('created_at', '<', now()->subDay())->delete();
        $this->info("Removed $tokens expired tokens and $resets old reset codes.");

        return self::SUCCESS;
    }
}
