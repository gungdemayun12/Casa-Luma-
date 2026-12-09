<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('attendance:mark-absent')->everyTenMinutes()->withoutOverlapping();
Schedule::command('attendance:recalculate')->dailyAt('01:15')->withoutOverlapping();
Schedule::command('attendance:reminders')->everyMinute()->withoutOverlapping();
Schedule::command('attendance:cleanup-selfies')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('audit:verify')->dailyAt('03:30')->withoutOverlapping();
