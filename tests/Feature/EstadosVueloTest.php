<?php

use App\Models\EstadoVuelo;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Vuelo;
use App\Services\CompraService;
use App\Services\EstadoVueloService;
use App\Services\MailService;
use App\Services\ProcesarCheckinService;
use App\Services\SimulacionVuelosService;
use Database\Seeders\RolesSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->travelTo(today()->setTime(12, 0));
    $this->artisan('migrate')->assertSuccessful();
    $this->seed([RolesSeeder::class, UsuariosSeeder::class]);
    $this->spy(MailService::class);
    foreach (['programado', 'embarcando', 'retrasado', 'en_vuelo', 'aterrizado', 'cancelado'] as $codigo) {
        EstadoVuelo::create(['codigo' => $codigo, 'descripcion' => $codigo]);
    }
    $this->estados = app(EstadoVueloService::class);
    $this->vuelo = Vuelo::create([
        ...trayectoPrueba('Madrid', 'Roma'),
        'origen' => 'Madrid', 'destino' => 'Roma', 'precio_base' => 100, 'activo' => true,
        'fecha_salida' => now()->addHours(8), 'fecha_llegada' => now()->addHours(11),
        'asientos_disponibles' => 20, 'estado_id' => EstadoVuelo::where('codigo', 'programado')->value('id'),
    ]);
    $this->cliente = Usuario::where('email', 'moldo@planit.local')->firstOrFail();
    $this->datos = [
        'tipo_viaje' => 'solo_ida', 'correo_contacto' => $this->cliente->email,
        'seleccion' => ['vuelo_ida_id' => $this->vuelo->id, 'plan_ida' => 'PLANIT EASY'],
        'pasajeros' => ['adultos' => [['nombre' => 'Alex', 'apellidos' => 'Sol', 'fecha_nacimiento' => '1990-01-01']],
            'menores' => [], 'infantes' => []],
        'equipajes' => [], 'resumen' => ['id' => 'demo', 'centimos' => 10000],
    ];
});

test('el simulador respeta el inicio del embarque, el despegue y el aterrizaje', function () {
    $simulador = app(SimulacionVuelosService::class);
    foreach ([46 => 'programado', 45 => 'embarcando', 0 => 'en_vuelo', -180 => 'aterrizado'] as $minutos => $codigo) {
        $this->travelTo($this->vuelo->fecha_salida->copy()->subMinutes($minutos));
        $simulador->actualizar();
        expect($this->vuelo->refresh()->estado->codigo)->toBe($codigo)
            ->and($this->estados->resolver($this->vuelo))->toBe($codigo)
            ->and(Vuelo::query()->enVenta()->exists())->toBe($codigo === 'programado')
            ->and($this->vuelo->admiteOperacionesPrevias(now()))->toBe($codigo === 'programado')
            ->and($simulador->actualizar())->toBe(0);
    }
    expect(fn () => $this->estados->cambiar($this->vuelo, ['estado' => 'embarcando']))->toThrow(ValidationException::class);
});

test('un cambio operativo después del resumen impide cobrar o descontar plazas', function (string $estado) {
    $id = $this->withSession(['reserva' => $this->datos])->get('/resumen')->assertOk()->viewData('resumenId');
    $this->estados->cambiar($this->vuelo, ['estado' => $estado, 'motivo_cancelacion' => 'Operación suspendida']);
    $this->postJson('/pago', ['resumen_id' => $id])->assertStatus(409)->assertJsonPath('success', false);
    expect($this->vuelo->refresh()->asientos_disponibles)->toBe(20)
        ->and(Vuelo::query()->enVenta()->exists())->toBeFalse();
    $this->assertDatabaseCount('pagos', 0);
    $this->assertDatabaseCount('reservas', 0);
})->with(['cancelado', 'embarcando']);

test('la demora cambia el día y la ventana de Easy sin modificar la compra', function () {
    app(CompraService::class)->confirmar($this->datos, $this->cliente->id);
    $reserva = Reserva::sole();
    expect($reserva->checkinDisponibleAhora())->toBeTrue();
    $this->estados->cambiar($this->vuelo, ['estado' => 'retrasado',
        'hora_salida_estimada' => now()->addHours(27), 'hora_llegada_estimada' => now()->addHours(30)]);
    expect($reserva->refresh()->checkinDisponibleAhora())->toBeFalse()
        ->and($reserva->fecha_salida->format('H:i'))->toBe('20:00');
    $this->travel(25)->hours();
    expect($reserva->checkinDisponibleAhora())->toBeTrue()->and(Vuelo::query()->enVenta()->exists())->toBeTrue();
    $this->actingAs($this->cliente)->withCookie('planit_locale', 'en')->get(route('mis-reservas.index'))
        ->assertOk()->assertSeeText('Delayed')->assertSeeText('Estimated time')->assertSeeText('20:00')->assertSeeText('15:00');
    $this->travel(2)->hours();
    expect($reserva->checkinDisponibleAhora())->toBeFalse()->and(Vuelo::query()->enVenta()->exists())->toBeFalse();
});

test('retirar de la venta conserva el check-in y cancelar lo bloquea incluso con el formulario abierto', function (bool $registrado) {
    app(CompraService::class)->confirmar($this->datos, $this->cliente->id);
    $reserva = Reserva::with('vueloIda.estado', 'pasajeros')->sole();
    $pasajero = $reserva->pasajeros->sole();
    $this->vuelo->update(['activo' => false]);
    expect(Vuelo::query()->enVenta()->exists())->toBeFalse();
    if ($registrado) {
        $this->actingAs($this->cliente);
    }
    $sufijo = $registrado ? '' : '.invitado';
    $acceso = $registrado ? [] : ['localizador' => $reserva->localizador, 'email_contacto' => $this->cliente->email];
    $url = route("checkin.show{$sufijo}", ['reserva' => $reserva] + $acceso);
    $this->get($url)->assertOk();
    $this->estados->cambiar($this->vuelo, ['estado' => 'cancelado', 'motivo_cancelacion' => 'Operación suspendida']);
    $this->get($url)->assertStatus(422);
    $this->postJson(route("checkin.bloquear-asiento{$sufijo}", $reserva), $acceso + [
        'reserva_pasajero_id' => $pasajero->id, 'asiento_codigo' => '12A',
    ])->assertStatus(422);
    $datos = $acceso + ["pasajero_{$pasajero->id}" => $this->datos['pasajeros']['adultos'][0] + [
        'tipo_documento' => 'PASAPORTE', 'numero_documento' => 'DEMO0001', 'asiento_codigo' => '12A', 'equipaje_extra' => 1,
    ]];
    $this->post(route("checkin.store{$sufijo}", $reserva), $datos)->assertStatus(422);
    expect(fn () => app(ProcesarCheckinService::class)->procesar($reserva, $reserva->pasajeros, $datos))
        ->toThrow(ValidationException::class);
    expect($reserva->refresh()->checkinRealizado())->toBeFalse()
        ->and($pasajero->refresh()->asiento_codigo)->toBeNull();
    $this->assertDatabaseCount('pagos', 1);
})->with(['cliente' => true, 'invitado' => false]);

test('las tarjetas emitidas se conservan tras aterrizar y se bloquean al cancelar', function (string $estado) {
    app(CompraService::class)->confirmar($this->datos, $this->cliente->id);
    $reserva = Reserva::sole();
    $pasajero = $reserva->pasajeros()->sole();
    $acceso = ['localizador' => $reserva->localizador, 'email_contacto' => $this->cliente->email];
    $this->post(route('checkin.store.invitado', $reserva), $acceso + [
        "pasajero_{$pasajero->id}" => $this->datos['pasajeros']['adultos'][0] + [
            'tipo_documento' => 'PASAPORTE', 'numero_documento' => 'DEMO0001', 'asiento_codigo' => '', 'equipaje_extra' => 0,
        ],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($reserva->refresh()->tarjetas_emitidas)->toBeTrue();
    if ($estado === 'cancelado') {
        $this->estados->cambiar($this->vuelo, ['estado' => $estado, 'motivo_cancelacion' => 'Operación suspendida']);
    } else {
        $this->travel(12)->hours();
        app(SimulacionVuelosService::class)->actualizar();
    }
    expect($this->vuelo->refresh()->estado->codigo)->toBe($estado);
    foreach ([false, true] as $registrado) {
        if ($registrado) {
            $this->actingAs($this->cliente)->get(route('mis-reservas.index'))->assertOk();
        }
        $respuesta = $this->get($registrado ? route('checkin.tarjetas', $reserva)
            : route('checkin.tarjetas.invitado', ['reserva' => $reserva] + $acceso));
        if ($estado === 'cancelado') {
            $respuesta->assertRedirect()->assertSessionHasErrors('boarding');
        } else {
            $respuesta->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSee('%PDF-', false);
        }
    }
})->with(['aterrizado', 'cancelado']);

test('una demora sin estimación impide comprar y hacer check-in hasta conocer la nueva salida', function () {
    app(CompraService::class)->confirmar($this->datos, $this->cliente->id);
    $this->vuelo->estado()->associate(EstadoVuelo::where('codigo', 'retrasado')->sole());
    $this->vuelo->save();
    expect(Vuelo::query()->enVenta()->exists())->toBeFalse()
        ->and(Reserva::sole()->checkinDisponibleAhora())->toBeFalse();
    $this->estados->cambiar($this->vuelo, [
        'estado' => 'retrasado', 'hora_salida_estimada' => now()->addHours(9), 'hora_llegada_estimada' => now()->addHours(12),
    ]);
    expect(Vuelo::query()->enVenta()->exists())->toBeTrue()
        ->and(Reserva::sole()->checkinDisponibleAhora())->toBeTrue();
});

test('el cambio manual exige embarcar antes de despegar y aterrizar después del despegue', function () {
    $cambiar = fn (string $estado) => $this->estados->cambiar($this->vuelo, ['estado' => $estado]);
    expect(fn () => $cambiar('en_vuelo'))->toThrow(ValidationException::class);
    $cambiar('embarcando');
    $this->travel(8)->hours();
    $cambiar('en_vuelo');
    expect(fn () => $cambiar('aterrizado'))->toThrow(ValidationException::class);
    $this->travel(3)->hours();
    $cambiar('aterrizado');
    expect($this->vuelo->refresh()->hora_salida_real->format('H:i'))->toBe('20:00')
        ->and($this->vuelo->hora_llegada_real->format('H:i'))->toBe('23:00')
        ->and($this->estados->resolver($this->vuelo))->toBe('aterrizado');
});
