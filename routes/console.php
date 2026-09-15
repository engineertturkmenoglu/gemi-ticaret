<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('cargoflow:audit-verify')->dailyAt('02:15')->onOneServer()->withoutOverlapping();
