<?php

namespace Database\Seeders;

use App\Modules\Auth\Models\Usuario;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        Usuario::firstOrCreate(
            ['correo' => 'test@example.com'],
            [
                'nombre' => 'Test User',
                'contrasena' => 'ClaveSegura9!',
            ]
        );
    }
}
