<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferentielSeeder::class);

        User::firstOrCreate(['username' => 'admin'], [
            'name' => 'Administrateur',
            'email' => 'admin@example.local',
            'role' => User::ADMIN,
            'password' => env('ADMIN_PASSWORD') ?: 'changez-moi',
        ]);
    }
}
