<?php

namespace App\Console\Commands;

use App\Services\ReminderDispatcher;
use Illuminate\Console\Command;

class SendReminders extends Command
{
    protected $signature = 'ekin:send-reminders';

    protected $description = 'Send due push notifications: soil checks, today’s events, the weekly digest and the monthly planting note';

    public function handle(ReminderDispatcher $dispatcher): int
    {
        $sent = $dispatcher->run();
        $this->info(sprintf('Sent %d check reminders, %d event reminders, %d digests and %d planting notes.', $sent['tasks'], $sent['events'], $sent['digests'], $sent['planting']));

        return self::SUCCESS;
    }
}
