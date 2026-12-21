<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [];
        foreach (['superadmin', 'admin', 'usuario'] as $nombre) {
            $roles[] = ['nombre' => $nombre, 'created_at' => now(), 'updated_at' => now()];
        }

        DB::table('roles')->upsert($roles, ['nombre'], ['updated_at']);
    }
}
