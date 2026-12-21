<?php

use App\Models\Rol;
use App\Models\Usuario;
use App\Models\Vuelo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->withHeader('Accept-Language', 'es');
    expect(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate')->assertSuccessful();
});

function crearUsuarioApi(array $override = []): Usuario
{
    $rol = Rol::firstOrCreate(['nombre' => 'usuario']);

    return Usuario::create(array_merge([
        'nombre' => 'Api',
        'apellidos' => 'Tester',
        'email' => 'api.tester@example.com',
        'password' => Hash::make('Clave1'),
        'rol_id' => $rol->id,
        'esta_verificado' => true,
        'esta_activo' => true,
        'intentos_fallidos' => 0,
        'bloqueado_hasta' => null,
    ], $override));
}

function crearReservaApi(Usuario $usuario, array $override = []): int
{
    $reserva = array_merge([
        'user_id' => $usuario->id,
        'enlazada_en' => null,
        'localizador' => 'API'.strtoupper(substr((string) md5((string) microtime(true)), 0, 6)),
        'origen' => 'Madrid',
        'destino' => 'Paris',
        'fecha_salida' => now()->addDays(2),
        'fecha_llegada' => now()->addDays(2)->addHours(2),
        'estado' => 'confirmada',
        'plan_tarifa' => 'planit_easy',
        'email_contacto' => $usuario->email,
        'checkin_disponible_desde' => now()->subHour(),
        'checkin_realizado_en' => null,
        'checkin_estado' => 'pendiente',
        'tarjetas_emitidas' => false,
        'checkin_correo_intentado_en' => null,
        'checkin_correo_estado' => 'pendiente',
        'checkin_correo_error' => null,
        'equipaje_resumen' => null,
        'asientos_resumen' => null,
        'meteorologia_resumen' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $override);

    return (int) DB::table('reservas')->insertGetId($reserva);
}

test('api login devuelve 200 y token valido', function () {
    $usuario = crearUsuarioApi();

    $respuesta = $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'Clave1',
    ]);

    $respuesta
        ->assertOk()
        ->assertJsonStructure([
            'message',
            'token',
            'token_type',
            'expires_in',
            'user' => ['id', 'email'],
        ]);
});

test('api login devuelve 401 con credenciales invalidas', function () {
    $usuario = crearUsuarioApi();

    $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'incorrecta',
    ])
        ->assertStatus(401)
        ->assertJson([
            'message' => 'Credenciales inválidas.',
        ]);
});

test('api login devuelve 423 para usuario temporalmente bloqueado', function () {
    $usuario = crearUsuarioApi([
        'bloqueado_hasta' => now()->addMinutes(5),
    ]);

    $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'Clave1',
    ])
        ->assertStatus(423)
        ->assertJson([
            'message' => 'Cuenta temporalmente bloqueada.',
        ]);
});

test('api login prioriza bloqueo aunque la contrasena sea incorrecta', function () {
    $usuario = crearUsuarioApi([
        'email' => 'bloqueado.prioridad@example.com',
        'bloqueado_hasta' => now()->addMinutes(5),
    ]);

    $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'incorrecta',
    ])
        ->assertStatus(423)
        ->assertJson([
            'message' => 'Cuenta temporalmente bloqueada.',
        ]);
});

test('api login prioriza cuenta desactivada aunque la contrasena sea incorrecta', function () {
    $usuario = crearUsuarioApi([
        'email' => 'desactivado.prioridad@example.com',
        'esta_activo' => false,
    ]);

    $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'incorrecta',
    ])
        ->assertStatus(403)
        ->assertJson([
            'message' => 'Cuenta desactivada.',
        ]);
});

test('api ruta protegida responde 401 sin token y 200 con token', function () {
    $usuario = crearUsuarioApi([
        'email' => 'auth.ok@example.com',
    ]);

    $this->getJson('/api/perfil')
        ->assertStatus(401)
        ->assertJsonPath('message', 'Token requerido.');

    $login = $this->postJson('/api/login', [
        'email' => $usuario->email,
        'username' => $usuario->email,
        'password' => 'Clave1',
    ])->assertOk();

    $token = (string) $login->json('token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/perfil')
        ->assertOk()
        ->assertJsonPath('user.email', $usuario->email);
});

test('api vuelos devuelve 200 con listado y meta count', function () {
    DB::table('vuelos')->insert([
        ...trayectoPrueba('Barcelona', 'Roma'),
        'origen' => 'Barcelona',
        'destino' => 'Roma',
        'tipo_tarifa' => 'planit_comfort',
        'asientos_disponibles' => 10,
        'activo' => true,
        'fecha_salida' => now()->addDays(1),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->getJson('/api/vuelos')
        ->assertOk()
        ->assertJsonStructure([
            'data' => [
                ['origen', 'destino', 'tipo_tarifa'],
            ],
            'meta' => ['count'],
        ])
        ->assertJsonPath('meta.count', 1);
});

test('api reservas devuelve solo reservas del usuario autenticado', function () {
    $usuarioAuth = crearUsuarioApi([
        'email' => 'reservas.auth@example.com',
    ]);
    $otroUsuario = crearUsuarioApi([
        'email' => 'reservas.otra@example.com',
    ]);

    crearReservaApi($usuarioAuth, [
        'localizador' => 'RESAUT1',
        'origen' => 'Madrid',
        'destino' => 'Berlin',
    ]);
    crearReservaApi($otroUsuario, [
        'localizador' => 'RESOTR1',
        'origen' => 'Valencia',
        'destino' => 'Lisboa',
    ]);

    $login = $this->postJson('/api/login', [
        'email' => $usuarioAuth->email,
        'username' => $usuarioAuth->email,
        'password' => 'Clave1',
    ])->assertOk();

    $token = (string) $login->json('token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/reservas')
        ->assertOk()
        ->assertJsonPath('meta.count', 1)
        ->assertJsonPath('data.0.localizador', 'RESAUT1');
});

test('api reservas detalle de reserva ajena devuelve 403', function () {
    $usuarioAuth = crearUsuarioApi([
        'email' => 'reserva.detalle.auth@example.com',
    ]);
    $otroUsuario = crearUsuarioApi([
        'email' => 'reserva.detalle.otra@example.com',
    ]);

    $idReservaAjena = crearReservaApi($otroUsuario, [
        'localizador' => 'RESAJE1',
    ]);

    $login = $this->postJson('/api/login', [
        'email' => $usuarioAuth->email,
        'username' => $usuarioAuth->email,
        'password' => 'Clave1',
    ])->assertOk();

    $token = (string) $login->json('token');

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/reservas/'.$idReservaAjena)
        ->assertStatus(403)
        ->assertJson([
            'message' => 'No tienes permisos para acceder a esta reserva.',
        ]);
});

test('api admite cada identificador sin exigir el otro y comparte perfil', function (string $campo) {
    $usuario = crearUsuarioApi(['intentos_fallidos' => 2]);
    $login = $this->postJson('/api/login', [$campo => $usuario->email, 'password' => 'Clave1'])
        ->assertOk()->assertJsonPath('expires_in', 3600);
    expect($usuario->refresh()->intentos_fallidos)->toEqual(0);
    $this->withToken($login->json('token'))->getJson('/api/perfil')->assertExactJson(['user' => $login->json('user')]);
    $this->postJson('/api/logout')->assertOk()->assertJsonStructure(['message']);
})->with(['email', 'username']);

test('api traduce errores de autenticación y de validación incluso sin Accept JSON', function () {
    $this->withHeader('Accept-Language', 'en');
    $this->post('/api/login', [])->assertUnprocessable()->assertJsonPath('message', 'Invalid sign-in details.')
        ->assertJsonValidationErrors(['password', 'email', 'username']);
    $this->get('/api/perfil')->assertUnauthorized()->assertJsonPath('message', 'Token required.');
    $this->withToken('invalido')->getJson('/api/perfil')->assertUnauthorized()->assertJsonPath('message', 'Invalid token.');
    $this->get('/api/vuelos?fecha=2026-02-31&pasajeros=0&orden=otro&page=0&per_page=101')
        ->assertUnprocessable()->assertJsonPath('message', 'Invalid query parameters.')
        ->assertJsonValidationErrors(['fecha', 'pasajeros', 'orden', 'page', 'per_page']);
});

test('api filtra vuelos por salida prevista, ruta y plazas y ordena ofertas antes de paginar', function () {
    $fecha = today()->addDays(3)->setTime(10, 0);
    $datos = trayectoPrueba('Madrid', 'Roma') + [
        'origen' => 'Madrid', 'destino' => 'Roma', 'precio_base' => 90, 'asientos_disponibles' => 2,
        'fecha_salida' => $fecha, 'fecha_llegada' => $fecha->copy()->addMinutes(110),
    ];
    $primero = Vuelo::create($datos);
    $oferta = Vuelo::create(['precio_base' => 120, 'hora_salida_estimada' => $fecha->copy()->addHour()] + $datos);
    $oferta->ofertas()->create(['nombre' => 'Oferta', 'precio_promocional' => 45, 'cupo' => 3,
        'fecha_inicio' => today()->subDay(), 'fecha_fin' => today()->addDay()]);
    Vuelo::create(['asientos_disponibles' => 1] + $datos);
    Vuelo::create(['asientos_disponibles' => 0] + $datos);
    Vuelo::create(['activo' => false] + $datos);
    Vuelo::create(['hora_salida_estimada' => $fecha->copy()->addDay()] + $datos);
    Vuelo::create(trayectoPrueba('Madrid', 'Barcelona') + ['destino' => 'Barcelona'] + $datos);
    $url = '/api/vuelos?origen=Madrid&destino=Roma&pasajeros=2&per_page=1&fecha='.$fecha->toDateString();
    $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $primero->id)->assertJsonPath('meta.total', 2);
    $this->getJson($url.'&orden=precio')->assertOk()->assertJsonPath('data.0.id', $oferta->id)
        ->assertJsonPath('data.0.precio', 45)->assertJsonPath('data.0.precio_comfort', 115)
        ->assertJsonPath('data.0.duracion_minutos', 110)->assertJsonPath('data.0.estado', 'retrasado')
        ->assertJsonPath('meta.last_page', 2);
    $this->getJson($url.'&orden=precio&page=2')->assertJsonPath('data.0.id', $primero->id);
});

test('api distingue resumen y detalle, filtra reservas y responde ante una inexistente', function () {
    $usuario = crearUsuarioApi();
    $id = crearReservaApi($usuario, ['localizador' => 'RES001', 'precio_total' => 120, 'plan_tarifa' => 'planit_comfort']);
    crearReservaApi($usuario, ['localizador' => 'RES002', 'estado' => 'cancelada_usuario']);
    DB::table('reserva_pasajeros')->insert(['reserva_id' => $id, 'nombre' => 'Alex', 'apellidos' => 'Sol', 'asiento_codigo' => '29C']);
    $this->withToken(app(\App\Services\JwtService::class)->emitir($usuario));
    $this->getJson('/api/reservas?per_page=1')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.count', 1);
    $this->getJson('/api/reservas?estado=confirmada')->assertJsonPath('meta.total', 1)->assertJsonMissingPath('data.0.pasajeros');
    $this->getJson('/api/reservas?estado=otro')->assertUnprocessable()->assertJsonValidationErrors('estado');
    $this->getJson('/api/reservas/999')->assertNotFound()->assertJsonPath('message', 'Reserva no encontrada.');
    $this->getJson('/api/reservas/'.$id)->assertOk()->assertJsonPath('data.precio_total', 120)
        ->assertJsonPath('data.pasajeros.0.asiento.tipo', 'planit_space')->assertJsonPath('data.equipaje.incluido.23', 1)
        ->assertJsonPath('data.equipaje.total_piezas', 2)->assertJsonMissingPath('data.pasajeros.0.numero_documento');
});

test('api distingue un token caducado de una cuenta desactivada después del acceso', function () {
    $usuario = crearUsuarioApi();
    $jwt = app(\App\Services\JwtService::class);
    $caducado = $this->travelTo(now()->subHours(2), fn () => $jwt->emitir($usuario));
    $this->withToken($caducado)->getJson('/api/perfil')->assertUnauthorized()->assertJsonPath('message', 'Token expirado.');
    $vigente = $jwt->emitir($usuario);
    $usuario->update(['esta_activo' => false]);
    $this->withToken($vigente)->getJson('/api/perfil')->assertForbidden()->assertJsonPath('message', 'Cuenta desactivada.');
});
