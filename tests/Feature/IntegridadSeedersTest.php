<?php

use Database\Seeders\VuelosConAsientosSeeder;
use Illuminate\Support\Facades\DB;

test('la red de demostración conserva rutas, reservas y plazas al repetir la carga', function () {
    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->travelTo(today()->setDate(2026, 12, 21)->setTime(10, 0));
    $this->artisan('migrate', ['--seed' => true])->assertSuccessful();

    $tablas = ['roles', 'usuarios', 'usuarios_perfil', 'pasajeros_frecuentes', 'ciudades', 'aeropuertos',
        'rutas', 'vuelos', 'ofertas', 'aviones', 'reservas', 'reserva_pasajeros', 'asientos_vuelo', 'checkin_eventos'];
    $conteos = fn () => collect($tablas)->mapWithKeys(fn ($tabla) => [$tabla => DB::table($tabla)->count()])->all();
    $inicial = $conteos();
    expect($inicial)->toMatchArray(['ciudades' => 83, 'aeropuertos' => 83, 'rutas' => 402, 'ofertas' => 83, 'reservas' => 54]);

    $pares = require database_path('data/rutas_directas.php');
    $esperadas = collect($pares)->flatMap(fn ($par) => ["{$par[0]}-{$par[1]}", "{$par[1]}-{$par[0]}"]);
    $rutas = DB::table('rutas as r')
        ->join('aeropuertos as o', 'o.id', '=', 'r.aeropuerto_origen_id')
        ->join('aeropuertos as d', 'd.id', '=', 'r.aeropuerto_destino_id')
        ->selectRaw("o.codigo_iata || '-' || d.codigo_iata as clave, r.duracion_estimada, r.distancia_km")
        ->get()->keyBy('clave');
    expect($rutas->keys()->sort()->values()->all())->toBe($esperadas->sort()->values()->all())
        ->and($rutas['AMS-HAM']->duracion_estimada)->toBe(65)
        ->and($rutas['HAM-AMS']->duracion_estimada)->toBe(65)
        ->and($rutas['AMS-HAM']->distancia_km)->toBeBetween(370, 390);

    $plazas = fn () => DB::table('vuelos')->orderBy('id')->pluck('asientos_disponibles', 'codigo')->all();
    $antes = $plazas();
    expect($antes)->toHaveCount($inicial['vuelos']);
    $this->seed();
    expect($conteos())->toBe($inicial)->and($plazas())->toBe($antes);
    $this->seed(VuelosConAsientosSeeder::class);
    $conMapas = $conteos();
    expect($conMapas['asientos_vuelo'])->toBe($inicial['asientos_vuelo'] + 20 * 180);
    $this->seed(VuelosConAsientosSeeder::class);
    expect($conteos())->toBe($conMapas)->and($plazas())->toBe($antes);

    $errores = [
        'rutas sin salidas' => 'SELECT id FROM rutas WHERE NOT EXISTS (SELECT 1 FROM vuelos WHERE ruta_id = rutas.id)',
        'trayectos incoherentes' => 'SELECT v.id FROM vuelos v LEFT JOIN rutas r ON r.id = v.ruta_id
            LEFT JOIN aeropuertos o ON o.id = r.aeropuerto_origen_id LEFT JOIN aeropuertos d ON d.id = r.aeropuerto_destino_id
            WHERE r.id IS NULL OR v.origen_ciudad_id IS NOT o.ciudad_id OR v.destino_ciudad_id IS NOT d.ciudad_id
            OR r.distancia_km <= 0 OR r.duracion_estimada <= 0 OR r.duracion_estimada % 5 <> 0
            OR unixepoch(v.fecha_llegada) - unixepoch(v.fecha_salida) IS NOT r.duracion_estimada * 60
            OR v.precio_base IS NOT round(24 + r.distancia_km * 0.065, 2) OR v.precio IS NOT v.precio_base',
        // Redondear el 85 % en céntimos evita perder medio céntimo al multiplicar por 0,85 en SQLite.
        'ofertas incorrectas' => 'SELECT o.id FROM ofertas o JOIN vuelos v ON v.id = o.vuelo_id
            WHERE round(o.precio_promocional * 100) IS NOT cast((round(v.precio_base * 100) * 85 + 50) / 100 as integer) OR o.descuento <> 15
            OR o.cupo <= 0 OR o.fecha_inicio > o.fecha_fin OR o.fecha_fin >= v.fecha_salida',
        'reservas sin vuelo o con datos distintos' => 'SELECT r.id FROM reservas r LEFT JOIN vuelos v ON v.id = r.vuelo_id
            WHERE v.id IS NULL OR r.origen IS NOT v.origen OR r.destino IS NOT v.destino
            OR r.fecha_salida IS NOT v.fecha_salida OR r.fecha_llegada IS NOT v.fecha_llegada
            OR r.plazas_reservadas IS NOT (SELECT count(*) FROM reserva_pasajeros p WHERE p.reserva_id = r.id)',
        'plazas disponibles incorrectas' => "SELECT v.id FROM vuelos v LEFT JOIN reservas r ON r.vuelo_id = v.id
            AND r.estado NOT IN ('cancelada_usuario', 'cancelada_aerolinea') GROUP BY v.id
            HAVING v.asientos_disponibles IS NOT 180 - coalesce(sum(r.plazas_reservadas), 0)",
        'mapas incompletos' => 'SELECT vuelo_id FROM asientos_vuelo GROUP BY vuelo_id HAVING count(*) <> 180 OR count(DISTINCT codigo) <> 180',
        'asientos duplicados o sin marcar' => 'SELECT r.vuelo_id, p.asiento_codigo FROM reserva_pasajeros p JOIN reservas r ON r.id = p.reserva_id
            LEFT JOIN asientos_vuelo a ON a.vuelo_id = r.vuelo_id AND a.codigo = p.asiento_codigo
            WHERE p.asiento_codigo IS NOT NULL GROUP BY r.vuelo_id, p.asiento_codigo HAVING count(*) > 1 OR max(a.ocupado) IS NOT 1',
        'salidas duplicadas' => 'SELECT ruta_id, fecha_salida FROM vuelos GROUP BY ruta_id, fecha_salida HAVING count(*) > 1',
        'capacidad incorrecta' => 'SELECT id FROM tipos_aviones WHERE capacidad_pasajeros <> 180',
        'vuelos activos sin avión' => 'SELECT id FROM vuelos WHERE activo = 1 AND avion_id IS NULL',
        'referencias rotas' => 'PRAGMA foreign_key_check',
    ];
    foreach ($errores as $descripcion => $sql) {
        $this->assertSame([], DB::select($sql), $descripcion);
    }
});
