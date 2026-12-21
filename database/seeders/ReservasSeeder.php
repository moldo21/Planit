<?php

namespace Database\Seeders;

use App\Models\Asiento;
use App\Models\Reserva;
use App\Models\ReservaPasajero;
use App\Models\Vuelo;
use App\Services\AsientosService;
use App\Services\PlazasService;
use App\Services\PrecioVueloService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReservasSeeder extends Seeder
{
    private const Cuentas = [
        'moldo@planit.local' => ['MOL', 8],
        'daniel@planit.local' => ['DAN', 18],
        'javier@planit.local' => ['JAV', 16],
    ];

    private const Pasajeros = [
        'moldo@planit.local' => [['Moldo', 'Moldo'], ['Lucia', 'Santos Perez'], ['Marco', 'Rossi Bianchi']],
        'daniel@planit.local' => [['Daniel', 'Castellano'], ['Ioan', 'Santos Stoica'], ['Elena', 'Santos Popescu']],
        'javier@planit.local' => [['Campoy', 'Demo Prueba'], ['Carla', 'Navarro Gil'], ['Hector', 'Suarez Pardo']],
    ];

    public function __construct(private AsientosService $asientos, private PrecioVueloService $precios) {}

    public function run(): void
    {
        $usuarios = DB::table('usuarios')->whereIn('email', array_keys(self::Cuentas))->get(['id', 'email']);
        DB::transaction(function () use ($usuarios): void {
            foreach ($usuarios as $usuario) {
                [$prefijo, $cantidad] = self::Cuentas[$usuario->email];
                for ($indice = 1; $indice <= $cantidad; $indice++) {
                    $localizador = sprintf('%s%03d', $prefijo, $indice);
                    $this->crearReservaEscenario($usuario, $localizador, $this->tipoEscenarioPorIndice($indice), $indice);
                }

                if ($prefijo !== 'MOL') {
                    foreach (['proxima_checkin_pendiente', 'volada', 'cancelada_usuario'] as $i => $tipo) {
                        $this->crearReservaEscenario($usuario, sprintf('MVI%s%02d', $prefijo, $i + 1), $tipo, $i + 1, true);
                    }
                }
            }

            $this->seedReservasEnlace($usuarios);
            PlazasService::inicializarReservas();
        });
    }

    private function vueloRegular(string $trayecto): Vuelo
    {
        return Vuelo::query()
            ->where('codigo', 'like', "PLT-{$trayecto}-%")
            ->where('fecha_salida', '>=', now()->addDays(7))
            ->where('activo', true)
            ->orderBy('fecha_salida')
            ->firstOrFail();
    }

    private function tipoEscenarioPorIndice(int $indice): string
    {
        $tipos = [
            'proxima_checkin_realizado',
            'proxima_checkin_disponible',
            'proxima_checkin_pendiente',
            'datos_pendientes',
            'volada',
            'cancelada_usuario',
            'cancelada_aerolinea',
        ];

        return $tipos[($indice - 1) % count($tipos)];
    }

    private function crearReservaEscenario(object $usuario, string $localizador, string $tipo, int $indice, bool $invitado = false): void
    {
        if (Reserva::where('localizador', $localizador)->exists()) {
            return;
        }

        $vuelo = match ($tipo) {
            'proxima_checkin_realizado' => Vuelo::where('codigo', 'DEMO-PT9010')->firstOrFail(),
            'proxima_checkin_disponible' => Vuelo::where('codigo', 'DEMO-PT9011')->firstOrFail(),
            'volada' => Vuelo::where('codigo', 'DEMO-PT9012')->firstOrFail(),
            'cancelada_aerolinea' => Vuelo::where('codigo', 'DEMO-PT9005')->firstOrFail(),
            'cancelada_usuario' => $this->vueloRegular('MADFCO'),
            'datos_pendientes' => $this->vueloRegular('AMSHAM'),
            default => $this->vueloRegular('MADBER'),
        };
        $estado = match ($tipo) {
            'volada' => 'completada',
            'cancelada_usuario', 'cancelada_aerolinea', 'datos_pendientes' => $tipo,
            default => 'confirmada',
        };
        $comfort = $indice % 2 === 0 && $tipo !== 'proxima_checkin_pendiente';
        $planTarifa = $comfort ? 'planit_comfort' : 'planit_easy';
        $fechaSalida = $vuelo->fecha_salida;
        $fechaCompra = now()->subDays(25 + $indice);
        $checkinRealizado = match ($tipo) {
            'volada' => $fechaSalida->copy()->subHours(10),
            'proxima_checkin_realizado' => now()->subHours(4),
            default => null,
        };
        $checkinEstado = $checkinRealizado ? 'confirmada' : 'pendiente';
        $correoEstado = $checkinRealizado ? ($indice % 4 === 0 ? 'fallido' : 'enviado') : 'pendiente';
        $cantidadPasajeros = $invitado ? 4 - $indice : 2 + $indice % 2;
        $precio = $this->precios->precioVuelo($vuelo, $comfort ? 'PLANIT COMFORT' : 'PLANIT EASY');
        $precioTotal = $this->precios->totalTramo($precio, $cantidadPasajeros);

        $reserva = Reserva::query()->create([
            'user_id' => $invitado ? null : $usuario->id,
            'enlazada_en' => $invitado ? null : $fechaCompra,
            'created_at' => $fechaCompra,
            'localizador' => $localizador,
            'vuelo_id' => $vuelo->id,
            'origen' => $vuelo->origen,
            'destino' => $vuelo->destino,
            'fecha_salida' => $fechaSalida,
            'fecha_llegada' => $vuelo->fecha_llegada,
            'estado' => $estado,
            'plan_tarifa' => $planTarifa,
            'precio_total' => $precioTotal,
            'email_contacto' => $usuario->email,
            'checkin_disponible_desde' => $comfort ? $fechaCompra : null,
            'checkin_realizado_en' => $checkinRealizado,
            'checkin_estado' => $checkinEstado,
            'tarjetas_emitidas' => (int) (bool) $checkinRealizado,
            'checkin_correo_intentado_en' => $checkinRealizado?->copy()->addMinutes(2),
            'checkin_correo_estado' => $correoEstado,
            'checkin_correo_error' => $correoEstado === 'fallido' ? 'Error SMTP al adjuntar PDF de tarjetas' : null,
            'equipaje_resumen' => $comfort ? 'Incluye maleta facturada de 23kg y equipaje de mano.' : 'Incluye equipaje de mano. Maleta facturada opcional.',
            'asientos_resumen' => $comfort ? 'Seleccion y cambio de asiento sin coste desde compra hasta despegue.' : 'Asiento estandar sin coste al completar check-in; seleccion especifica con suplemento.',
            'meteorologia_resumen' => 'Previsión de vuelo estable con nubosidad variable.',
        ]);

        $this->crearPasajerosReserva($reserva, $indice, $cantidadPasajeros);
        if (in_array($tipo, ['cancelada_usuario', 'cancelada_aerolinea'], true)) {
            $this->registrarCancelacionYReembolso($reserva->id, $tipo, $planTarifa, $precioTotal);
        }

        $this->registrarHistorialEstado($reserva->id, $estado, $tipo);
        if (! $invitado) {
            $this->registrarEventosCheckin($reserva->id, $usuario->id, $usuario->email, $tipo, $checkinEstado, $correoEstado);
        }
    }

    private function crearPasajerosReserva(Reserva $reserva, int $indice, int $cantidadPasajeros): void
    {
        $email = $reserva->email_contacto;
        $confirmado = $reserva->checkin_realizado_en;
        if ($confirmado) {
            $this->asientos->generarAsientosSiNoExisten($reserva->vuelo_id);
        }

        for ($i = 1; $i <= $cantidadPasajeros; $i++) {
            [$nombre, $apellidos] = self::Pasajeros[$email][$i - 1];
            $tipoDocumento = null;
            $numeroDocumento = null;
            $asiento = null;
            if ($confirmado) {
                $tipoDocumento = $i % 2 === 0 ? 'DNI' : 'PASAPORTE';
                $numeroDocumento = $this->documentoUnico($email, $indice, $i, $tipoDocumento);
                $plaza = Asiento::query()
                    ->where('vuelo_id', $reserva->vuelo_id)
                    ->where('tipo', 'estandar')
                    ->where('ocupado', false)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->firstOrFail();
                $plaza->ocupado = true;
                $plaza->save();
                $asiento = $plaza->codigo;
            }

            ReservaPasajero::query()->create([
                'reserva_id' => $reserva->id,
                'nombre' => $nombre,
                'apellidos' => $apellidos,
                'tipo_documento' => $tipoDocumento,
                'numero_documento' => $numeroDocumento,
                'numero_documento_norm' => $numeroDocumento ? strtoupper($numeroDocumento) : null,
                'fecha_nacimiento' => Carbon::now()->subYears(18 + $i + ($indice % 10))->format('Y-m-d'),
                'checkin_confirmado_en' => $confirmado,
                'asiento_codigo' => $asiento,
                'asiento_asignado_en' => $confirmado,
            ]);
        }
    }

    private function registrarCancelacionYReembolso(int $reservaId, string $tipoEscenario, string $planTarifa, float $total): void
    {
        $esUsuario = $tipoEscenario === 'cancelada_usuario';
        $tipoCancelacion = $esUsuario ? 'usuario' : 'aerolinea';
        $motivo = $esUsuario ? 'Cambio de planes de viaje' : 'Cancelación operativa del vuelo por la aerolínea';
        $parcial = $esUsuario && $planTarifa === 'planit_easy';
        $estadoReembolso = $parcial ? 'pendiente' : 'completado';
        $cantidad = $parcial ? min(59.90, $total) : $total;

        DB::table('cancelaciones')->insert([
            'reserva_id' => $reservaId,
            'tipo' => $tipoCancelacion,
            'motivo' => $motivo,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('reembolsos')->insert([
            'reserva_id' => $reservaId,
            'estado' => $estadoReembolso,
            'cantidad' => $cantidad,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registrarHistorialEstado(int $reservaId, string $estadoFinal, string $tipoEscenario): void
    {
        DB::table('reserva_estado_historial')->insert([
            'reserva_id' => $reservaId,
            'estado_anterior' => 'confirmada',
            'estado_nuevo' => $estadoFinal,
            'motivo' => $this->motivoHistorial($tipoEscenario),
            'changed_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registrarEventosCheckin(
        int $reservaId,
        int $usuarioId,
        string $emailActor,
        string $tipoEscenario,
        string $checkinEstado,
        string $correoEstado
    ): void {
        DB::table('checkin_eventos')->insert([
            'reserva_id' => $reservaId,
            'reserva_pasajero_id' => null,
            'tipo' => 'checkin_iniciado',
            'actor_tipo' => 'usuario',
            'actor_user_id' => $usuarioId,
            'actor_email' => $emailActor,
            'descripcion' => 'Reserva creada con flujo de check-in preparado para pruebas.',
            'meta' => json_encode(['escenario' => $tipoEscenario], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);

        if ($checkinEstado === 'confirmada') {
            DB::table('checkin_eventos')->insert([
                'reserva_id' => $reservaId,
                'reserva_pasajero_id' => null,
                'tipo' => 'checkin_confirmado',
                'actor_tipo' => 'usuario',
                'actor_user_id' => $usuarioId,
                'actor_email' => $emailActor,
                'descripcion' => 'Check-in completado y tarjetas emitidas.',
                'meta' => json_encode(['tarjetas_emitidas' => true], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);

            $tipoCorreoEvento = 'correo_checkin_fallo';
            if ($correoEstado === 'enviado') {
                $tipoCorreoEvento = 'correo_checkin_exito';
            }
            $descripcionCorreo = 'No se pudo enviar el correo de check-in.';
            if ($correoEstado === 'enviado') {
                $descripcionCorreo = 'Correo de check-in enviado al pasajero principal.';
            }

            DB::table('checkin_eventos')->insert([
                'reserva_id' => $reservaId,
                'reserva_pasajero_id' => null,
                'tipo' => $tipoCorreoEvento,
                'actor_tipo' => 'sistema',
                'actor_user_id' => null,
                'actor_email' => null,
                'descripcion' => $descripcionCorreo,
                'meta' => json_encode(['correo_estado' => $correoEstado], JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
            ]);
        }
    }

    private function seedReservasEnlace(iterable $usuarios): void
    {
        foreach ($usuarios as $usuario) {
            [$prefix] = self::Cuentas[$usuario->email];
            foreach (['A' => 'LPAMAD', 'B' => 'TFNBCN'] as $sufijo => $trayecto) {
                $loc = "ENL{$prefix}{$sufijo}";
                if (Reserva::where('localizador', $loc)->exists()) {
                    continue;
                }

                $vuelo = $this->vueloRegular($trayecto);
                $reserva = Reserva::query()->create([
                    'user_id' => null,
                    'enlazada_en' => null,
                    'localizador' => $loc,
                    'vuelo_id' => $vuelo->id,
                    'origen' => $vuelo->origen,
                    'destino' => $vuelo->destino,
                    'fecha_salida' => $vuelo->fecha_salida,
                    'fecha_llegada' => $vuelo->fecha_llegada,
                    'plan_tarifa' => 'planit_easy',
                    'precio_total' => $this->precios->precioVuelo($vuelo),
                    'email_contacto' => $usuario->email,
                    'estado' => 'confirmada',
                    'checkin_estado' => 'pendiente',
                    'tarjetas_emitidas' => 0,
                ]);

                ReservaPasajero::query()->create([
                    'reserva_id' => $reserva->id,
                    'nombre' => 'Pasajero',
                    'apellidos' => 'Invitado ' . $usuario->id,
                    'tipo_documento' => 'DNI',
                    'numero_documento' => 'INV' . $usuario->id . $sufijo . '0001',
                    'numero_documento_norm' => 'INV' . $usuario->id . $sufijo . '0001',
                    'fecha_nacimiento' => '1995-01-15',
                ]);

                DB::table('verificaciones_enlace_reserva')->insert([
                    'reserva_id' => $reserva->id,
                    'user_id' => $usuario->id,
                    'email_contacto' => $usuario->email,
                    'hash_token' => hash('sha256', 'ENLACE-' . $loc),
                    'expira_en' => now()->addMinutes(15),
                    'usado' => 0,
                    'intentos' => 0,
                    'bloqueado_hasta' => null,
                    'ultimo_envio_en' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function motivoHistorial(string $tipoEscenario): string
    {
        return match ($tipoEscenario) {
            'cancelada_usuario' => 'Cancelacion solicitada por el usuario desde Mis Reservas.',
            'cancelada_aerolinea' => 'Cancelacion realizada por la aerolinea por causa operativa.',
            'volada' => 'Reserva marcada como completada al superar fecha de llegada.',
            'datos_pendientes' => 'Reserva creada pendiente de completar datos de pasajero.',
            default => 'Reserva confirmada y clasificada automaticamente por fecha y estado.',
        };
    }

    private function documentoUnico(string $email, int $indice, int $pasajero, string $tipo): string
    {
        $base = strtoupper(substr(md5($email . '-' . $indice . '-' . $pasajero . '-' . $tipo), 0, 8));
        if ($tipo === 'DNI') {
            $numero = (string) (10000000 + ((crc32($email) + $indice * 131 + $pasajero * 17) % 89999999));
            $letra = substr('TRWAGMYFPDXBNJZSQVHLCKE', ((int) $numero) % 23, 1);
            return $numero . $letra;
        }

        return 'P' . $base;
    }
}
