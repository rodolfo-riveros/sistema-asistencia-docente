<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// withoutOverlapping: dos revisiones a la vez enviarían el mismo aviso dos veces.
Schedule::command('asistencia:avisar-telegram')->everyMinute()->withoutOverlapping(5);
