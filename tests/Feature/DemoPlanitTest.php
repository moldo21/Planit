<?php

use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Vuelo;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--seed' => true])->assertSuccessful();
});

test('la demo ofrece viajes, check-in y tarjetas en ambos idiomas', function () {
    config(['planit.demo' => false]);
    $this->get('/login')->assertOk()->assertDontSee('Probar la demo como Moldo');
    config(['planit.demo' => true]);
    $this->get('/login')->assertOk()->assertSee('Probar la demo como Moldo');
    $this->post('/login', ['email' => 'moldo@planit.local', 'password' => 'Usuario123', 'demo' => '1'])
        ->assertRedirect(route('mis-reservas.index'));
    $this->get(route('mis-reservas.index'))->assertOk()->assertSee('MOL001')->assertSee('MOL002');
    $this->get(route('area-personal'))->assertOk();
    $this->get(route('pasajeros-frecuentes.index'))->assertOk();
    $pendiente = Reserva::where('localizador', 'MOL002')->firstOrFail();
    $this->get(route('checkin.show', $pendiente))->assertOk();
    $datos = [];
    foreach ($pendiente->pasajeros as $pasajero) {
        $datos["pasajero_{$pasajero->id}"] = [
            'nombre' => $pasajero->nombre, 'apellidos' => $pasajero->apellidos,
            'fecha_nacimiento' => '1990-06-10', 'tipo_documento' => 'PASAPORTE',
            'numero_documento' => 'AB' . (100000 + $pasajero->id), 'equipaje_extra' => 0,
        ];
    }
    $plazasAntes = Vuelo::findOrFail($pendiente->vuelo_id)->asientos_disponibles;
    $this->post(route('checkin.store', $pendiente), $datos)->assertSessionHasNoErrors()->assertRedirect();
    expect(Vuelo::findOrFail($pendiente->vuelo_id)->asientos_disponibles)->toBe($plazasAntes);
    expect($pendiente->refresh()->tarjetas_emitidas)->toBeTrue();
    $emitida = Reserva::where('localizador', 'MOL001')->firstOrFail();
    $this->post('/idioma/en')->assertCookie('planit_locale', 'en');
    foreach (['es' => 'Tarjeta de embarque', 'en' => 'Boarding pass'] as $idioma => $titulo) {
        $this->withCookie('planit_locale', $idioma)->get(route('checkin.tarjetas', $emitida))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-', false);
        $this->view('boarding-passes', ['reserva' => $emitida, 'pasajeros' => $emitida->pasajeros])->assertSee($titulo);
    }
    $this->post('/logout')->assertRedirect();
    $this->assertGuest();
});

test('el catálogo permite completar la compra de ida y vuelta como invitado', function () {
    $this->get('/destinos')->assertOk();
    $this->get('/estado-vuelos')->assertOk();
    $this->get('/mis-viajes')->assertOk();
    $this->get(route('mis-viajes.index', ['localizador' => 'MVIDAN01', 'email_contacto' => 'daniel@planit.local']))
        ->assertOk()->assertSee('MVIDAN01')->assertSee('Cancelar reserva');
    $ida = Vuelo::query()->enVenta()->where('asientos_disponibles', '>', 0)
        ->where('fecha_salida', '>', now()->addDay())
        ->whereExists(function ($query) {
            $query->from('vuelos as regreso')->whereColumn('regreso.origen', 'vuelos.destino')
                ->whereColumn('regreso.destino', 'vuelos.origen')->whereColumn('regreso.fecha_salida', '>', 'vuelos.fecha_llegada');
        })->firstOrFail();
    $vuelta = Vuelo::query()->enVenta()->where('asientos_disponibles', '>', 0)
        ->where('origen', $ida->destino)->where('destino', $ida->origen)
        ->where('fecha_salida', '>', $ida->fecha_llegada)->firstOrFail();
    $busqueda = [
        'origen' => $ida->origen, 'destino' => $ida->destino, 'tipo_viaje' => 'ida_vuelta',
        'fecha_ida' => $ida->fecha_salida->toDateString(), 'fecha_vuelta' => $vuelta->fecha_salida->toDateString(),
        'adultos' => 1, 'menores' => 0, 'infantes' => 0, 'zona' => 'all',
    ];
    $this->get(route('flight.results', $busqueda))->assertOk();
    $this->get(route('flight.passengers', $busqueda + [
        'vuelo_ida_id' => $ida->id, 'vuelo_vuelta_id' => $vuelta->id,
        'plan_ida' => 'PLANIT EASY', 'plan_vuelta' => 'PLANIT COMFORT',
        'precio_ida' => $ida->precio_base, 'precio_vuelta' => $vuelta->precio_base + 70,
    ]))->assertOk();
    $this->post('/pasajeros', [
        'correo_contacto' => 'viaje@example.test',
        'adultos' => [['nombre' => 'Alex', 'apellidos' => 'Santos', 'fecha_nacimiento' => '1990-06-10']],
    ])->assertSessionHasNoErrors()->assertRedirect(route('flight.baggage'));
    $this->get('/equipajes')->assertOk();
    $this->post('/equipajes', ['equipajes' => ['adulto_0' => ['ida' => [20 => 1]]]])->assertRedirect(route('flight.summary'));
    $resumenId = $this->get('/resumen')->assertOk()->viewData('resumenId');
    $this->postJson('/pago', ['resumen_id' => $resumenId])->assertOk()->assertJsonPath('success', true);
    $this->get('/compra-completada')->assertOk();
    $reservas = Reserva::where('email_contacto', 'viaje@example.test')->get();
    expect($reservas)->toHaveCount(2);
    foreach ($reservas as $reserva) {
        $this->assertDatabaseHas('pagos', ['reserva_id' => $reserva->id]);
        $this->assertDatabaseHas('reserva_pasajeros', ['reserva_id' => $reserva->id, 'nombre' => 'Alex']);
    }
    $this->assertDatabaseHas('equipajes', ['vuelo_id' => $ida->id, 'peso' => '20']);
});

test('los paneles de gestión presentan los datos sembrados', function () {
    $this->actingAs(Usuario::where('email', 'admin@planit.local')->firstOrFail());
    $this->get(route('admin.vuelos.index'))->assertOk();
    $this->get(route('admin.reservas.index'))->assertOk();
    $this->actingAs(Usuario::where('email', 'superadmin@planit.local')->firstOrFail());
    $this->get(route('superadmin.usuarios.index'))->assertOk();
});

test('Moldo puede gestionar un pasajero frecuente y cancelar una reserva', function () {
    $this->actingAs(Usuario::where('email', 'moldo@planit.local')->firstOrFail());
    $datos = ['nombre' => 'Alba', 'apellidos' => 'Del Valle', 'fecha_nacimiento' => '1992-02-03', 'pais' => 'España'];
    $this->post(route('pasajeros-frecuentes.store'), $datos)->assertSessionHasNoErrors()->assertRedirect();
    $id = DB::table('pasajeros_frecuentes')->where('apellidos', 'Del Valle')->value('id');
    expect($id)->not->toBeNull();
    $this->get(route('pasajeros-frecuentes.show', $id))->assertOk();
    $this->post(route('pasajeros-frecuentes.toggle-favorito', $id))->assertRedirect();
    $this->assertDatabaseHas('pasajeros_frecuentes', ['id' => $id, 'favorito' => 1]);
    $datos['nombre'] = 'Laura';
    $this->put(route('pasajeros-frecuentes.update', $id), $datos)->assertSessionHasNoErrors()->assertRedirect();
    $this->assertDatabaseHas('pasajeros_frecuentes', ['id' => $id, 'nombre' => 'Laura']);
    $this->delete(route('pasajeros-frecuentes.destroy', $id))->assertRedirect();
    $this->assertDatabaseMissing('pasajeros_frecuentes', ['id' => $id]);
    $reserva = Reserva::where('localizador', 'MOL003')->firstOrFail();
    $this->put(route('mis-reservas.cancelar', $reserva), ['motivo' => 'Cambio de planes'])->assertSessionHasNoErrors();
    expect($reserva->refresh()->estado)->toBe('cancelada_usuario');
    $this->assertDatabaseHas('reembolsos', ['reserva_id' => $reserva->id]);
});

test('Swagger utiliza el servidor de la demo', function () {
    $archivo = $this->get('/swagger.json')->assertOk()->getFile();
    $api = json_decode($archivo->getContent(), true, flags: JSON_THROW_ON_ERROR);
    expect($api['servers'][0]['url'])->toBe('/');
});

test('el detalle administrativo separa el historial de los importes cobrados', function (string $rol, string $idioma) {
    $reserva = Reserva::where('localizador', 'MOL002')->firstOrFail();
    $url = route('admin.reservas.show', $reserva);
    $ingles = $idioma === 'en';
    $this->actingAs(Usuario::where('email', $rol.'@planit.local')->firstOrFail())
        ->withCookie('planit_locale', $idioma);

    $detalle = $this->get($url)->assertOk()
        ->assertSee($ingles ? 'No payments recorded for this booking.' : 'No hay pagos registrados para esta reserva.');
    expect($detalle->getContent())->toContain(route('admin.reservas.index'));
    expect(str_contains($detalle->getContent(), route('admin.reservas.edit', $reserva)))->toBe($rol === 'superadmin');

    $reserva->pagos()->create(['estado' => 'fallido', 'metodo' => 'tarjeta', 'cantidad' => 999]);
    $reserva->pagos()->create(['estado' => 'pendiente', 'metodo' => 'paypal', 'cantidad' => 50]);
    $this->get($url)->assertOk()->assertSeeTextInOrder([
        $ingles ? 'Total paid' : 'Total pagado', $ingles ? '€0.00' : '0,00 €',
        $ingles ? 'Payment history' : 'Historial de pagos',
    ]);

    $reserva->pagos()->create(['estado' => 'completado', 'metodo' => 'tarjeta', 'cantidad' => 100]);
    $extra = $reserva->pagos()->create([
        'concepto' => \App\Models\Pago::EXTRAS_CHECKIN, 'estado' => 'completado',
        'metodo' => 'paypal', 'cantidad' => 45, 'fecha_pago' => '2026-12-20 15:30:00',
    ]);
    $this->get($url)->assertOk()->assertSeeTextInOrder([
        $ingles ? 'Payment summary' : 'Resumen de pagos',
        $ingles ? 'Total paid' : 'Total pagado', $ingles ? '€145.00' : '145,00 €',
        $ingles ? 'Payment history' : 'Historial de pagos', '#'.$extra->id,
        $ingles ? 'Check-in extras' : 'Extras del check-in', '20/12/2026 15:30', 'PayPal',
        $ingles ? 'Initial purchase' : 'Compra inicial', $ingles ? 'Card' : 'Tarjeta',
        $ingles ? 'Pending' : 'Pendiente', $ingles ? 'Failed' : 'Fallido',
    ]);
})->with(['admin', 'superadmin'])->with(['es', 'en']);

test('el listado y el detalle traducen la demora y la cancelación de los vuelos de demostración', function () {
    $cancelado = Vuelo::where('numero_vuelo', 'PT9005')->sole();
    $retrasado = Vuelo::where('numero_vuelo', 'PT9004')->sole();
    foreach (['es', 'en'] as $idioma) {
        $this->withCookie('planit_locale', $idioma);
        $ingles = $idioma === 'en';
        foreach ([$cancelado, $retrasado] as $vuelo) {
            $estado = $vuelo->is($cancelado) ? ($ingles ? 'Cancelled' : 'Cancelado') : ($ingles ? 'Delayed' : 'Retrasado');
            $this->get(route('flights.index', [
                'numeroVuelo' => $vuelo->numero_vuelo, 'fecha' => $vuelo->fecha_salida->toDateString(),
            ]))->assertOk()->assertSeeText($vuelo->numero_vuelo)->assertSeeText($estado);
            $detalle = $this->get(route('flights.detail', $vuelo->id))->assertOk()->assertSeeText($estado);
            if ($vuelo->is($cancelado)) {
                $detalle->assertSeeText($ingles ? 'Flight cancelled by the airline for operational reasons' : $vuelo->motivo_cancelacion);
            } else {
                $detalle->assertSeeText($ingles ? 'Estimated time' : 'Hora estimada')
                    ->assertSeeText($vuelo->hora_salida_estimada->format('H:i'));
            }
        }
    }
});


test('la programación completa de la demo respeta la cabina, los aeropuertos y las escalas', function () {
    expect(\App\Support\Cabina::capacidad())->toBe(180)
        ->and(DB::table('tipos_aviones')->pluck('capacidad_pasajeros')->unique()->values()->all())->toBe([180]);
    $activos = DB::table('aviones')->where('estado', 'activo')->pluck('matricula', 'id');
    expect($activos->count())->toBeGreaterThan(8)->and($activos->unique())->toHaveCount($activos->count());
    $rutas = DB::table('rutas')->get()->keyBy('id');
    $aeropuertos = DB::table('aeropuertos')->pluck('id', 'ciudad_id');
    $anteriores = [];
    $errores = [];
    $vuelos = Vuelo::with('estado')->orderByRaw('COALESCE(hora_salida_real, '.Vuelo::SALIDA_PREVISTA_SQL.')')->get();
    foreach ($vuelos as $vuelo) {
        $id = $vuelo->avion_id;
        if ($vuelo->cancelado()) {
            if ($id !== null) {
                $errores[] = "Cancelado con avión: {$vuelo->id}";
            }
            continue;
        }
        $ruta = $rutas->get($vuelo->ruta_id);
        $origen = $ruta?->aeropuerto_origen_id ?? $aeropuertos->get($vuelo->origen_ciudad_id);
        $destino = $ruta?->aeropuerto_destino_id ?? $aeropuertos->get($vuelo->destino_ciudad_id);
        $salida = $vuelo->hora_salida_real ?? $vuelo->salidaPrevista();
        $llegada = $vuelo->hora_llegada_real ?? $vuelo->llegadaPrevista();
        if (! $activos->has($id) || ! $origen || ! $destino || ! $llegada || $llegada->lte($salida)) {
            $errores[] = "Asignación incompleta: {$vuelo->id}";
            continue;
        }
        if (isset($anteriores[$id])) {
            [$ultimo, $libre] = $anteriores[$id];
            if ($ultimo !== $origen || $salida->lt($libre)) {
                $errores[] = "Escala incompatible: {$vuelo->id} ({$id})";
            }
        }
        $anteriores[$id] = [$destino, $llegada->copy()->addMinutes(45)];
    }
    expect($anteriores)->not->toBeEmpty()->and($errores)->toBeEmpty();
});
