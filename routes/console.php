<?php

use Illuminate\Support\Facades\Schedule;

// Chase anyone a project has been waiting on past its due date (at most once a day each).
Schedule::command('projects:send-reminders')->weekdays()->dailyAt('08:30');
