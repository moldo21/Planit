<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UsuariosSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(fn () => $this->crearCuentas());
    }

    private function crearCuentas(): void
    {
        $roles = DB::table('roles')->pluck('id', 'nombre');
        $superadminRol = $roles['superadmin'] ?? 0;
        $adminRol = $roles['admin'] ?? 0;
        $usuarioRol = $roles['usuario'] ?? 0;

        if ($superadminRol <= 0 || $adminRol <= 0 || $usuarioRol <= 0) {
            if ($this->command) {
                $this->command->warn('Faltan roles base. Ejecuta primero RolesSeeder.');
            }
            return;
        }

        $ahora = now();

        $usuarios = [
            [
                'email' => 'superadmin@planit.local',
                'nombre' => 'Moldo',
                'apellidos' => 'Moldo',
                'password' => 'Super123',
                'rol_id' => $superadminRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'admin@planit.local',
                'nombre' => 'Moldo',
                'apellidos' => 'Moldo',
                'password' => 'Admin123',
                'rol_id' => $adminRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'moldo@planit.local',
                'nombre' => 'Moldo',
                'apellidos' => 'Moldo',
                'password' => 'Usuario123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'daniel@planit.local',
                'nombre' => 'Daniel',
                'apellidos' => 'Castellano',
                'password' => 'Usuario123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'javier@planit.local',
                'nombre' => 'Campoy',
                'apellidos' => 'Demo Prueba',
                'password' => 'Usuario123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'pendiente@planit.local',
                'nombre' => 'Lucia',
                'apellidos' => 'Perez',
                'password' => 'Pendiente123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => false,
                'esta_activo' => true,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
            ],
            [
                'email' => 'bloqueado@planit.local',
                'nombre' => 'Diego',
                'apellidos' => 'Inten',
                'password' => 'Bloqueado123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => true,
                'esta_activo' => true,
                'intentos_fallidos' => 3,
                'bloqueado_hasta' => $ahora->copy()->addMinutes(10),
            ],
            [
                'email' => 'baja@planit.local',
                'nombre' => 'Claude',
                'apellidos' => 'Cuenca',
                'password' => 'Baja123',
                'rol_id' => $usuarioRol,
                'esta_verificado' => true,
                'esta_activo' => false,
                'intentos_fallidos' => 0,
                'bloqueado_hasta' => null,
                'deleted_at' => $ahora->copy()->subDays(2),
            ],
        ];

        $existentes = DB::table('usuarios')->whereIn('email', array_column($usuarios, 'email'))->pluck('id', 'email');
        $nuevos = [];
        foreach ($usuarios as $datosUsuario) {
            $email = $datosUsuario['email'];
            if (isset($existentes[$email])) {
                continue;
            }

            $datosUsuario['password'] = Hash::make($datosUsuario['password']);
            $nuevos[$email] = DB::table('usuarios')->insertGetId([
                ...$datosUsuario,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }

        $this->crearPerfiles($nuevos, $ahora);
        if (isset($nuevos['pendiente@planit.local'])) {
            $this->seedVerificacionesEmail($nuevos['pendiente@planit.local'], $ahora);
        }
        if (isset($nuevos['moldo@planit.local'])) {
            $this->seedReseteosContrasena($nuevos['moldo@planit.local'], $ahora);
        }
        if (isset($nuevos['baja@planit.local'])) {
            $this->seedBajasCuenta($nuevos['baja@planit.local'], $ahora);
        }
        $this->seedHistorialContrasenas($nuevos, $ahora);
    }

    private function crearPerfiles(array $nuevos, Carbon $ahora): void
    {
        $perfiles = [
            [
                'email' => 'moldo@planit.local',
                'fecha_nacimiento' => '1993-04-11',
                'telefono_prefijo' => '+34',
                'telefono_numero' => '000000001',
                'pais' => 'España',
                'ciudad' => 'Madrid',
                'direccion' => 'Calle Mayor 15, 3B',
                'codigo_postal' => '28013',
            ],
            [
                'email' => 'daniel@planit.local',
                'fecha_nacimiento' => '2003-07-22',
                'telefono_prefijo' => '+40',
                'telefono_numero' => '000000002',
                'pais' => 'Rumanía',
                'ciudad' => 'Cluj-Napoca',
                'direccion' => 'Strada Libertatii 8',
                'codigo_postal' => '400001',
            ],
            [
                'email' => 'javier@planit.local',
                'fecha_nacimiento' => '2001-03-14',
                'telefono_prefijo' => '+34',
                'telefono_numero' => '000000003',
                'pais' => 'España',
                'ciudad' => 'Bilbao',
                'direccion' => 'Avenida del Puerto 12',
                'codigo_postal' => '48001',
            ],
            [
                'email' => 'pendiente@planit.local',
                'fecha_nacimiento' => '1998-09-30',
                'telefono_prefijo' => '+34',
                'telefono_numero' => '000000004',
                'pais' => 'España',
                'ciudad' => 'Sevilla',
                'direccion' => 'Avenida de la Constitucion 22',
                'codigo_postal' => '41001',
            ],
        ];

        foreach ($perfiles as $perfil) {
            $userId = $nuevos[$perfil['email']] ?? null;
            if (! $userId) {
                continue;
            }

            unset($perfil['email']);
            DB::table('usuarios_perfil')->insert([
                ...$perfil,
                'user_id' => $userId,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ]);
        }
    }

    private function seedVerificacionesEmail(int $userPendienteId, Carbon $ahora): void
    {
        DB::table('verificaciones_email')->updateOrInsert(
            ['user_id' => $userPendienteId],
            [
                'hash_codigo' => hash('sha256', '123456'),
                'expira_en' => $ahora->copy()->addMinutes(15),
                'usado' => 0,
                'intentos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_envio_en' => $ahora,
                'created_at' => $ahora,
            ]
        );
    }

    private function seedReseteosContrasena(int $userId, Carbon $ahora): void
    {
        DB::table('reseteos_contrasena')->updateOrInsert(
            ['user_id' => $userId],
            [
                'hash_token' => hash('sha256', '654321'),
                'expira_en' => $ahora->copy()->addMinutes(15),
                'usado' => 0,
                'intentos' => 0,
                'bloqueado_hasta' => null,
                'ultimo_envio_en' => $ahora,
                'created_at' => $ahora,
            ]
        );
    }

    private function seedHistorialContrasenas(array $nuevos, Carbon $ahora): void
    {
        $ids = array_intersect_key($nuevos, array_flip(['moldo@planit.local', 'daniel@planit.local', 'javier@planit.local']));
        foreach (DB::table('usuarios')->whereIn('id', array_values($ids))->pluck('password', 'id') as $id => $hash) {
            DB::table('historial_contrasenas')->insert([
                'user_id' => $id,
                'hash_contrasena' => $hash,
                'created_at' => $ahora,
            ]);
        }
    }

    private function seedBajasCuenta(int $userId, Carbon $ahora): void
    {
        DB::table('bajas_cuenta')->insert([
            'user_id' => $userId,
            'motivo' => 'no_necesito',
            'comentario' => 'Cuenta desactivada voluntariamente desde area personal.',
            'created_at' => $ahora->copy()->subDays(2),
        ]);
    }
}
