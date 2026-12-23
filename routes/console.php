<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run')->dailyAt(env('BACKUP_HOUR_ONE', '9:00'));
Schedule::command('backup:run')->dailyAt(env('BACKUP_HOUR_TWO', '15:00'));
Schedule::command('backup:clean')->dailyAt(env('BACKUP_HOUR_CLEAN', '22:00'));

// Limpieza de coms: los días 1 y 16 a las 00:01 borra los ZIP exportados y los restos de exportación de más de COMS_LIMPIAR_HORAS.
Schedule::command('condominios:coms-limpiar', ['--horas' => env('COMS_LIMPIAR_HORAS', 24)])->twiceMonthly(1, 16, '00:01');

// Avisos push de inicio y fin de sesión de los horarios: cada minuto manda los que tocan.
Schedule::command('condominios:horarios-avisos')->everyMinute();
