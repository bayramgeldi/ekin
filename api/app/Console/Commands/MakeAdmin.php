<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeAdmin extends Command
{
    protected $signature = 'ekin:make-admin {email : the account\'s email address} {--revoke : remove admin access instead} {--create : create the account if it does not exist (asks for a password)}';

    protected $description = 'Give an account access to the admin panel (or take it away). This is the only way to change who is an admin.';

    public function handle(): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        $user = User::where('email', $email)->first();
        if (! $user && $this->option('create') && ! $this->option('revoke')) {
            $password = $this->secret('Password for the new admin (at least 12 characters)');
            if (! is_string($password) || mb_strlen($password) < 12) {
                $this->error('The password must be at least 12 characters.');

                return self::FAILURE;
            }
            $user = new User(['name' => 'Admin', 'email' => $email, 'password' => Hash::make($password)]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $this->info("Created $email.");
        }
        if (! $user) {
            $this->error("No account with the email $email. Register it in the app first, or add --create.");

            return self::FAILURE;
        }
        $grant = ! $this->option('revoke');
        $user->forceFill(['is_admin' => $grant])->save();
        if ($grant && $user->email_verified_at === null) {
            $this->warn('This email address is not confirmed yet. Admin access needs a confirmed email, so confirm it first.');
        }
        $this->info($grant ? "$email is now an admin. At first sign-in they must set up an authenticator app." : "$email is no longer an admin.");

        return self::SUCCESS;
    }
}
