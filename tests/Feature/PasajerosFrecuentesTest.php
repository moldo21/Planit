<?php

use App\Models\LogCambio;
use App\Models\Usuario;
use App\Models\Vuelo;
use Database\Seeders\RolesSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate')->assertSuccessful();
    $this->seed([RolesSeeder::class, UsuariosSeeder::class]);
    $this->titular = Usuario::where('email', 'moldo@planit.local')->firstOrFail();
    $this->otro = Usuario::where('email', 'daniel@planit.local')->firstOrFail();
    $this->datos = ['nombre' => 'Inés', 'apellidos' => 'León', 'fecha_nacimiento' => '1992-02-03', 'pais' => 'España'];
});

test('el historial sigue al pasajero tras renombrarlo y conserva la baja', function () {
    $this->actingAs($this->titular);
    $this->get(route('pasajeros-frecuentes.create'))->assertOk();
    $this->post(route('pasajeros-frecuentes.store'), $this->datos + ['user_id' => $this->otro->id, 'favorito' => true])->assertSessionHasNoErrors();
    $p = $this->titular->pasajerosFrecuentes()->sole();
    expect($p->favorito)->toBeFalse();
    $this->get(route('pasajeros-frecuentes.edit', $p))->assertOk()->assertSee('value="1992-02-03"', false);
    $this->put(route('pasajeros-frecuentes.update', $p), ['nombre' => 'Alba'] + $this->datos)->assertSessionHasNoErrors();
    $this->post(route('pasajeros-frecuentes.store'), $this->datos)->assertSessionHasNoErrors();
    $this->post(route('pasajeros-frecuentes.toggle-favorito', $p))->assertRedirect();
    $historial = $this->get(route('pasajeros-frecuentes.show', $p))->assertOk()->assertSee('Alba')->viewData('historial');
    expect($historial->pluck('accion')->all())->toBe(['UPDATE', 'UPDATE', 'INSERT'])
        ->and($historial->first()->usuario->is($this->titular))->toBeTrue();
    $this->delete(route('pasajeros-frecuentes.destroy', $p))->assertRedirect();
    expect(LogCambio::where('registro_id', $p->id)->where('accion', 'DELETE')->count())->toBe(1);
});

test('valida duplicados por cuenta y conserva los errores del modal', function () {
    $this->actingAs($this->titular);
    $this->otro->pasajerosFrecuentes()->create($this->datos);
    $this->post(route('pasajeros-frecuentes.store'), $this->datos)->assertSessionHasNoErrors();
    $this->post(route('pasajeros-frecuentes.store'), ['nombre' => 'INÉS'] + $this->datos)->assertSessionHasErrors('duplicado');
    $p = $this->titular->pasajerosFrecuentes()->create(['nombre' => 'Julia'] + $this->datos);
    $this->put(route('pasajeros-frecuentes.update', $p), $this->datos)->assertRedirect(route('pasajeros-frecuentes.index'))
        ->assertSessionHasErrorsIn('pasajero_edit', 'duplicado')->assertSessionHas('edit_modal_id', $p->id);
    $this->put(route('pasajeros-frecuentes.update', $p), ['fecha_nacimiento' => today()->toDateString()])
        ->assertSessionHasErrorsIn('pasajero_edit', ['nombre', 'apellidos', 'fecha_nacimiento']);
    $this->put(route('pasajeros-frecuentes.update', $p), ['nombre' => 'Julia'] + $this->datos)->assertSessionHasNoErrors();
});

test('cada cuenta solo puede consultar y modificar sus propios pasajeros', function () {
    $this->actingAs($this->titular);
    $p = $this->otro->pasajerosFrecuentes()->create($this->datos);
    $this->get(route('pasajeros-frecuentes.show', $p))->assertNotFound();
    $this->get(route('pasajeros-frecuentes.edit', $p))->assertNotFound();
    $this->put(route('pasajeros-frecuentes.update', $p), [])->assertNotFound();
    $this->post(route('pasajeros-frecuentes.toggle-favorito', $p))->assertNotFound();
    $this->delete(route('pasajeros-frecuentes.destroy', $p))->assertNotFound();
    expect($p->fresh()->favorito)->toBeFalse();
});

test('combina filtros de apellido, país, edad y favoritos sin mezclar cuentas', function () {
    $this->actingAs($this->titular);
    $this->otro->pasajerosFrecuentes()->create($this->datos);
    $this->titular->pasajerosFrecuentes()->create($this->datos);
    $this->titular->pasajerosFrecuentes()->create(['nombre' => 'Zoe', 'favorito' => true, 'fecha_nacimiento' => today()->subYears(2)] + $this->datos);
    $listar = fn ($filtros) => $this->get(route('pasajeros-frecuentes.index', $filtros))->assertOk()->viewData('pasajeros')->pluck('nombre')->all();
    expect($listar(['nombre' => 'Le', 'pais' => 'España', 'favorito' => '0']))->toBe(['Inés'])
        ->and($listar(['tipo_pasajero' => 'nino', 'favorito' => '1']))->toBe(['Zoe'])
        ->and($listar(['orden' => 'favorito']))->toBe(['Zoe', 'Inés'])
        ->and($listar(['tipo_pasajero' => 'bebe']))->toBe([]);
});

test('la compra agrupa según el cumpleaños en la vuelta y admite los datos al reanudar', function () {
    $this->travelTo(today()->setDate(2026, 6, 1));
    $vuelo = fn ($origen, $destino, $dias) => Vuelo::create([
        ...trayectoPrueba($origen, $destino), 'origen' => $origen, 'destino' => $destino, 'precio_base' => 100,
        'fecha_salida' => now()->addDays($dias), 'fecha_llegada' => now()->addDays($dias)->addHours(3), 'asientos_disponibles' => 20,
    ]);
    $ida = $vuelo('Madrid', 'Roma', 2);
    $vuelta = $vuelo('Roma', 'Madrid', 5);
    $url = route('flight.passengers', [
        'tipo_viaje' => 'ida_vuelta', 'vuelo_ida_id' => $ida->id, 'vuelo_vuelta_id' => $vuelta->id,
        'plan_ida' => 'PLANIT EASY', 'plan_vuelta' => 'PLANIT EASY', 'adultos' => 1, 'menores' => 1, 'infantes' => 1,
    ]);
    foreach (['Alba' => '1990-01-01', 'Zoe' => '2010-06-06', 'Luis' => '2024-06-06', 'Eva' => '2024-06-07'] as $nombre => $fecha) {
        $this->titular->pasajerosFrecuentes()->create(['nombre' => $nombre, 'fecha_nacimiento' => $fecha, 'favorito' => $nombre === 'Zoe'] + $this->datos);
    }
    $this->get($url)->assertOk()->assertViewHas('pasajerosFrecuentesPorTipo', ['adultos' => [], 'menores' => [], 'infantes' => []]);
    $this->actingAs($this->titular);
    $grupos = $this->get($url)->assertOk()->viewData('pasajerosFrecuentesPorTipo');
    expect(array_column($grupos['adultos'], 'nombre'))->toBe(['Zoe', 'Alba'])
        ->and(array_column($grupos['menores'], 'nombre'))->toBe(['Luis'])
        ->and(array_column($grupos['infantes'], 'nombre'))->toBe(['Eva'])
        ->and(array_keys($grupos['adultos'][0]))->toBe(['id', 'nombre', 'apellidos', 'fecha_nacimiento']);
    $this->get(route('flight.passengers'))->assertOk()->assertViewHas('pasajerosFrecuentesPorTipo', $grupos);
    $this->post('/pasajeros', ['correo_contacto' => $this->titular->email,
        'adultos' => [$grupos['adultos'][0]], 'menores' => $grupos['menores'], 'infantes' => $grupos['infantes']])
        ->assertSessionHasNoErrors()->assertRedirect(route('flight.baggage'));
});

test('la migración reconoce altas antiguas y cambios por ID sin confundir nombres parecidos', function () {
    $migracion = require database_path('migrations/2026_10_15_150200_add_registro_id_to_logs_cambios.php');
    $this->freezeTime();
    $migracion->down();
    $p = $this->titular->pasajerosFrecuentes()->create($this->datos);
    foreach (['Nuevo pasajero: Inés León', 'Nuevo pasajero: Inés León Gil', "Actualizado pasajero ID {$p->id}: Otro nombre", 'Seeder PF: INSERT pasajero Inés León Gil tipo=adulto'] as $texto) {
        LogCambio::create(['user_id' => $this->titular->id, 'tabla_afectada' => 'pasajeros_frecuentes',
            'accion' => str_starts_with($texto, 'Actualizado') ? 'UPDATE' : 'INSERT', 'descripcion' => $texto]);
    }
    $migracion->up();
    expect($p->historial()->pluck('accion')->all())->toBe(['UPDATE', 'INSERT']);
});

test('si falla la auditoría se revierte también el alta', function () {
    Illuminate\Support\Facades\Schema::drop('logs_cambios');
    expect(fn () => app(App\Services\PasajeroFrecuenteService::class)->crear($this->titular, $this->datos))
        ->toThrow(Illuminate\Database\QueryException::class);
    expect($this->titular->pasajerosFrecuentes()->exists())->toBeFalse();
});
