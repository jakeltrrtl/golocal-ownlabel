<?php

namespace App\Console\Commands;

use App\Services\ActionRouter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('projects:send-reminders')]
#[Description('Remind people about projects that have been waiting on them past the due date')]
class SendProjectReminders extends Command
{
    public function handle(ActionRouter $router): int
    {
        $sent = $router->sendReminders();

        $this->info("Sent {$sent} reminder(s).");

        return self::SUCCESS;
    }
}
