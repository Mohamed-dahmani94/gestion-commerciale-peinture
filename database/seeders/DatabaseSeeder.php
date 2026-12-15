<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ReferentielSeeder::class);

        if (User::where('username', 'admin')->exists()) {
            return;
        }
        // Sans ADMIN_PASSWORD : un mot de passe aléatoire, affiché une seule fois dans le journal du déploiement
        $motDePasse = env('ADMIN_PASSWORD') ?: \Illuminate\Support\Str::password(16, symbols: false);
        User::create([
            'username' => 'admin',
            'name' => 'Administrateur',
            'email' => 'admin@example.local',
            'role' => User::ADMIN,
            'password' => $motDePasse,
        ]);
        if (! env('ADMIN_PASSWORD')) {
            $this->command?->warn("Compte admin créé. Mot de passe : {$motDePasse} (changez-le à la première connexion).");
        }
    }
}
