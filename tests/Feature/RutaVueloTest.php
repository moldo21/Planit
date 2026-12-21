<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate')->assertSuccessful();
    $this->migracion = require database_path('migrations/2026_10_15_150100_require_flight_route.php');
    $this->trayecto = trayectoPrueba('Madrid', 'Barcelona');
    $this->datos = ['fecha_salida' => now()->addDay(), 'origen' => 'Madrid', 'destino' => 'Barcelona'];
});

test('la base exige ruta y evita alterar los extremos de un vuelo', function () {
    $columna = collect(Schema::getColumns('vuelos'))->firstWhere('name', 'ruta_id');
    expect($columna['nullable'])->toBeFalse();
    $id = DB::table('vuelos')->insertGetId($this->datos + $this->trayecto);
    $ruta = $this->trayecto['ruta_id'];
    $otra = trayectoPrueba('Madrid', 'Roma');
    expect(fn () => DB::table('vuelos')->insert($this->datos))->toThrow(QueryException::class);
    expect(fn () => DB::table('vuelos')->where('id', $id)->update(['ruta_id' => $otra['ruta_id']]))->toThrow(QueryException::class);
    expect(fn () => DB::table('rutas')->where('id', $ruta)->delete())->toThrow(QueryException::class);
    expect(fn () => DB::table('rutas')->where('id', $ruta)->update(['aeropuerto_destino_id' => 3]))->toThrow(QueryException::class);
    expect(fn () => DB::table('aeropuertos')->where('codigo_iata', 'BCN')->update(['ciudad_id' => null]))->toThrow(QueryException::class);
    expect(fn () => DB::table('ciudades')->where('codigo_iata', 'BCN')->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('vuelos', ['id' => $id, 'ruta_id' => $ruta]);
});

test('migrar y revertir preserva reservas y reutiliza rutas históricas en el sentido correcto', function () {
    $this->migracion->down();
    $id = DB::table('vuelos')->insertGetId($this->datos);
    DB::table('reservas')->insert($this->datos + [
        'vuelo_id' => $id, 'email_contacto' => 'demo@example.test', 'localizador' => 'ANT001', 'fecha_llegada' => now()->addHours(26),
    ]);
    $vuelta = DB::table('vuelos')->insertGetId(['origen' => 'Barcelona', 'destino' => 'Madrid'] + $this->datos);
    $this->migracion->up();
    $this->assertDatabaseHas('vuelos', ['id' => $id] + $this->trayecto);
    $this->assertDatabaseHas('rutas', ['aeropuerto_origen_id' => 2, 'aeropuerto_destino_id' => 1, 'estado' => true]);
    $this->assertDatabaseHas('vuelos', ['id' => $vuelta, 'origen_ciudad_id' => 2, 'destino_ciudad_id' => 1]);
    $this->assertDatabaseHas('reservas', ['localizador' => 'ANT001', 'vuelo_id' => $id]);
    $this->migracion->down();
    DB::table('rutas')->where('id', $this->trayecto['ruta_id'])->delete();
    $this->assertDatabaseHas('vuelos', ['id' => $id, 'ruta_id' => null]);
    $this->assertDatabaseHas('reservas', ['localizador' => 'ANT001', 'vuelo_id' => $id]);
    expect(DB::select('PRAGMA foreign_key_check'))->toBeEmpty();
});

test('se conservan inactivas las rutas históricas fuera de la red', function () {
    $this->migracion->down();
    trayectoPrueba('Madrid', 'Valencia');
    trayectoPrueba('Madrid', 'Roma');
    $id = DB::table('vuelos')->insertGetId(['origen' => 'Valencia', 'destino' => 'Roma'] + $this->datos);
    $this->migracion->up();
    $ruta = DB::table('vuelos')->where('id', $id)->value('ruta_id');
    $this->assertDatabaseHas('rutas', ['id' => $ruta, 'estado' => false]);
});

test('una ciudad ambigua revierte todas las vinculaciones sin borrar vuelos', function () {
    $this->migracion->down();
    $primero = DB::table('vuelos')->insertGetId(['origen' => 'Barcelona', 'destino' => 'Roma'] + $this->datos);
    trayectoPrueba('Madrid', 'Roma');
    DB::table('aeropuertos')->insert(['codigo_iata' => 'XXX', 'nombre' => 'Segundo', 'ciudad' => 'Madrid', 'pais' => 'España', 'ciudad_id' => 1]);
    $id = DB::table('vuelos')->insertGetId($this->datos);
    expect(fn () => $this->migracion->up())->toThrow(RuntimeException::class, "Vuelo {$id}:");
    $this->assertDatabaseCount('vuelos', 2);
    $this->assertDatabaseCount('rutas', 2);
    $this->assertDatabaseHas('vuelos', ['id' => $primero, 'ruta_id' => null]);
    $this->assertDatabaseHas('vuelos', ['id' => $id, 'ruta_id' => null]);
});
