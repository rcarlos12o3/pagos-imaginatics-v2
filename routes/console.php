<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Apps aliadas: el estado cambia con el paso del tiempo (por vencer, vencido y el corte a las 10:00),
| así que se revisa cada hora en punto; los avisos y sus reintentos salen cada minuto.
| Requiere en el servidor: * * * * * cd /var/www/pagos-imaginatics-v2 && php artisan schedule:run >> /dev/null 2>&1
*/
Schedule::command('aliados:sincronizar')->hourlyAt(0)->withoutOverlapping(30);
Schedule::command('aliados:entregar')->everyMinute()->withoutOverlapping(10);
