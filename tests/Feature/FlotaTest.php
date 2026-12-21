<?php

use App\Models\Avion;
use App\Models\EstadoVuelo;
use App\Models\Ruta;
use App\Models\Usuario;
use App\Models\Vuelo;
use App\Services\AsignacionAvionService;
use App\Services\EstadoVueloService;
use App\Services\SimulacionVuelosService;
use Database\Seeders\FlotaSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->travelTo(today()->setTime(8, 0));
    $this->artisan('migrate')->assertSuccessful();
    $this->seed([RolesSeeder::class, UsuariosSeeder::class]);
    $this->linea = DB::table('aerolineas')->insertGetId(['nombre' => 'Planit', 'codigo_iata' => 'PT']);
    $ida = trayectoPrueba('Madrid', 'Barcelona', $this->linea);
    trayectoPrueba('Barcelona', 'Madrid', $this->linea);
    trayectoPrueba('Valencia', 'Madrid', $this->linea);
    foreach (['programado', 'embarcando', 'retrasado', 'en_vuelo', 'aterrizado', 'cancelado'] as $codigo) {
        EstadoVuelo::create(['codigo' => $codigo, 'descripcion' => $codigo]);
    }
    $this->seed(FlotaSeeder::class);
    $this->avion = Avion::where('estado', 'activo')->firstOrFail();
    Avion::where('id', '!=', $this->avion->id)->where('estado', 'activo')->update(['estado' => 'mantenimiento']);
    $this->flota = app(AsignacionAvionService::class);
    $this->admin = Usuario::where('email', 'admin@planit.local')->firstOrFail();
    $this->super = Usuario::where('email', 'superadmin@planit.local')->firstOrFail();
    $this->datos = [
        'origen_ciudad_id' => 1, 'destino_ciudad_id' => 2, 'precio' => 90, 'asientos_disponibles' => 180,
        'fecha_salida' => today()->setTime(10, 0)->format('Y-m-d\TH:i'),
        'fecha_llegada' => today()->setTime(11, 0)->format('Y-m-d\TH:i'), 'activo' => 1,
    ];
    $this->ida = Vuelo::create($this->datos + $ida + [
        'origen' => 'Madrid', 'destino' => 'Barcelona', 'precio_base' => 90, 'aerolinea_id' => $this->linea,
        'estado_id' => EstadoVuelo::where('codigo', 'programado')->value('id'), 'avion_id' => $this->avion->id,
    ]);
    $this->vuelta = [
        'origen_ciudad_id' => 2, 'destino_ciudad_id' => 1,
        'fecha_salida' => today()->setTime(11, 45)->format('Y-m-d\TH:i'),
        'fecha_llegada' => today()->setTime(13, 0)->format('Y-m-d\TH:i'),
    ] + $this->datos;
});

test('disponibilidad y asignación automática respetan la escala y el aeropuerto', function (int $minutos, int $origen, bool $posible) {
    $datos = ['fecha_salida' => today()->setTime(11, 0)->addMinutes($minutos)->format('Y-m-d\TH:i'), 'origen_ciudad_id' => $origen] + $this->vuelta;
    $this->actingAs($this->admin)->getJson(route('admin.flota.disponibles', $datos))->assertOk()->assertJsonCount((int) $posible);
    $respuesta = $this->post(route('admin.vuelos.store'), $datos)->assertSessionHasNoErrors();
    $nuevo = Vuelo::latest('id')->firstOrFail();
    expect($nuevo->avion_id)->toBe($posible ? $this->avion->id : null);
    if (! $posible) {
        $respuesta->assertSessionHas('vuelo_pendiente', $nuevo->id);
        $this->get('/admin/vuelos?sin_avion=1')->assertOk()->assertSeeText('Sin avión asignado')->assertDontSeeText($this->avion->matricula);
    }
})->with([[-15, 2, false], [44, 2, false], [45, 2, true], [60, 3, false]]);

test('la asignación manual comprueba también la siguiente salida y revierte conflictos', function () {
    $this->actingAs($this->admin);
    $datos = ['avion_id' => $this->avion->id] + $this->vuelta;
    $this->post(route('admin.vuelos.store'), $datos)->assertSessionHasNoErrors();
    expect(Vuelo::latest('id')->first()->avion_id)->toBe($this->avion->id);
    $edicion = ['avion_id' => $this->avion->id, 'fecha_llegada' => today()->setTime(11, 1)->format('Y-m-d\TH:i')] + $this->datos;
    $this->getJson(route('admin.flota.disponibles', ['vuelo_id' => $this->ida->id] + $edicion))->assertOk()->assertJsonCount(0);
    $this->put(route('admin.vuelos.update', $this->ida), $edicion)->assertSessionHasErrors('avion_id');
    expect($this->ida->refresh()->fecha_llegada->format('H:i'))->toBe('11:00');
});

test('una demora impide la conexión y cancelar libera el avión', function () {
    $this->actingAs($this->admin)->post(route('admin.vuelos.store'), $this->vuelta)->assertSessionHasNoErrors();
    $vuelta = Vuelo::latest('id')->first();
    $estados = app(EstadoVueloService::class);
    $estados->cambiar($this->ida, ['estado' => 'retrasado', 'hora_salida_estimada' => today()->setTime(10, 30), 'hora_llegada_estimada' => today()->setTime(11, 30)]);
    expect($vuelta->refresh()->avion_id)->toBeNull();
    $estados->cambiar($this->ida, ['estado' => 'cancelado', 'motivo_cancelacion' => 'Niebla']);
    expect($this->ida->refresh()->avion_id)->toBeNull()->and($vuelta->refresh()->avion_id)->toBe($this->avion->id);
});

test('solo superadmin retira aviones y la flota busca sustituto', function (bool $sustituto) {
    $otro = Avion::where('estado', 'mantenimiento')->firstOrFail();
    if ($sustituto) {
        $otro->update(['estado' => 'activo']);
    }
    $url = route('admin.flota.estado', $this->avion);
    $this->actingAs(Usuario::where('email', 'moldo@planit.local')->firstOrFail());
    $this->get('/admin/flota')->assertForbidden();
    $this->getJson(route('admin.flota.disponibles', $this->datos))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.flota.show', $this->avion))->assertOk()->assertDontSee('Actualizar estado');
    $this->patch($url, ['estado' => 'mantenimiento'])->assertForbidden();
    $this->actingAs($this->super)->patch($url, ['estado' => 'mantenimiento'])->assertSessionHasNoErrors()->assertSessionHas('pendientes', $sustituto ? 0 : 1);
    expect($this->ida->refresh()->avion_id)->toBe($sustituto ? $otro->id : null);
    $this->post(route('admin.vuelos.store'), ['avion_id' => $this->avion->id] + $this->vuelta)->assertSessionHasErrors('avion_id');
    $this->assertDatabaseCount('vuelos', 1);
    $this->patch($url, ['estado' => 'activo'])->assertSessionHasNoErrors();
    expect($this->ida->refresh()->avion_id)->not->toBeNull();
})->with([true, false]);

test('el simulador no despega sin avión activo', function (string $estado) {
    $this->avion->update(['estado' => $estado]);
    $this->travelTo(today()->setTime(10, 10));
    app(SimulacionVuelosService::class)->actualizar();
    expect($this->ida->refresh()->hora_salida_real)->toBeNull();
})->with(['mantenimiento', 'fuera_de_servicio']);

test('no se retira en vuelo y el historial se conserva al aterrizar', function () {
    $this->travelTo(today()->setTime(10, 10));
    app(SimulacionVuelosService::class)->actualizar();
    $url = route('admin.flota.estado', $this->avion);
    $this->actingAs($this->super)->patch($url, ['estado' => 'fuera_de_servicio'])->assertSessionHasErrors('estado');
    expect($this->avion->refresh()->estado)->toBe('activo');
    $this->travelTo(today()->setTime(11, 10));
    app(SimulacionVuelosService::class)->actualizar();
    $this->patch($url, ['estado' => 'fuera_de_servicio'])->assertSessionHasNoErrors();
    expect($this->ida->refresh()->avion_id)->toBe($this->avion->id);
    $this->get(route('admin.flota.show', $this->avion))->assertOk()->assertSeeText('Barcelona')->assertViewHas('historial', fn ($lista) => $lista->total() === 1);
});

test('el panel muestra flota, ocupación y formularios en el idioma seleccionado', function (string $idioma) {
    $en = $idioma === 'en';
    $this->actingAs($this->super)->withCookie('planit_locale', $idioma);
    $this->get('/admin/flota?estado=activo&buscar='.$this->avion->matricula)->assertOk()->assertSeeText($en ? 'Registration or model' : 'Matrícula o modelo')->assertViewHas('aviones', fn ($lista) => $lista->total() === 1);
    $this->get(route('admin.flota.show', $this->avion))->assertOk()->assertSeeText($en ? 'Update status' : 'Actualizar estado')->assertSeeText($en ? 'Upcoming flights' : 'Próximos vuelos');
    $this->get('/admin/vuelos')->assertOk()->assertSeeText($en ? 'Occupancy' : 'Ocupación')->assertSeeText('0/180');
    foreach ([route('admin.vuelos.create'), route('admin.vuelos.edit', $this->ida)] as $url) {
        $this->get($url)->assertOk()->assertSeeText($en ? 'Automatic assignment' : 'Asignación automática')->assertSee('js/admin-aviones.js');
    }
    $this->get(route('admin.vuelos.operaciones', $this->ida))->assertOk()->assertSeeText($this->avion->matricula);
})->with(['es', 'en']);


test('administración resuelve la ruta por sentido y descarta identificadores enviados', function () {
    $this->actingAs($this->admin);
    $this->post(route('admin.vuelos.store'), ['ruta_id' => $this->ida->ruta_id] + $this->vuelta)
        ->assertSessionHasNoErrors();
    $vuelo = Vuelo::query()->latest('id')->firstOrFail();
    expect($vuelo->ruta->aeropuertoOrigen->codigo_iata)->toBe('BCN')
        ->and($vuelo->ruta->aeropuertoDestino->codigo_iata)->toBe('MAD');
    $this->put(route('admin.vuelos.update', $vuelo), ['origen_ciudad_id' => 3] + $this->vuelta)
        ->assertSessionHasNoErrors();
    expect($vuelo->refresh()->ruta->aeropuertoOrigen->codigo_iata)->toBe('VLC')
        ->and($vuelo->origen)->toBe('Valencia');
});

test('una conexión inexistente o inactiva no permite asignar avión ni guardar vuelos', function () {
    $this->actingAs($this->admin);
    $datos = ['destino_ciudad_id' => 3] + $this->datos;
    $this->post(route('admin.vuelos.store'), $datos)->assertSessionHasErrors('destino_ciudad_id');
    $this->put(route('admin.vuelos.update', $this->ida), $datos)->assertSessionHasErrors('destino_ciudad_id');
    $this->getJson(route('admin.flota.disponibles', $datos))->assertUnprocessable();
    $this->ida->ruta->update(['estado' => false]);
    $this->post(route('admin.vuelos.store'), $this->datos)->assertSessionHasErrors('destino_ciudad_id');
    $this->assertDatabaseCount('vuelos', 1);
    expect($this->ida->refresh()->destino)->toBe('Barcelona');
});

test('una reserva confirmada impide cambiar el trayecto aunque la nueva ruta sea válida', function () {
    DB::table('reservas')->insert([
        'localizador' => 'FIJA01', 'vuelo_id' => $this->ida->id, 'estado' => 'confirmada',
        'origen' => $this->ida->origen, 'destino' => $this->ida->destino,
        'fecha_salida' => $this->ida->fecha_salida, 'fecha_llegada' => $this->ida->fecha_llegada,
        'email_contacto' => 'demo@example.test',
    ]);
    $this->actingAs($this->admin)->put(route('admin.vuelos.update', $this->ida), $this->vuelta)
        ->assertSessionHasErrors('origen_ciudad_id');
    expect($this->ida->refresh()->ruta->aeropuertoOrigen->codigo_iata)->toBe('MAD');
});


test('solo superadmin gestiona conexiones y el panel conserva los dos sentidos por separado', function () {
    $datos = ['aeropuerto_origen_id' => 1, 'aeropuerto_destino_id' => 3];
    $this->actingAs(Usuario::where('email', 'moldo@planit.local')->firstOrFail())
        ->get(route('admin.rutas.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.rutas.index'))->assertOk()->assertDontSeeText('Nueva ruta directa');
    $this->post(route('admin.rutas.store'), $datos)->assertForbidden();
    $this->patch(route('admin.rutas.estado', $this->ida->ruta), ['estado' => 0])->assertForbidden();
    $this->actingAs($this->super)->post(route('admin.rutas.store'), $datos)->assertSessionHasNoErrors();
    $ruta = Ruta::query()->where($datos)->firstOrFail();
    expect($ruta->estado)->toBeTrue()->and($ruta->duracion_estimada)->toBeGreaterThan(0)
        ->and((float) $ruta->distancia_km)->toBeGreaterThan(0);
    $this->post(route('admin.rutas.store'), $datos)->assertSessionHasErrors('aeropuerto_destino_id');
    $this->post(route('admin.rutas.store'), ['aeropuerto_destino_id' => 1] + $datos)->assertSessionHasErrors('aeropuerto_destino_id');
    $this->assertDatabaseCount('rutas', 4);
    $this->patch(route('admin.rutas.estado', $ruta), ['estado' => 0])->assertSessionHasNoErrors();
    $this->get('/admin/rutas?origen=MAD&destino=VLC&estado=0')->assertOk()
        ->assertViewHas('rutas', fn ($lista) => $lista->total() === 1 && $lista->first()->is($ruta));
    expect(Ruta::query()->where('aeropuerto_origen_id', 3)->firstOrFail()->estado)->toBeTrue();
    $this->patch(route('admin.rutas.estado', $ruta), ['estado' => 1])->assertSessionHasNoErrors();
    expect($ruta->refresh()->estado)->toBeTrue();
});

test('la ruta determina la llegada al crear, editar y cambiar horarios incluso al pasar de año', function () {
    $this->ida->ruta->update(['duracion_estimada' => 65, 'distancia_km' => 480]);
    $salida = today()->endOfYear()->setTime(23, 30);
    $datos = ['fecha_salida' => $salida->format('Y-m-d\TH:i'), 'fecha_llegada' => $salida->copy()->addHours(5)->format('Y-m-d\TH:i')] + $this->datos;
    $this->actingAs($this->admin)->post(route('admin.vuelos.store'), $datos)->assertSessionHasNoErrors();
    $vuelo = Vuelo::query()->latest('id')->firstOrFail();
    expect($vuelo->fecha_llegada->format('m-d H:i'))->toBe('01-01 00:35')
        ->and($vuelo->hora_llegada_programada->equalTo($vuelo->fecha_llegada))->toBeTrue()
        ->and($vuelo->asientos_disponibles)->toBe(180);
    unset($datos['fecha_llegada']);
    $datos['fecha_salida'] = $salida->copy()->subHour()->format('Y-m-d\TH:i');
    $this->put(route('admin.vuelos.update', $vuelo), $datos)->assertSessionHasNoErrors();
    expect($vuelo->refresh()->fecha_llegada->format('H:i'))->toBe('23:35');
    $this->patch(route('admin.vuelos.horarios', $vuelo), ['hora_salida_programada' => $salida->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
    expect($vuelo->refresh()->fecha_llegada->format('m-d H:i'))->toBe('01-01 00:35');
});

test('las fichas enlazan la ruta exacta y las rutas inactivas se conservan solo en edición', function (string $idioma) {
    $ruta = $this->ida->ruta;
    $ruta->update(['estado' => false, 'distancia_km' => 480, 'duracion_estimada' => 65]);
    $this->actingAs($this->super)->withCookie('planit_locale', $idioma);
    $url = route('admin.rutas.index', ['ruta_id' => $ruta->id]);
    $this->get(route('admin.vuelos.index'))->assertOk()->assertSee($url)->assertSeeText('480 km')
        ->assertSeeText($idioma === 'en' ? 'Inactive route' : 'Ruta inactiva');
    $this->get($url)->assertOk()->assertSeeText($idioma === 'en' ? 'New direct route' : 'Nueva ruta directa')
        ->assertViewHas('rutas', fn ($lista) => $lista->total() === 1 && $lista->first()->is($ruta));
    $this->get(route('admin.vuelos.create'))->assertOk()->assertViewHas('opciones', fn ($datos) => ! isset($datos[1]['destinos'][2]));
    $this->get(route('admin.vuelos.edit', $this->ida))->assertOk()->assertViewHas('opciones', fn ($datos) => $datos[1]['destinos'][2]['activa'] === false);
    $this->put(route('admin.vuelos.update', $this->ida), ['precio' => 99] + $this->datos)->assertSessionHasNoErrors();
    expect($this->ida->refresh()->fecha_llegada->format('H:i'))->toBe('11:00');
})->with(['es', 'en']);
