<?php

namespace Database\Seeders;

use App\Models\Usuario;
use App\Services\PasajeroFrecuenteService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PasajerosFrecuentesSeeder extends Seeder
{
    public function __construct(private PasajeroFrecuenteService $frecuentes) {}

    public function run(): void
    {
        $emailsEj = [
            'moldo@planit.local',
            'daniel@planit.local',
            'javier@planit.local',
            'pendiente@planit.local',
        ];

        $usuarios = Usuario::query()
            ->whereIn('email', $emailsEj)
            ->get(['id', 'email']);

        foreach ($usuarios as $usuario) {
            DB::transaction(function () use ($usuario): void {
                $this->seedPorUsuario($usuario);
            });
        }
    }

    private function seedPorUsuario(Usuario $usuario): void
    {
        foreach ($this->pasajerosPorEmail($usuario->email) as $dato) {
            $consulta = $usuario->pasajerosFrecuentes();
            if ($dato['numero_documento_norm']) {
                $consulta->where('tipo_documento', $dato['tipo_documento'])
                    ->where('numero_documento_norm', $dato['numero_documento_norm']);
            } else {
                $consulta->where('nombre', $dato['nombre'])->where('apellidos', $dato['apellidos']);
            }

            if ($consulta->exists()) {
                continue;
            }

            $this->frecuentes->crear($usuario, $dato);
        }
    }

    private function pasajerosPorEmail(string $email): array
    {
        if ($email === 'daniel@planit.local') {
            return [
                $this->pasajero('Adrian', 'Martin Pardo', $this->fechaAdulto(22), 'España', true, 'DNI', $this->dniDesdeNumero(43123456)),
                $this->pasajero('Elena', 'Navarro Ruiz', $this->fechaAdulto(52), 'España', true, 'PASAPORTE', 'ESA1234567'),
                $this->pasajero('Ivan', 'Martin Soto', $this->fechaNino(8), 'España', false, null, null),
                $this->pasajero('Mara', 'Martin Pardo', $this->fechaBebe(18), 'España', true, null, null),
                $this->pasajero('Daniel', 'Lopez Marin', $this->fechaAdulto(34), null, false, 'PASAPORTE', 'ESX8899123'),
                $this->pasajero('Sofia', 'Gil Ortega', $this->fechaNino(14), 'Italia', false, 'PASAPORTE', 'ITA6X7M9'),
                $this->pasajero('Nora', 'Perez Leon', $this->fechaBebe(5), null, false, null, null),
            ];
        }

        if ($email === 'javier@planit.local') {
            return [
                $this->pasajero('Campoy', 'Demo Prueba', $this->fechaAdulto(25), 'España', true, 'DNI', $this->dniDesdeNumero(52345678)),
                $this->pasajero('Carla', 'Navarro Gil', $this->fechaAdulto(23), 'España', true, 'DNI', $this->dniDesdeNumero(61234567)),
                $this->pasajero('Hector', 'Suarez Pardo', $this->fechaAdulto(27), 'Portugal', false, 'PASAPORTE', 'PT9911AA2'),
                $this->pasajero('Lucas', 'Mena Ortiz', $this->fechaNino(11), 'España', false, null, null),
                $this->pasajero('Aitana', 'Mena Ortiz', $this->fechaBebe(20), 'España', true, null, null),
                $this->pasajero('Noa', 'Mena Ortiz', $this->fechaBebe(9), null, false, null, null),
                $this->pasajero('Julia', 'Santos Perez', $this->fechaNino(5), 'Francia', false, 'PASAPORTE', 'FR45AB671'),
            ];
        }

        if ($email === 'pendiente@planit.local') {
            return [
                $this->pasajero('Lucia', 'Pendiente Correo', $this->fechaAdulto(27), 'España', true, 'DNI', $this->dniDesdeNumero(73456789)),
                $this->pasajero('Mario', 'Pendiente Correo', $this->fechaNino(6), 'España', false, null, null),
                $this->pasajero('Iris', 'Pendiente Correo', $this->fechaBebe(14), null, false, null, null),
            ];
        }

        return [
            $this->pasajero('Moldo', 'Moldo', $this->fechaAdulto(33), 'España', true, 'DNI', $this->dniDesdeNumero(34567890)),
            $this->pasajero('Marco', 'Rossi Bianchi', $this->fechaAdulto(36), 'Italia', false, 'PASAPORTE', 'ITAA784321'),
            $this->pasajero('Lucia', 'Santos Perez', $this->fechaNino(10), 'España', true, null, null),
            $this->pasajero('Belen', 'Santos Perez', $this->fechaBebe(7), null, false, null, null),
            $this->pasajero('Gabriel', 'Ramos Vega', $this->fechaAdulto(45), 'Portugal', false, 'PASAPORTE', 'PTA9123412'),
        ];
    }

    private function pasajero(
        string $nombre,
        string $apellidos,
        string $fechaNacimiento,
        ?string $pais,
        bool $favorito,
        ?string $tipoDocumento,
        ?string $numeroDocumento
    ): array {
        $numeroNorm = null;
        if ($numeroDocumento !== null) {
            $numeroNorm = strtoupper(str_replace(' ', '', $numeroDocumento));
        }

        return [
            'nombre' => $nombre,
            'apellidos' => $apellidos,
            'fecha_nacimiento' => $fechaNacimiento,
            'pais' => $pais,
            'favorito' => $favorito,
            'tipo_documento' => $tipoDocumento,
            'numero_documento' => $numeroDocumento,
            'numero_documento_norm' => $numeroNorm,
        ];
    }

    private function fechaAdulto(int $edadEnAnos): string
    {
        return Carbon::now()->subYears($edadEnAnos)->subDays(20)->format('Y-m-d');
    }

    private function fechaNino(int $edadEnAnos): string
    {
        return Carbon::now()->subYears($edadEnAnos)->subMonths(2)->format('Y-m-d');
    }

    private function fechaBebe(int $edadEnMeses): string
    {
        return Carbon::now()->subMonths($edadEnMeses)->subDays(10)->format('Y-m-d');
    }

    private function dniDesdeNumero(int $numero): string
    {
        $letras = 'TRWAGMYFPDXBNJZSQVHLCKE';
        $letra = substr($letras, $numero % 23, 1);

        return (string) $numero.$letra;
    }
}
