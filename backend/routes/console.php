<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('crm:send-reminders')->hourly()->withoutOverlapping();
Schedule::command('crm:auto-assign')->dailyAt('02:00')->withoutOverlapping();
