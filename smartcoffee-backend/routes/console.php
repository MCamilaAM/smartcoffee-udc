<?php

use Illuminate\Support\Facades\Schedule;

// Proceso P3: Job de expiración de pagos (cada minuto, retención por defecto 10 min)
Schedule::command('smartcoffee:tareas')->everyMinute();

// Proceso P3: Job nocturno de archivado lógico > 6 meses (RNF-08) a las 11:00 p.m.
Schedule::command('smartcoffee:tareas --solo-archivado')->dailyAt('23:00');
