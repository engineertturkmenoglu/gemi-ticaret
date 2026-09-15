<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('cargoflow:audit-verify')->dailyAt('02:15')->onOneServer()->withoutOverlapping();
Schedule::command('cargoflow:detect-anomalies')->hourlyAt(7)->onOneServer()->withoutOverlapping();
Schedule::command('cargoflow:time-bar-alerts')->dailyAt('06:30')->onOneServer()->withoutOverlapping();
