<?php

use App\Models\Reserva;
use App\Models\Vuelo;
use App\Services\CancelacionService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate')->assertSuccessful();
    $this->ida = Vuelo::create([
        ...trayectoPrueba('Madrid', 'Roma'),
        'origen' => 'Madrid', 'destino' => 'Roma', 'precio_base' => 100,
        'fecha_salida' => now()->addDays(5), 'fecha_llegada' => now()->addDays(5)->addHours(3),
        'asientos_disponibles' => 2,
    ]);
    $this->seleccion = [
        'tipo_viaje' => 'solo_ida', 'origen' => 'Madrid', 'destino' => 'Roma',
        'fecha_ida' => $this->ida->fecha_salida->toDateString(), 'vuelo_ida_id' => $this->ida->id,
        'plan_ida' => 'PLANIT EASY', 'precio_ida' => 100, 'adultos' => 1, 'menores' => 1, 'infantes' => 1,
    ];
    $this->familia = [
        'correo_contacto' => 'familia@example.test',
        'adultos' => [['nombre' => 'Alex', 'apellidos' => 'Sol', 'fecha_nacimiento' => '1990-01-01']],
        'menores' => [['nombre' => 'Luis', 'apellidos' => 'Sol', 'fecha_nacimiento' => today()->subYears(8)->toDateString()]],
        'infantes' => [['nombre' => 'Eva', 'apellidos' => 'Sol', 'fecha_nacimiento' => today()->subYear()->toDateString()]],
    ];
});

test('la búsqueda y selección excluyen vuelos sin plazas suficientes', function (int $libres) {
    $this->ida->update(['asientos_disponibles' => $libres]);
    $this->get(route('flight.results', $this->seleccion))->assertOk()
        ->assertViewHas('vuelosIda', fn ($vuelos) => $vuelos->isEmpty());
    $this->get(route('flight.passengers', $this->seleccion))
        ->assertRedirect(route('destinos.index'))->assertSessionHasErrors('plazas');
})->with([0, 1]);

test('la última plaza no se revende y cancelar devuelve solo las plazas vendidas', function () {
    $this->get(route('flight.passengers', $this->seleccion))->assertOk();
    $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
    $resumenId = $this->get('/resumen')->assertOk()->viewData('resumenId');
    $compra = session('reserva');
    $this->postJson('/pago', ['resumen_id' => $resumenId])->assertOk()->assertJsonPath('success', true);
    expect($this->ida->refresh()->asientos_disponibles)->toBe(0);
    $this->withSession(['reserva' => $compra])->postJson('/pago', ['resumen_id' => $resumenId])->assertStatus(409);
    $this->assertDatabaseCount('pagos', 1);
    $reserva = Reserva::sole();
    expect($reserva->plazas_reservadas)->toBe(2);
    $cancelar = fn () => app(CancelacionService::class)->cancelar($reserva, 'Cambio de planes', true);
    $cancelar();
    expect($cancelar)->toThrow(DomainException::class);
    expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
});

test('si se agota la vuelta antes del pago la ida queda intacta', function () {
    $vuelta = Vuelo::create([
        ...trayectoPrueba('Roma', 'Madrid'),
        'origen' => 'Roma', 'destino' => 'Madrid', 'precio_base' => 100,
        'fecha_salida' => now()->addDays(8), 'fecha_llegada' => now()->addDays(8)->addHours(3),
        'asientos_disponibles' => 2,
    ]);
    $this->get(route('flight.passengers', [
        'tipo_viaje' => 'ida_vuelta', 'vuelo_vuelta_id' => $vuelta->id,
        'plan_vuelta' => 'PLANIT EASY', 'precio_vuelta' => 100,
    ] + $this->seleccion))->assertOk();
    $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
    $resumenId = $this->get('/resumen')->assertOk()->viewData('resumenId');
    $vuelta->update(['asientos_disponibles' => 1]);
    $this->withCookie('planit_locale', 'en')->postJson('/pago', ['resumen_id' => $resumenId])->assertStatus(409)
        ->assertJsonPath('success', false);
    expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
    expect($vuelta->refresh()->asientos_disponibles)->toBe(1);
    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('pagos', 0);
});

test('un bebé que cumple dos años el día del vuelo necesita plaza', function () {
    $this->get(route('flight.passengers', $this->seleccion))->assertOk();
    $familia = $this->familia;
    $familia['infantes'][0]['fecha_nacimiento'] = $this->ida->fecha_salida->copy()->subYears(2)->toDateString();
    $this->post('/pasajeros', $familia)->assertSessionHasErrors('infantes.0.fecha_nacimiento');
});

test('rechaza fechas pasadas sin ofrecer alternativas', function (string $idioma, string $mensaje) {
    $this->withCookie('planit_locale', $idioma)
        ->get(route('flight.results', ['fecha_ida' => today()->subDay()->toDateString()] + $this->seleccion))
        ->assertRedirect(route('destinos.index'))
        ->assertSessionHasErrors(['fecha_ida' => $mensaje]);
})->with([
    ['es', 'La fecha de ida no puede ser anterior a hoy.'],
    ['en', 'The outbound date cannot be in the past.'],
]);

test('las alternativas omiten vuelos inactivos y salidos y respetan la hora programada', function () {
    $this->travelTo(today()->setTime(12, 0));
    $this->ida->update(['fecha_salida' => now()->subHour()]);
    foreach ([['activo' => false], ['hora_salida_real' => now()->subMinute()], ['hora_salida_programada' => now()]] as $datos) {
        $otro = $this->ida->replicate();
        $otro->fill($datos + ['fecha_salida' => now()->addHour()])->save();
    }
    $alternativa = $this->ida->replicate();
    $alternativa->hora_salida_programada = now()->addDay();
    $alternativa->save();
    $this->get(route('flight.results', ['fecha_ida' => today()->toDateString()] + $this->seleccion))
        ->assertOk()
        ->assertViewHas('vuelosIda', fn ($vuelos) => $vuelos->modelKeys() === [$alternativa->id])
        ->assertViewHas('avisoIda', fn ($aviso) => str_contains($aviso, now()->addDay()->format('d/m/Y')));
    $this->get(route('flight.passengers', $this->seleccion))->assertSessionHasErrors('plazas');
});

test('el pago rechaza un vuelo que deja de estar en venta', function (string $cambio) {
    $this->get(route('flight.passengers', $this->seleccion))->assertOk();
    $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
    $resumenId = $this->get('/resumen')->assertOk()->viewData('resumenId');
    if ($cambio === 'desactivado') {
        $this->ida->update(['activo' => false]);
    } else {
        $this->travelTo($this->ida->fecha_salida);
    }
    $this->get('/pasajeros')->assertRedirect(route('destinos.index'))->assertSessionHasErrors('plazas');
    $this->postJson('/pago', ['resumen_id' => $resumenId])->assertStatus(409)
        ->assertJsonPath('message', __('Este vuelo ya no está a la venta. Busca otro vuelo.'));
    expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
    $this->assertDatabaseCount('reservas', 0);
    $this->assertDatabaseCount('pagos', 0);
})->with(['desactivado', 'salida']);

describe('horarios de ida y vuelta', function () {
    beforeEach(function () {
        $dia = today()->addDays(5);
        $this->ida->update([
            'fecha_salida' => $dia->copy()->setTime(14, 0),
            'fecha_llegada' => $dia->copy()->setTime(17, 0),
            'hora_llegada_programada' => $dia->copy()->setTime(17, 30),
        ]);
        $this->vuelta = Vuelo::create([
            ...trayectoPrueba('Roma', 'Madrid'),
            'origen' => 'Roma', 'destino' => 'Madrid', 'precio_base' => 100,
            'fecha_salida' => $dia->copy()->setTime(18, 0), 'fecha_llegada' => $dia->copy()->setTime(21, 0),
            'asientos_disponibles' => 2,
        ]);
        $this->viaje = [
            'tipo_viaje' => 'ida_vuelta', 'fecha_vuelta' => $dia->toDateString(),
            'vuelo_vuelta_id' => $this->vuelta->id, 'plan_vuelta' => 'PLANIT EASY', 'precio_vuelta' => 100,
        ] + $this->seleccion;
    });

    test('solo ofrece vueltas posteriores a la llegada programada', function () {
        foreach ([17, 30] as $minuto) {
            $otra = $this->vuelta->replicate();
            $otra->hora_salida_programada = $this->ida->fecha_llegada->setTime(17, $minuto);
            $otra->save();
        }
        $this->get(route('flight.results', $this->viaje))->assertOk()
            ->assertViewHas('vuelosVuelta', fn ($vuelos) => $vuelos->modelKeys() === [$this->vuelta->id]);
    });

    test('la alternativa respeta la llegada nocturna de la ida alternativa', function () {
        $noche = today()->addDays(6)->setTime(23, 0);
        $this->ida->update(['hora_salida_programada' => $noche, 'hora_llegada_programada' => $noche->copy()->addHours(3)]);
        $this->vuelta->update(['hora_salida_programada' => $noche->copy()->addHours(2)]);
        $otra = $this->vuelta->replicate();
        $otra->hora_salida_programada = $noche->copy()->addHours(3)->addMinute();
        $otra->save();
        $this->withCookie('planit_locale', 'en')->get(route('flight.results', $this->viaje))->assertOk()
            ->assertViewHas('vuelosVuelta', fn ($vuelos) => $vuelos->modelKeys() === [$otra->id])
            ->assertSee('No compatible return flights on')
            ->assertSee($otra->hora_salida_programada->format('d/m/Y'));
    });

    test('rechaza una selección incompatible', function (string $idioma, string $mensaje) {
        $this->vuelta->update(['hora_salida_programada' => $this->ida->hora_llegada_programada]);
        $this->withCookie('planit_locale', $idioma)->get(route('flight.passengers', $this->viaje))
            ->assertRedirect(route('destinos.index'))->assertSessionHasErrors(['plazas' => $mensaje]);
    })->with([
        ['es', 'La vuelta debe salir después de la llegada del vuelo de ida.'],
        ['en', 'The return flight must depart after the outbound flight arrives.'],
    ]);

    test('un retraso antes del pago deja intactas las plazas de ambos vuelos', function (string $campo) {
        $this->get(route('flight.passengers', $this->viaje))->assertOk();
        $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
        $resumenId = $this->get('/resumen')->assertOk()->viewData('resumenId');
        $this->ida->update([$campo => $this->vuelta->fecha_salida->addMinute()]);
        $this->postJson('/pago', ['resumen_id' => $resumenId])->assertStatus(409)
            ->assertJsonPath('message', __('La vuelta debe salir después de la llegada del vuelo de ida.'));
        expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
        expect($this->vuelta->refresh()->asientos_disponibles)->toBe(2);
        $this->assertDatabaseCount('reservas', 0);
        $this->assertDatabaseCount('pagos', 0);
    })->with(['hora_llegada_programada', 'hora_llegada_estimada']);
});

test('un cambio de precio exige revisar el resumen y confirmar de nuevo', function (int $precio, string $idioma) {
    $this->withCookie('planit_locale', $idioma)->get(route('flight.passengers', $this->seleccion))->assertOk();
    $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
    $this->post('/equipajes', ['equipajes' => ['adulto_0' => ['ida' => [20 => 1]]]]);
    $id = $this->get('/resumen')->assertOk()->viewData('resumenId');
    $this->ida->update(['precio_base' => $precio]);
    $nuevo = $precio * 2 + 120;
    $this->withCredentials()->postJson('/pago', ['resumen_id' => $id])->assertStatus(409)
        ->assertJsonPath('redirect', route('flight.summary'))
        ->assertJsonPath('anterior', $idioma === 'es' ? '320,00 €' : '€320.00')
        ->assertJsonPath('nuevo', $idioma === 'es' ? "{$nuevo},00 €" : "€{$nuevo}.00");
    expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
    $this->assertDatabaseCount('pagos', 0);
    $this->assertDatabaseCount('reservas', 0);
    $resumen = $this->get('/resumen')->assertOk()
        ->assertSee($idioma === 'es' ? 'El precio de tu reserva ha cambiado.' : 'Your booking price has changed.')
        ->assertSee($idioma === 'es' ? "Confirmar y pagar {$nuevo},00 €" : "Confirm and pay €{$nuevo}.00");
    $this->postJson('/pago', ['resumen_id' => $id])->assertStatus(409);
    $this->postJson('/pago', ['resumen_id' => $resumen->viewData('resumenId')])->assertOk();
    $this->assertDatabaseCount('pagos', 1);
    $this->assertDatabaseHas('pagos', ['cantidad' => $nuevo]);
})->with([[110, 'es'], [90, 'en']]);

test('una oferta que caduca bloquea el pago sin JavaScript', function () {
    $oferta = $this->ida->ofertas()->create([
        'nombre' => 'Oferta', 'precio_promocional' => 79.99, 'cupo' => 5, 'activo' => true,
        'fecha_inicio' => today()->subDay(), 'fecha_fin' => today(),
    ]);
    $this->get(route('flight.passengers', $this->seleccion))->assertOk();
    $this->post('/pasajeros', $this->familia)->assertSessionHasNoErrors();
    $this->post('/pago')->assertRedirect(route('flight.summary'));
    $id = $this->get('/resumen')->assertOk()->viewData('resumenId');
    $oferta->update(['fecha_fin' => today()->subDay()]);
    $this->post('/pago', ['resumen_id' => $id])->assertRedirect(route('flight.summary'));
    $this->get('/resumen')->assertSee('159,98 €')->assertSee('Confirmar y pagar 200,00 €');
    $this->assertDatabaseCount('pagos', 0);
    expect($this->ida->refresh()->asientos_disponibles)->toBe(2);
});
