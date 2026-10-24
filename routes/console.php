<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('cargoflow:audit-verify')->dailyAt('02:15')->onOneServer()->withoutOverlapping();
// Database and stored documents, every night, kept for two weeks (copy storage/backups off the host).
Schedule::command('cargoflow:backup --keep=14')->dailyAt('02:40')->onOneServer()->withoutOverlapping();
Schedule::command('cargoflow:detect-anomalies')->hourlyAt(7)->onOneServer()->withoutOverlapping();

// Published rates land in the morning; asking for the last two days also catches a late or corrected bulletin.
Schedule::command('cargoflow:sync-exchange-rates --days=2')->dailyAt('06:20')->onOneServer()->withoutOverlapping();

// Lists change: a clean result from last week is not a clean result today.
Schedule::command('cargoflow:screen-sanctions')->weeklyOn(1, '05:40')->onOneServer()->withoutOverlapping();

// Only vessels on operations under way, and only while a provider is configured.
Schedule::command('cargoflow:refresh-positions')->hourlyAt(25)->onOneServer()->withoutOverlapping();
Schedule::command('cargoflow:time-bar-alerts')->dailyAt('06:30')->onOneServer()->withoutOverlapping();

// Each company is due at 07:00 on Monday in its own time zone; the hourly run finds it and sends once per week.
Schedule::command('cargoflow:weekly-summary')->hourlyAt(2)->onOneServer()->withoutOverlapping();
