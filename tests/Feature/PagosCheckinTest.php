<?php

use App\Models\Pago;
use App\Models\Reserva;
use App\Models\Usuario;
use App\Models\Vuelo;
use App\Services\CompraService;
use App\Services\EquipajeService;
use App\Services\MailService;
use App\Services\TarjetaEmbarqueService;
use Database\Seeders\RolesSeeder;
use Database\Seeders\UsuariosSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate')->assertSuccessful();
    $this->seed([RolesSeeder::class, UsuariosSeeder::class]);
    $this->spy(MailService::class);
});

test('la compra y el check-in conservan la selección, las maletas y los cobros', function (
    string $plan, string $codigo, int $precioAsiento, int $maletas, string $idioma
) {
    $this->withCookie('planit_locale', $idioma);
    $cliente = Usuario::where('email', 'moldo@planit.local')->firstOrFail();
    $vuelo = Vuelo::create([
        ...trayectoPrueba('Madrid', 'Roma'),
        'origen' => 'Madrid', 'destino' => 'Roma', 'precio_base' => 100,
        'fecha_salida' => now()->addHours(8), 'fecha_llegada' => now()->addHours(11),
        'asientos_disponibles' => 20,
    ]);
    $adulto = ['nombre' => 'Alex', 'apellidos' => 'Sol', 'fecha_nacimiento' => '1990-01-01'];
    $datos = [
        'tipo_viaje' => 'solo_ida',
        'seleccion' => ['vuelo_ida_id' => $vuelo->id, 'plan_ida' => "PLANIT {$plan}"],
        'correo_contacto' => $cliente->email,
        'pasajeros' => ['adultos' => [$adulto], 'menores' => [], 'infantes' => []],
        'equipajes' => ['adulto_0' => ['ida' => [20 => 1]]],
    ];
    $comfort = $plan === 'COMFORT';
    $inicial = $comfort ? 290 : 220;
    $extras = $precioAsiento + 25 * $maletas;
    $datos['resumen']['centimos'] = $inicial * 100;
    $localizador = app(CompraService::class)->confirmar($datos, $cliente->id)['ida'];
    $reserva = Reserva::where('localizador', $localizador)->firstOrFail();
    $pasajero = $reserva->pasajeros()->sole();
    $vuelo->update(['precio_base' => 180]);

    $acceso = ['localizador' => $localizador, 'email_contacto' => $cliente->email];
    $checkin = $acceso + [
        "pasajero_{$pasajero->id}" => $adulto + [
            'tipo_documento' => 'PASAPORTE', 'numero_documento' => 'DEMO0001',
            'asiento_codigo' => $codigo, 'equipaje_extra' => $maletas,
        ],
    ];
    $url = route('checkin.store.invitado', $reserva);
    $this->post($url, $checkin)->assertRedirect()->assertSessionHasNoErrors();
    expect($reserva->refresh()->checkinRealizado())->toBeTrue();
    $this->post($url, $checkin)->assertRedirect();

    $meta = $reserva->checkinEventos()->where('tipo', 'checkin_confirmado')->sole()->meta;
    expect($meta['asiento_origen'])->toBe($codigo === '' ? 'asignacion_automatica' : 'seleccionado')
        ->and($meta['importe_asiento'])->toEqual($precioAsiento)
        ->and($meta['asiento'])->not->toBeEmpty()
        ->and($pasajero->refresh()->asiento_codigo)->toBe($codigo ?: $meta['asiento']);
    $pagos = [Pago::COMPRA_INICIAL => "{$inicial}.00"];
    if ($extras > 0) {
        $pagos[Pago::EXTRAS_CHECKIN] = "{$extras}.00";
    }
    expect($reserva->pagos)->toHaveCount(count($pagos))
        ->and($reserva->pagos->where('estado', 'completado')->pluck('cantidad', 'concepto')->all())->toEqual($pagos)
        ->and((float) $reserva->precio_total)->toEqual($inicial);
    $equipaje = app(EquipajeService::class)->resumenReserva($reserva)['pasajeros'][$pasajero->id];
    expect($equipaje['cabina'])->toBe([10 => 1])
        ->and($equipaje['incluido'])->toBe($comfort ? [23 => 1] : [])
        ->and($equipaje['compra'])->toBe([20 => 1])
        ->and($equipaje['checkin'])->toBe($maletas ? [15 => $maletas] : []);

    $this->withToken(app(\App\Services\JwtService::class)->emitir($cliente))
        ->getJson('/api/reservas/'.$reserva->id, ['Accept-Language' => $idioma])
        ->assertOk()
        ->assertJsonPath('data.precio_total', $inicial + $extras)
        ->assertJsonPath('data.pasajeros.0.asiento.codigo', $meta['asiento'])
        ->assertJsonPath('data.pasajeros.0.asiento.coste_adicional', $precioAsiento)
        ->assertJsonPath('data.pasajeros.0.equipaje.compra.20', 1)
        ->assertJsonPath('data.pasajeros.0.equipaje.total_piezas', 2 + (int) $comfort + $maletas)
        ->assertJsonPath('data.pasajeros.0.equipaje.checkin.15', $maletas ?: null)
        ->assertJsonMissingPath('data.pasajeros.0.documento_norm');
    $this->withoutHeader('Authorization');

    $ingles = $idioma === 'en';
    $euros = fn (int $n) => $ingles ? "€{$n}.00" : "{$n},00 €";
    $asignacion = $codigo === '' ? ($ingles ? 'Automatic' : 'Automática') : ($ingles ? 'Selected' : 'Seleccionado');
    $coste = match (true) {
        $codigo === '' => $ingles ? 'No charge' : 'Sin coste',
        $comfort => $ingles ? 'Included in your fare' : 'Incluido en tu plan',
        default => $euros($precioAsiento),
    };
    $viajes = $this->get(route('mis-viajes.index', $acceso))->assertOk();
    $reservas = $this->actingAs($cliente)->get(route('mis-reservas.index'))->assertOk();
    foreach ([$viajes, $reservas] as $pagina) {
        $pagina->assertSeeTextInOrder([$meta['asiento'], $asignacion, $coste])->assertSeeText('1 × 20 kg');
        if ($comfort) {
            $pagina->assertSeeText('1 × 23 kg');
        }
    }
    $admin = Usuario::where('email', 'admin@planit.local')->firstOrFail();
    $detalle = $this->actingAs($admin)->get(route('admin.reservas.show', $reserva))->assertOk();
    foreach ([$viajes, $reservas, $detalle] as $pagina) {
        $pagina->assertSeeTextInOrder([
            $ingles ? 'Initial purchase' : 'Compra inicial', $euros($inicial),
            $ingles ? 'Total paid' : 'Total pagado', $euros($inicial + $extras),
        ]);
        if ($maletas) {
            $pagina->assertSeeTextInOrder([$ingles ? 'Extra baggage' : 'Equipaje adicional', "{$maletas} × 15 kg", $euros(25 * $maletas)]);
        }
        if ($precioAsiento) {
            $pagina->assertSeeTextInOrder([$ingles ? 'Seat selection' : 'Selección de asiento', $codigo, $euros($precioAsiento)]);
        }
    }
})->with([
    'Easy automático' => ['EASY', '', 0, 0],
    'Easy estándar' => ['EASY', '12A', 5, 0],
    'Easy PlanIT+' => ['EASY', '1A', 10, 0],
    'Easy One' => ['EASY', '4A', 15, 0],
    'Easy Space con maleta' => ['EASY', '29C', 20, 1],
    'Comfort automático' => ['COMFORT', '', 0, 0],
    'Comfort manual incluido' => ['COMFORT', '29C', 0, 0],
    'Comfort manual con maletas' => ['COMFORT', '1A', 0, 2],
])->with(['es', 'en']);

test('una familia conserva sus asientos, equipajes y pagos por tramo en las tarjetas', function (string $idioma) {
    $this->withCookie('planit_locale', $idioma);
    $crearVuelo = fn (string $origen, string $destino, int $horas) => Vuelo::create([
        ...trayectoPrueba($origen, $destino),
        'origen' => $origen, 'destino' => $destino, 'precio_base' => 100,
        'fecha_salida' => now()->addHours($horas), 'fecha_llegada' => now()->addHours($horas + 3),
        'asientos_disponibles' => 10,
    ]);
    $ida = $crearVuelo('Madrid', 'Roma', 6);
    $vuelta = $crearVuelo('Roma', 'Madrid', 18);
    $familia = [];
    foreach (['Alex' => 35, 'Eva' => 32, 'Leo' => 9, 'Luz' => 1] as $nombre => $edad) {
        $familia[$nombre] = [
            'nombre' => $nombre, 'apellidos' => 'Sol',
            'fecha_nacimiento' => today()->subYears($edad)->toDateString(),
        ];
    }
    $datos = [
        'tipo_viaje' => 'ida_vuelta', 'correo_contacto' => 'familia@example.test',
        'seleccion' => [
            'vuelo_ida_id' => $ida->id, 'plan_ida' => 'PLANIT EASY',
            'vuelo_vuelta_id' => $vuelta->id, 'plan_vuelta' => 'PLANIT COMFORT',
        ],
        'pasajeros' => [
            'adultos' => [$familia['Alex'], $familia['Eva']],
            'menores' => [$familia['Leo']], 'infantes' => [$familia['Luz']],
        ],
        'equipajes' => [
            'adulto_0' => ['ida' => [20 => 1]], 'adulto_1' => ['vuelta' => [30 => 1]],
            'menor_0' => ['ida' => [25 => 1]],
        ],
        // Tres plazas por tramo: 3 × 100 + 120 + 130 y 3 × 170 + 140.
        'resumen' => ['centimos' => 120000],
    ];
    $localizadores = app(CompraService::class)->confirmar($datos, null);
    expect($localizadores['ida'])->not->toBe($localizadores['vuelta']);

    // Asiento solicitado, suplemento, piezas de 15 kg y equipaje comprado.
    $tramos = [
        'ida' => [
            'Alex' => ['29C', 20, 0, [20 => 1]], 'Eva' => ['', 0, 2, []],
            'Leo' => ['1A', 10, 1, [25 => 1]], 'Luz' => [null, 0, 0, []],
        ],
        'vuelta' => [
            'Alex' => ['', 0, 1, []], 'Eva' => ['4A', 0, 0, [30 => 1]],
            'Leo' => ['12B', 0, 0, []], 'Luz' => [null, 0, 0, []],
        ],
    ];
    foreach ($tramos as $tramo => $esperados) {
        $comfort = $tramo === 'vuelta';
        $reserva = Reserva::where('localizador', $localizadores[$tramo])->sole();
        $formulario = ['localizador' => $reserva->localizador, 'email_contacto' => $datos['correo_contacto']];
        foreach ($reserva->pasajeros as $persona) {
            [$codigo, , $extras] = $esperados[$persona->nombre];
            $formulario["pasajero_{$persona->id}"] = $familia[$persona->nombre] + [
                'tipo_documento' => 'PASAPORTE', 'numero_documento' => 'FAM0000'.$persona->pasajero_id,
                'asiento_codigo' => $codigo ?? '', 'equipaje_extra' => $extras,
            ];
        }
        $this->post(route('checkin.store.invitado', $reserva), $formulario)
            ->assertRedirect()->assertSessionHasNoErrors();
        $reserva->refresh();
        expect($reserva->checkinRealizado())->toBeTrue()
            ->and($reserva->pasajeros)->toHaveCount(4)
            ->and($reserva->pasajeros->pluck('asiento_codigo')->filter()->unique())->toHaveCount(3)
            ->and($reserva->pagos)->toHaveCount(2)
            ->and($reserva->pagos->pluck('cantidad', 'concepto')->all())->toEqual([
                Pago::COMPRA_INICIAL => $comfort ? '650.00' : '550.00',
                Pago::EXTRAS_CHECKIN => $comfort ? '25.00' : '105.00',
            ]);

        $eventos = $reserva->checkinEventos->where('tipo', 'checkin_confirmado')->keyBy('reserva_pasajero_id');
        $pdf = app(TarjetaEmbarqueService::class)->generar($reserva, $reserva->pasajeros);
        $xpath = new DOMXPath($pdf->getDomPDF()->getDom());
        expect($xpath->query('//table[@class="ticket"]')->length)->toBe(4);
        foreach ($reserva->pasajeros as $persona) {
            [$codigo, $precio, $extras, $compra] = $esperados[$persona->nombre];
            $meta = $eventos->get($persona->id)->meta;
            $origen = match ($codigo) {
                null => 'sin_asiento_bebe',
                '' => 'asignacion_automatica',
                default => 'seleccionado',
            };
            expect($meta['asiento_origen'])->toBe($origen)
                ->and($meta['importe_asiento'])->toEqual($precio)
                ->and($meta['maletas_extra'])->toBe($extras);
            if ($codigo !== '') {
                expect($persona->asiento_codigo)->toBe($codigo);
            }
            $tarjetas = $xpath->query("//table[@class='ticket'][.//div[normalize-space(.)='{$persona->nombre} Sol']]");
            expect($tarjetas->length)->toBe(1);
            $tarjeta = $tarjetas->item(0);
            $asiento = $persona->asiento_codigo ?? ($idioma === 'en' ? 'LAP' : 'REGAZO');
            expect($xpath->evaluate('string(.//*[@class="seat-code"])', $tarjeta))->toBe($asiento)
                ->and($tarjeta->textContent)->toContain($reserva->localizador, $idioma === 'en' ? 'Cabin baggage' : 'Equipaje de mano');
            $piezas = [10 => 1] + ($comfort ? [23 => 1] : []) + $compra + ($extras ? [15 => $extras] : []);
            $etiquetas = [];
            foreach ($xpath->query('.//*[@class="ticket-baggage"]//strong', $tarjeta) as $pieza) {
                $etiquetas[] = rtrim($pieza->textContent, ',');
            }
            expect($etiquetas)->toEqualCanonicalizing(collect($piezas)->map(fn ($n, $kg) => "{$n} × {$kg} kg")->values()->all());
        }
        expect($pdf->output())->toStartWith('%PDF-');
    }
    expect($ida->refresh()->asientos_disponibles)->toBe(7)
        ->and($vuelta->refresh()->asientos_disponibles)->toBe(7)
        ->and(Pago::where('estado', 'completado')->sum('cantidad'))->toEqual(1330);
})->with(['es', 'en']);
