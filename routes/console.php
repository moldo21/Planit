<?php

use App\Services\SimulacionVuelosService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('vuelos:actualizar-estados', function (SimulacionVuelosService $simulacion) {
    if (! config('planit.flight_simulation')) {
        $this->info('Simulación desactivada. Configura PLANIT_FLIGHT_SIMULATION=true para activarla.');

        return 0;
    }

    $actualizados = $simulacion->actualizar();
    $this->info("Vuelos actualizados: {$actualizados}");

    return 0;
})->purpose('Simula los despegues y aterrizajes y actualiza los estados de vuelo');

Schedule::command('vuelos:actualizar-estados')
    ->everyMinute()
    ->when(fn () => config('planit.flight_simulation'))
    ->withoutOverlapping(10);
