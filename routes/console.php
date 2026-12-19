<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('purchases:requery')->everyFiveMinutes()->withoutOverlapping();
